<?php

namespace Pcteckserv\CmsCore\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PruneTechnicalLogsCommand extends Command
{
    protected $signature = 'cms:logs:prune';

    protected $description = 'Limpa sinais antigos dos backups e execuções concluídas do cron, preservando o último estado.';

    public function handle(): int
    {
        $retention = config('cms-cron.log_retention_days', 2);
        if ($retention === null || $retention === '') {
            $this->info('A limpeza de registos técnicos está desativada.');

            return self::SUCCESS;
        }
        $days = filter_var($retention, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 36500]]);
        if ($days === false) {
            $this->error('A retenção tem de ser um número inteiro positivo de dias. Nenhum registo foi eliminado.');

            return self::FAILURE;
        }
        $cutoff = now()->subDays($days);
        $counts = [];
        if (Schema::hasTable('cms_backup_scheduler_heartbeats')) {
            $latest = DB::table('cms_backup_scheduler_heartbeats')->orderByDesc('ran_at')->orderByDesc('id')->value('id');
            $counts['Sinais dos backups'] = $this->prune(DB::table('cms_backup_scheduler_heartbeats')
                ->where('ran_at', '<', $cutoff)->when($latest !== null, fn (Builder $query) => $query->where('id', '<>', $latest)));
        }
        if (Schema::hasTable('cms_cron_runs')) {
            // Materialize the small list of task IDs: portable on MySQL and SQLite,
            // without a DELETE subquery that also selects from the target table.
            $latest = DB::table('cms_cron_runs')->selectRaw('MAX(id) AS id')->groupBy('task_key')->pluck('id')->all();
            $counts['Execuções do cron'] = $this->prune(DB::table('cms_cron_runs')
                ->whereIn('status', ['success', 'failed'])->where('started_at', '<', $cutoff)
                ->where('finished_at', '<', $cutoff)->whereNotIn('id', $latest));
        }
        foreach ($counts as $label => $count) {
            $this->info($label.' eliminados: '.$count.'.');
        }

        return self::SUCCESS;
    }

    private function prune(Builder $query): int
    {
        $deleted = 0;
        // Bound each hourly pass, including the first cleanup of a large backlog.
        // Recheck the predicates during DELETE so a changed row is not removed.
        for ($batch = 0; $batch < 20; $batch++) {
            $ids = (clone $query)->orderBy('id')->limit(1000)->pluck('id')->all();
            if ($ids === []) {
                break;
            }
            $deleted += (clone $query)->whereIn('id', $ids)->delete();
        }

        return $deleted;
    }
}
