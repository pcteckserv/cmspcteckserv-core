<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Pcteckserv\CmsCore\Models\BackupDestination;
use Pcteckserv\CmsCore\Models\BackupPlan;
use Pcteckserv\CmsCore\Models\Role;
use Pcteckserv\CmsCore\Services\Backups\BackupException;
use Pcteckserv\CmsCore\Services\Backups\BackupManager;
use Pcteckserv\CmsCore\Services\Backups\BackupStorageService;
use Tests\TestCase;

class BackupStorageQuotaTest extends TestCase
{
    use RefreshDatabase;

    private function destination(int $limit = 10): BackupDestination
    {
        Storage::fake('quota');

        return BackupDestination::create(['name' => 'Quota', 'disk' => 'quota', 'protocol' => 'local', 'remote_path' => 'backups', 'storage_limit_bytes' => $limit]);
    }

    public function test_counts_nested_and_untracked_files_but_not_other_folders(): void
    {
        $destination = $this->destination();
        Storage::disk('quota')->put('backups/old.zip', '123');
        Storage::disk('quota')->put('backups/nested/protected.zip', '4567');
        Storage::disk('quota')->put('other/file', 'not counted');
        $this->assertSame(7, app(BackupStorageService::class)->refreshUsage($destination));
        $this->assertSame(7, $destination->fresh()->storage_used_bytes);
        app(BackupStorageService::class)->assertCapacity($destination, 3);
        $this->expectException(BackupException::class);
        app(BackupStorageService::class)->assertCapacity($destination, 4);
    }

    public function test_rechecks_actual_usage_and_blocks_before_upload(): void
    {
        $destination = $this->destination();
        app(BackupStorageService::class)->refreshUsage($destination);
        Storage::disk('quota')->put('backups/old.zip', str_repeat('x', 10));
        $file = tempnam(sys_get_temp_dir(), 'quota-');
        file_put_contents($file, '123');
        try {
            app(BackupStorageService::class)->put($destination, $file, 'new.zip');
            $this->fail('Expected quota refusal');
        } catch (BackupException $exception) {
            $this->assertStringContainsString('limite', $exception->getMessage());
            Storage::disk('quota')->assertMissing('backups/new.zip');
            Storage::disk('quota')->assertExists('backups/old.zip');
        } finally {
            unlink($file);
        }
    }

    public function test_full_destination_and_oversized_archive_block_entire_backup(): void
    {
        Mail::fake();
        $destination = $this->destination(1);
        Storage::fake('local');
        $plan = BackupPlan::create(['name' => 'Quota', 'destination_id' => $destination->id, 'storage_mode' => 'local_and_remote', 'included_paths' => ['public']]);
        foreach (['', 'x'] as $existing) {
            Storage::disk('quota')->put('backups/old.zip', $existing);
            $run = app(BackupManager::class)->create($plan->fresh('destination'), 'files');
            $this->assertSame('failed', $run->status);
            $this->assertStringContainsString('limite', $run->failure_reason);
            $this->assertNull($run->local_path);
            $this->assertNull($run->remote_path);
        }
    }

    public function test_unknown_usage_blocks_and_clears_stale_measurement(): void
    {
        $destination = $this->destination();
        $destination->forceFill(['disk' => 'missing-quota-disk', 'storage_used_bytes' => 0, 'storage_checked_at' => now()])->save();
        try {
            app(BackupStorageService::class)->assertCapacity($destination, 1);
            $this->fail('Expected unavailable destination refusal');
        } catch (BackupException $exception) {
            $this->assertNull($destination->fresh()->storage_checked_at);
        }
    }

    public function test_no_limit_preserves_existing_behaviour(): void
    {
        $destination = $this->destination();
        $destination->update(['storage_limit_bytes' => null, 'disk' => 'missing-quota-disk']);
        app(BackupStorageService::class)->assertCapacity($destination, PHP_INT_MAX);
        $this->assertNull($destination->storage_checked_at);
    }

    public function test_google_usage_includes_paginated_files_and_nested_folders(): void
    {
        $destination = $this->destination();
        $destination->update(['protocol' => 'google', 'google_folder_id' => 'root', 'google_tokens' => ['refresh_token' => 'fake', 'access_token' => 'fake', 'expires_at' => time() + 3600]]);
        Http::fakeSequence()
            ->push(['files' => [['id' => 'nested', 'mimeType' => 'application/vnd.google-apps.folder'], ['size' => '3']], 'nextPageToken' => 'second'])
            ->push(['files' => [['size' => '2']]])
            ->push(['files' => [['size' => '4']]]);
        $this->assertSame(9, app(BackupStorageService::class)->refreshUsage($destination));
        Http::assertSentCount(3);
    }

    public function test_quota_route_is_protected(): void
    {
        $destination = $this->destination();
        $this->post(route('admin.backups.destinations.storage', $destination), ['storage_limit_gb' => '20'])->assertRedirect(route('login'));
        $this->assertSame(10, $destination->fresh()->storage_limit_bytes);
    }

    public function test_admin_can_save_decimal_quota_and_remove_it_without_changing_credentials(): void
    {
        $destination = $this->destination();
        $destination->update(['password' => 'preserved']);
        $role = Role::firstOrCreate(['key' => 'core.super_admin'], ['name' => 'Super Admin', 'is_protected' => true]);
        $user = User::factory()->create();
        $user->cmsRoles()->sync([$role->id]);
        $route = route('admin.backups.destinations.storage', $destination);
        $this->actingAs($user)->post($route, ['storage_limit_gb' => '20,000'])->assertSessionHasNoErrors();
        $this->assertSame(20000000000, $destination->fresh()->storage_limit_bytes);
        $this->assertSame('preserved', $destination->fresh()->password_plain);
        $this->post($route, ['storage_limit_gb' => '-1'])->assertSessionHasErrors('storage_limit_gb');
        $this->post($route, ['storage_limit_gb' => ['invalid']])->assertSessionHasErrors('storage_limit_gb');
        $this->assertSame(20000000000, $destination->fresh()->storage_limit_bytes);
        $this->post($route, ['storage_limit_gb' => ''])->assertSessionHasNoErrors();
        $this->assertNull($destination->fresh()->storage_limit_bytes);
        $this->get(route('admin.backups.index'))->assertOk()->assertSee('Espaço dos backups no destino')->assertSeeInOrder(['Ver site', 'data-cms-help-widget'], false);
    }

    public function test_employee_without_configuration_permission_cannot_change_quota(): void
    {
        $destination = $this->destination();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('admin.backups.destinations.storage', $destination), ['storage_limit_gb' => '20'])->assertForbidden();
        $this->assertSame(10, $destination->fresh()->storage_limit_bytes);
    }

    public function test_upgrade_adds_quota_without_changing_existing_destination_identity_or_password(): void
    {
        $destination = $this->destination();
        $destination->update(['password' => 'upgrade-secret']);
        $id = $destination->id;
        $encrypted = $destination->getRawOriginal('password');
        $migration = require dirname(__DIR__, 2).'/database/migrations/2026_12_12_000001_add_backup_destination_quota.php';
        $migration->down();
        $migration->up();
        $destination->refresh();
        $this->assertSame($id, $destination->id);
        $this->assertSame($encrypted, $destination->getRawOriginal('password'));
        $this->assertSame('upgrade-secret', $destination->password_plain);
        $this->assertNull($destination->storage_limit_bytes);
        $this->assertNull($destination->storage_checked_at);
    }
}
