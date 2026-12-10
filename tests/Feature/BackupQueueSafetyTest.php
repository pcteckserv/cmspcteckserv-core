<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Pcteckserv\CmsCore\Jobs\CreateBackupJob;
use Pcteckserv\CmsCore\Models\BackupPlan;
use Pcteckserv\CmsCore\Models\BackupRun;
use Pcteckserv\CmsCore\Models\Role;
use Pcteckserv\CmsCore\Services\Backups\BackupManager;
use Tests\TestCase;

class BackupQueueSafetyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        if ($binary = getenv('CMS_BACKUPS_TEST_DUMP_BINARY')) {
            config(['cms-backups.database_dump_binary' => $binary, 'cms-backups.database_dump_options' => ['--skip-ssl']]);
        }
    }

    public function test_sync_configuration_never_executes_a_manual_backup_in_the_web_request(): void
    {
        config(['queue.default' => 'sync']);
        $this->mock(BackupManager::class)->shouldNotReceive('create');
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['key' => 'core.super_admin'], ['name' => 'Superadmin']);
        $user->cmsRoles()->sync([$role->id]);
        $plan = BackupPlan::create(['name' => 'Manual']);
        $this->actingAs($user)->from('/admin/backups')->post(route('admin.backups.plans.run', $plan), ['type' => 'full', 'storage_mode' => 'remote'])
            ->assertRedirect('/admin/backups')->assertSessionHas('cms_backups_success');
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertDatabaseCount('cms_backup_runs', 0);
    }

    public function test_sync_scheduler_reserves_one_occurrence_and_only_enqueues(): void
    {
        config(['queue.default' => 'sync']);
        $this->mock(BackupManager::class)->shouldNotReceive('create');
        $plan = BackupPlan::create(['name' => 'Diário', 'enabled' => true, 'type' => 'full', 'frequency' => 'daily', 'run_at' => '02:00', 'timezone' => 'Europe/Lisbon', 'next_run_at' => now()->subMinute()]);
        $this->artisan('cms:backup:run-due')->assertSuccessful();
        $this->artisan('cms:backup:run-due')->assertSuccessful();
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertTrue($plan->fresh()->next_run_at->isFuture());
        $this->assertDatabaseCount('cms_backup_runs', 0);
    }

    public function test_remote_only_failure_does_not_leave_a_local_zip(): void
    {
        Storage::fake('local');
        $plan = BackupPlan::create(['name' => 'Remoto sem destino', 'storage_mode' => 'remote']);
        $run = app(BackupManager::class)->create($plan, 'files', storageMode: 'remote');
        $this->assertSame('failed', $run->status);
        $this->assertNull($run->local_path);
        $this->assertSame([], Storage::disk('local')->allFiles('cms-backups'));
        $this->assertSame([], glob(config('cms-backups.temporary_path').'/*.zip'));
    }

    public function test_failed_local_copies_are_bounded_without_deleting_successful_or_protected_backups(): void
    {
        Storage::fake('local');
        $plan = BackupPlan::create(['name' => 'Falhas limitadas', 'retention_count' => 2, 'retention_days' => null]);
        foreach (['success', 'failed', 'partial', 'partial', 'partial'] as $i => $status) {
            Storage::disk('local')->put('cms-backups/'.$i.'.zip', 'valid-copy');
            BackupRun::create(['plan_id' => $plan->id, 'type' => 'full', 'status' => $status, 'local_path' => 'cms-backups/'.$i.'.zip']);
        }
        Storage::disk('local')->put('cms-backups/protected.zip', 'protected');
        $protected = BackupRun::create(['plan_id' => $plan->id, 'type' => 'full', 'status' => 'partial', 'protected' => true, 'local_path' => 'cms-backups/protected.zip']);
        $this->assertSame(2, app(\Pcteckserv\CmsCore\Services\Backups\BackupRetentionService::class)->applyFailedLocalCopies($plan));
        Storage::disk('local')->assertExists('cms-backups/0.zip');
        Storage::disk('local')->assertMissing('cms-backups/1.zip');
        Storage::disk('local')->assertExists('cms-backups/4.zip');
        $this->assertNotNull($protected->fresh());
    }

    public function test_queue_failure_returns_a_controlled_message_instead_of_running_inline(): void
    {
        config(['queue.default' => 'sync', 'queue.connections.database.table' => 'missing_backup_queue']);
        $this->mock(BackupManager::class)->shouldNotReceive('create');
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['key' => 'core.super_admin'], ['name' => 'Superadmin']);
        $user->cmsRoles()->sync([$role->id]);
        $plan = BackupPlan::create(['name' => 'Fila indisponível']);
        $this->actingAs($user)->from('/admin/backups')->post(route('admin.backups.plans.run', $plan), ['type' => 'full', 'storage_mode' => 'remote'])
            ->assertRedirect('/admin/backups')->assertSessionHas('cms_backups_error');
        $this->assertDatabaseCount('cms_backup_runs', 0);
    }

    public function test_config_clear_is_allowlisted_and_requires_permission_and_csrf(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('admin.laravel-commands.run', 'config-clear'))->assertForbidden();
        $role = Role::firstOrCreate(['key' => 'core.super_admin'], ['name' => 'Superadmin']);
        $user->cmsRoles()->sync([$role->id]);
        $user->unsetRelation('cmsRoles');
        $this->actingAs($user)->get(route('admin.laravel-commands.index'))->assertOk()->assertSee('config:clear');
        $this->post(route('admin.laravel-commands.run', 'config-clear'))->assertRedirect()->assertSessionHas('artisan_command_success');
        $this->post(route('admin.laravel-commands.run', 'arbitrary-shell'))->assertNotFound();
        $this->app->instance('env', 'production');
        try {
            $this->post(route('admin.laravel-commands.run', 'config-clear'))->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_cron_processes_the_database_fallback_when_default_is_sync(): void
    {
        config(['queue.default' => 'sync']);
        $kernel = Artisan::getFacadeRoot();
        Artisan::shouldReceive('call')->once()->withArgs(fn ($command, $options) => $command === 'queue:work' && $options['connection'] === 'database')->andReturn(0);
        $command = app(\Pcteckserv\CmsCore\Console\ProcessCronQueueCommand::class);
        $command->setLaravel($this->app);
        $command->setOutput(new \Illuminate\Console\OutputStyle(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput));
        try {
            $this->assertSame(0, $command->handle());
        } finally {
            Artisan::swap($kernel);
        }
    }

    public function test_full_backup_excludes_installation_packages_but_keeps_uploaded_zip_documents(): void
    {
        Storage::fake('local');
        $id = (string) \Illuminate\Support\Str::uuid();
        $deploy = storage_path('app/private/deploy');
        $media = storage_path('app/public');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($deploy);
        \Illuminate\Support\Facades\File::ensureDirectoryExists($media);
        file_put_contents($deploy.'/'.$id.'.zip', 'installation package');
        file_put_contents($media.'/'.$id.'.zip', 'customer document');
        config(['cms-backups.full_included_paths' => ['storage/app/private/deploy', 'storage/app/public/'.$id.'.zip']]);
        try {
            $run = app(BackupManager::class)->create(null, 'full', storageMode: 'local');
            $this->assertSame('success', $run->status);
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open(Storage::disk('local')->path($run->local_path)));
            $this->assertFalse($zip->locateName('files/storage/app/private/deploy/'.$id.'.zip'));
            $this->assertNotFalse($zip->locateName('files/storage/app/public/'.$id.'.zip'));
            $zip->close();
        } finally {
            @unlink($deploy.'/'.$id.'.zip');
            @unlink($media.'/'.$id.'.zip');
        }
    }
}
