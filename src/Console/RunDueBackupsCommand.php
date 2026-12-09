<?php

namespace Pcteckserv\CmsCore\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pcteckserv\CmsCore\Jobs\CreateBackupJob;
use Pcteckserv\CmsCore\Models\BackupSchedulerHeartbeat;
use Pcteckserv\CmsCore\Services\Backups\BackupSchedulerService;

class RunDueBackupsCommand extends Command
{
    protected $signature = 'cms:backup:run-due';
    protected $description = 'Coloca em fila os planos de backup que estão vencidos.';

    public function handle(BackupSchedulerService $scheduler): int
    {
        BackupSchedulerHeartbeat::query()->create(['ran_at' => now()]);

        foreach ($scheduler->duePlans() as $plan) {
            DB::transaction(function () use ($plan, $scheduler): void {
                $current = $plan->newQuery()->whereKey($plan->id)->lockForUpdate()->first();
                if (! $current || ! $current->enabled || ($current->next_run_at && $current->next_run_at->isFuture())) {
                    return;
                }
                // Claim this occurrence before dispatch; a long job must not be queued every minute.
                $current->forceFill(['next_run_at' => $scheduler->nextRunAt($current)])->save();
                CreateBackupJob::dispatch($current->id, $current->type, 'automatic');
                $this->line('Plano em fila: '.$current->name);
            });
        }

        return self::SUCCESS;
    }
}
