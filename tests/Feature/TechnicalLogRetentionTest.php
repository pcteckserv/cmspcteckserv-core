<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pcteckserv\CmsCore\Services\Cron\CronRegistry;
use Tests\TestCase;

class TechnicalLogRetentionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
    }

    private function runRow(string $key, string $status, $start, $finish = null): int
    {
        return DB::table('cms_cron_runs')->insertGetId(['task_key' => $key, 'status' => $status, 'started_at' => $start, 'finished_at' => $finish]);
    }

    public function test_two_days_preserve_boundaries_active_runs_last_states_and_audit(): void
    {
        $old = now()->subDays(3);
        $cutoff = now()->subDays(2);
        $obsolete = $this->runRow('frequent', 'failed', $old, $old);
        $recent = $this->runRow('frequent', 'success', now()->subHour(), now()->subHour());
        $weekly = $this->runRow('weekly', 'success', now()->subWeek(), now()->subWeek());
        $active = $this->runRow('active', 'running', $old);
        $boundary = $this->runRow('frequent', 'success', $cutoff, $cutoff);
        $justFinished = $this->runRow('frequent', 'success', $old, now()->subMinute());
        $unfinished = $this->runRow('frequent', 'failed', $old);
        DB::table('cms_backup_scheduler_heartbeats')->insert([
            ['ran_at' => $old], ['ran_at' => $cutoff], ['ran_at' => now()],
        ]);
        DB::table('cms_activity_logs')->insert(['action' => 'audit.keep', 'created_at' => $old]);
        DB::table('cms_backup_audit_logs')->insert(['action' => 'backup.keep', 'result' => 'success', 'created_at' => $old]);
        DB::table('cms_backup_runs')->insert(['type' => 'full', 'status' => 'success', 'created_at' => $old]);

        $this->artisan('cms:logs:prune')->assertSuccessful();

        $this->assertDatabaseMissing('cms_cron_runs', ['id' => $obsolete]);
        foreach ([$recent, $weekly, $active, $boundary, $justFinished, $unfinished] as $id) {
            $this->assertDatabaseHas('cms_cron_runs', ['id' => $id]);
        }
        $this->assertDatabaseCount('cms_backup_scheduler_heartbeats', 2);
        $this->assertDatabaseCount('cms_activity_logs', 1);
        $this->assertDatabaseCount('cms_backup_audit_logs', 1);
        $this->assertDatabaseCount('cms_backup_runs', 1);
    }

    public function test_preserves_last_backup_signal_even_if_scheduler_has_stopped(): void
    {
        DB::table('cms_backup_scheduler_heartbeats')->insert([['ran_at' => now()->subWeek()], ['ran_at' => now()->subDays(3)]]);
        $this->artisan('cms:logs:prune')->assertSuccessful();
        $this->assertDatabaseCount('cms_backup_scheduler_heartbeats', 1);
        $this->assertDatabaseHas('cms_backup_scheduler_heartbeats', ['ran_at' => now()->subDays(3)->format('Y-m-d H:i:s')]);
    }

    public function test_retention_can_be_changed_disabled_and_invalid_values_delete_nothing(): void
    {
        DB::table('cms_backup_scheduler_heartbeats')->insert([['ran_at' => now()->subDays(3)], ['ran_at' => now()]]);
        config(['cms-cron.log_retention_days' => 7]);
        $this->artisan('cms:logs:prune')->assertSuccessful();
        $this->assertDatabaseCount('cms_backup_scheduler_heartbeats', 2);
        foreach ([null, ''] as $value) {
            config(['cms-cron.log_retention_days' => $value]);
            $this->artisan('cms:logs:prune')->assertSuccessful();
        }
        foreach ([0, -1, 'invalid', 2.5] as $value) {
            config(['cms-cron.log_retention_days' => $value]);
            $this->artisan('cms:logs:prune')->assertFailed();
            $this->assertDatabaseCount('cms_backup_scheduler_heartbeats', 2);
        }
        config(['cms-cron.log_retention_days' => 2]);
        $this->artisan('cms:logs:prune')->assertSuccessful();
        $this->assertDatabaseCount('cms_backup_scheduler_heartbeats', 1);
    }

    public function test_cleanup_is_bounded_and_can_resume_a_large_backlog(): void
    {
        for ($batch = 0; $batch < 21; $batch++) {
            DB::table('cms_backup_scheduler_heartbeats')->insert(array_fill(0, 1000, ['ran_at' => now()->subWeek()]));
        }
        $this->artisan('cms:logs:prune')->assertSuccessful();
        $this->assertDatabaseCount('cms_backup_scheduler_heartbeats', 1000);
        $this->artisan('cms:logs:prune')->assertSuccessful();
        $this->assertDatabaseCount('cms_backup_scheduler_heartbeats', 1);
    }

    public function test_hourly_cleanup_is_registered_and_tolerates_missing_optional_tables(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command ?? '', 'cms:logs:prune'));
        $this->assertCount(1, $events);
        $this->assertSame('0 * * * *', $events->first()->expression);
        $this->assertTrue($events->first()->withoutOverlapping);
        $this->assertTrue(collect(app(CronRegistry::class)->tasks())->contains(fn ($task) => $task['label'] === 'Limpeza de registos técnicos'));
        Schema::drop('cms_cron_runs');
        Schema::drop('cms_backup_scheduler_heartbeats');
        $this->artisan('cms:logs:prune')->assertSuccessful();
    }

    public function test_index_migration_preserves_existing_heartbeat_data(): void
    {
        $migration = require dirname(__DIR__, 2).'/database/migrations/2026_12_10_000001_index_backup_scheduler_heartbeats.php';
        DB::table('cms_backup_scheduler_heartbeats')->insert(['ran_at' => now()]);
        $migration->down();
        $migration->up();
        $this->assertTrue(Schema::hasIndex('cms_backup_scheduler_heartbeats', ['ran_at']));
        $this->assertDatabaseCount('cms_backup_scheduler_heartbeats', 1);
        $migration->up();
        $this->assertDatabaseCount('cms_backup_scheduler_heartbeats', 1);
    }
}
