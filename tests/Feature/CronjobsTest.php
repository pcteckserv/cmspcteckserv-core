<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Pcteckserv\CmsCore\Models\InstalledPlugin;
use Pcteckserv\CmsCore\Models\Permission;
use Pcteckserv\CmsCore\Models\Role;
use Pcteckserv\CmsCore\Services\Cron\CronRegistry;
use Tests\TestCase;

class CronjobsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_permissions_and_superadmin_access(): void
    {
        $this->get(route('admin.cronjobs.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('admin.cronjobs.index'))->assertForbidden();
        $reader = $this->user(['core.cronjobs.view']);
        $task = app(CronRegistry::class)->tasks()[0];
        $this->actingAs($reader)->get(route('admin.cronjobs.index'))->assertOk()->assertSee('Gestor de cronjobs')->assertDontSee('name="expression"', false);
        $this->put(route('admin.cronjobs.update', $task['key']), ['enabled' => false])->assertForbidden();
        $this->actingAs($this->user())->get(route('admin.cronjobs.index'))->assertOk()->assertSee('name="expression"', false)->assertSee('Cronjobs');
    }

    public function test_configuration_is_validated_audited_and_does_not_accept_commands(): void
    {
        $this->actingAs($this->user());
        $task = app(CronRegistry::class)->tasks()[0];
        $url = route('admin.cronjobs.update', $task['key']);
        $this->put($url, ['enabled' => true, 'expression' => '* * * * *; whoami', 'timezone' => 'Europe/Lisbon'])->assertSessionHasErrors('expression');
        $this->put($url, ['enabled' => true, 'expression' => '0 3 * * *', 'timezone' => 'Invalid/Zone'])->assertSessionHasErrors('timezone');
        $this->put($url, ['enabled' => false, 'expression' => '*/5 * * * *', 'timezone' => 'Europe/Lisbon'])->assertRedirect()->assertSessionHas('cron_success');
        $this->assertDatabaseHas('cms_cron_settings', ['task_key' => $task['key'], 'enabled' => false, 'expression' => '*/5 * * * *']);
        $this->assertDatabaseHas('cms_activity_logs', ['action' => 'cronjobs.configure']);
        $this->put(route('admin.cronjobs.update', str_repeat('a', 64)), ['enabled' => true])->assertNotFound();
        $this->put($url, ['enabled' => true, 'expression' => '', 'timezone' => ''])->assertRedirect();
        $this->assertDatabaseHas('cms_cron_settings', ['task_key' => $task['key'], 'expression' => null, 'timezone' => null]);
    }

    public function test_cron_settings_require_csrf(): void
    {
        $this->actingAs($this->user());
        $this->app->instance('env', 'production');
        $task = app(CronRegistry::class)->tasks()[0];
        $this->put(route('admin.cronjobs.update', $task['key']), ['enabled' => false])->assertStatus(419);
        $this->assertDatabaseCount('cms_cron_settings', 0);
    }

    public function test_custom_schedule_and_pause_are_applied_without_changing_execution(): void
    {
        $called = 0;
        $schedule = new Schedule;
        $event = $schedule->call(function () use (&$called): void { $called++; })->name('test:controlled')->daily();
        $key = hash('sha256', 'test:controlled');
        DB::table('cms_cron_settings')->insert(['task_key' => $key, 'enabled' => false, 'expression' => '*/5 * * * *', 'timezone' => 'Europe/Lisbon']);
        $registry = new CronRegistry;
        $registry->adopt($schedule);
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertSame('Europe/Lisbon', $event->timezone);
        $this->assertFalse($event->filtersPass($this->app));
        DB::table('cms_cron_settings')->where('task_key', $key)->update(['enabled' => true]);
        $this->assertTrue($event->filtersPass($this->app));
        $event->run($this->app);
        $this->assertSame(1, $called);
        $this->assertDatabaseHas('cms_cron_runs', ['task_key' => $key, 'status' => 'success', 'exit_code' => 0]);
        $mutex = $event->mutexName();
        $event->cron('0 4 * * *');
        $this->assertSame($mutex, $event->mutexName());
    }

    public function test_plugin_tasks_require_enabled_plugin_and_dependencies(): void
    {
        config(['cms-plugins.plugins.example' => ['package' => 'test/example', 'requires' => ['customers']]]);
        $schedule = new Schedule;
        $event = $schedule->call(fn () => null)->name('example:tick');
        $registry = new CronRegistry;
        $registry->adopt($schedule);
        $this->assertFalse($event->filtersPass($this->app));
        foreach (['example', 'customers'] as $slug) {
            InstalledPlugin::create(['slug' => $slug, 'name' => $slug, 'package' => 'test/'.$slug, 'label' => $slug, 'status' => 'enabled']);
        }
        $this->assertTrue($event->filtersPass($this->app));
        InstalledPlugin::where('slug', 'customers')->update(['status' => 'disabled']);
        $this->assertFalse($event->filtersPass($this->app));
    }

    public function test_heartbeat_does_not_execute_tasks_and_becomes_stale(): void
    {
        Event::dispatch(new \Illuminate\Console\Events\CommandStarting('schedule:run', new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput));
        $this->assertDatabaseCount('cms_cron_heartbeats', 1);
        $this->assertDatabaseCount('cms_cron_runs', 0);
        $this->actingAs($this->user())->get(route('admin.cronjobs.index'))->assertSee('Execução recente');
        $this->travel(6)->minutes();
        $this->get(route('admin.cronjobs.index'))->assertSee('Sem sinal recente');
    }

    public function test_update_migration_preserves_existing_data_and_schedule_without_settings(): void
    {
        $user = $this->user();
        $schedule = new Schedule;
        $event = $schedule->call(fn () => null)->name('test:previous')->cron('12 4 * * 2')->timezone('Europe/Lisbon');
        (new CronRegistry)->adopt($schedule);
        $this->assertSame('12 4 * * 2', $event->expression);
        $this->assertSame('Europe/Lisbon', $event->timezone);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseCount('cms_cron_settings', 0);
    }

    public function test_missing_cron_tables_preserve_old_execution_and_disable_configuration(): void
    {
        Schema::drop('cms_cron_settings');
        $schedule = new Schedule;
        $event = $schedule->call(fn () => null)->name('test:legacy')->hourly();
        (new CronRegistry)->adopt($schedule);
        $this->assertTrue($event->filtersPass($this->app));
        $event->run($this->app);
        $this->actingAs($this->user())->get(route('admin.cronjobs.index'))->assertOk()->assertSee('Execute as migrations');
        $this->put(route('admin.cronjobs.update', hash('sha256', 'test:legacy')), ['enabled' => false])->assertStatus(503);
    }

    public function test_optional_cron_metadata_does_not_require_a_database_during_installation(): void
    {
        $previous = config('database.default');
        config(['database.connections.cron_unavailable' => ['driver' => 'sqlite', 'database' => storage_path('intentionally-absent-'.bin2hex(random_bytes(6)).'.sqlite')], 'database.default' => 'cron_unavailable']);
        try {
            $registry = new CronRegistry;
            $this->assertFalse($registry->ready());
            $schedule = new Schedule;
            $schedule->command('inspire')->hourly();
            $registry->adopt($schedule);
            $this->assertCount(1, $registry->tasks());
        } finally {
            config(['database.default' => $previous]);
            DB::purge('cron_unavailable');
        }
    }

    public function test_failed_callback_is_recorded_without_private_exception_text(): void
    {
        $schedule = new Schedule;
        $event = $schedule->call(fn () => throw new \RuntimeException('private-secret'))->name('test:failure');
        $registry = new CronRegistry;
        $registry->adopt($schedule);
        try { $event->run($this->app); } catch (\RuntimeException) { $registry->failed($event); }
        $this->assertDatabaseHas('cms_cron_runs', ['task_key' => hash('sha256', 'test:failure'), 'status' => 'failed']);
        $this->actingAs($this->user())->get(route('admin.cronjobs.index'))->assertDontSee('private-secret');
    }

    public function test_queue_cycle_is_bounded_and_reservation_exceeds_long_job_timeout(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.retry_after' => 90]);
        Artisan::shouldReceive('call')->once()->withArgs(function ($command, $options): bool {
            $this->assertSame('queue:work', $command);
            $this->assertSame(3600, $options['--timeout']);
            $this->assertSame(45, $options['--max-time']);
            $this->assertTrue($options['--stop-when-empty']);
            $this->assertSame(3660, config('queue.connections.database.retry_after'));
            return true;
        })->andReturn(0);
        $command = app(\Pcteckserv\CmsCore\Console\ProcessCronQueueCommand::class);
        $command->setLaravel($this->app);
        $command->setOutput(new \Illuminate\Console\OutputStyle(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput));
        $this->assertSame(0, $command->handle());
        $this->assertSame(90, config('queue.connections.database.retry_after'));
        $this->assertTrue(Cache::lock('cms-cron:queue-process:database', 1)->get());
    }

    public function test_overlapping_callback_does_not_create_a_false_success(): void
    {
        $schedule = new Schedule;
        $event = $schedule->call(fn () => throw new \RuntimeException('Should never run'))->name('test:locked')->withoutOverlapping();
        $registry = new CronRegistry;
        $registry->adopt($schedule);
        $this->assertTrue($event->mutex->create($event));
        try { $event->run($this->app); } finally { $event->mutex->forget($event); }
        $this->assertDatabaseCount('cms_cron_runs', 0);
    }

    public function test_background_completion_is_recorded_only_after_finish_in_a_fresh_registry(): void
    {
        $schedule = new Schedule;
        $event = $schedule->command('inspire')->everyMinute()->runInBackground();
        $registry = new CronRegistry;
        $registry->adopt($schedule);
        $event->callBeforeCallbacks($this->app);
        $this->assertDatabaseHas('cms_cron_runs', ['status' => 'running', 'finished_at' => null]);
        $nextSchedule = new Schedule;
        $sameTask = $nextSchedule->command('inspire')->everyMinute()->runInBackground();
        $nextRegistry = new CronRegistry;
        $nextRegistry->adopt($nextSchedule);
        $this->assertSame($event->mutexName(), $sameTask->mutexName());
        $sameTask->finish($this->app, 2);
        $this->assertDatabaseHas('cms_cron_runs', ['status' => 'failed', 'exit_code' => 2]);
        $this->assertDatabaseCount('cms_cron_runs', 1);
    }

    public function test_explicit_plugin_registration_supports_unnamed_callbacks_and_availability(): void
    {
        $schedule = new Schedule;
        $event = $schedule->call(fn () => null)->hourly();
        $registry = new CronRegistry;
        $registry->describe($event, 'custom.reconcile', 'Reconciliação', available: fn () => false);
        $registry->adopt($schedule);
        $this->assertCount(1, $registry->tasks());
        $this->assertFalse($event->filtersPass($this->app));
        $this->assertSame('Reconciliação', $registry->tasks()[0]['label']);
    }

    public function test_queue_lock_does_not_start_a_second_worker(): void
    {
        config(['queue.default' => 'database']);
        $lock = Cache::lock('cms-cron:queue-process:database', 7200);
        $this->assertTrue($lock->get());
        try { $this->artisan('cms:queue:process')->assertSuccessful(); } finally { $lock->release(); }
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_long_pending_backup_is_not_queued_again_on_each_tick(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        \Pcteckserv\CmsCore\Models\BackupPlan::create([
            'name' => 'Cron regression', 'enabled' => true, 'type' => 'database',
            'frequency' => 'daily', 'run_at' => '02:00', 'timezone' => 'Europe/Lisbon',
            'next_run_at' => now()->subMinute(), 'storage_mode' => 'local',
        ]);
        $this->artisan('cms:backup:run-due')->assertSuccessful();
        $this->travel(2)->minutes();
        $this->artisan('cms:backup:run-due')->assertSuccessful();
        \Illuminate\Support\Facades\Queue::assertPushed(\Pcteckserv\CmsCore\Jobs\CreateBackupJob::class, 1);
    }

    private function user(?array $permissions = null): User
    {
        $role = Role::firstOrCreate(['key' => $permissions === null ? 'core.super_admin' : 'test.cron_reader'], ['name' => 'Cron test']);
        foreach ($permissions ?? [] as $permission) {
            $model = Permission::firstOrCreate(['key' => $permission], ['label' => $permission, 'group' => 'Cronjobs']);
            $role->permissions()->syncWithoutDetaching([$model->id]);
        }
        $user = User::factory()->create();
        $user->cmsRoles()->sync([$role->id]);
        return $user;
    }
}
