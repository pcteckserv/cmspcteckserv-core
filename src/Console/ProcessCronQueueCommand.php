<?php

namespace Pcteckserv\CmsCore\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProcessCronQueueCommand extends Command
{
    protected $signature = 'cms:queue:process';
    protected $description = 'Processa um ciclo limitado da fila, sem worker permanente.';

    public function handle(): int
    {
        if (! config('cms-cron.queue.enabled', true)) {
            return self::SUCCESS;
        }
        $connection = config('queue.default');
        $driver = config('queue.connections.'.$connection.'.driver');
        if (in_array($driver, ['sync', 'null', 'deferred', 'background', 'failover'], true)) {
            $connection = \Pcteckserv\CmsCore\Services\Backups\BackupQueue::connection();
            $driver = config('queue.connections.'.$connection.'.driver');
        }
        if (! in_array($driver, ['database', 'redis'], true)) {
            $this->error('O processamento pelo cron suporta filas database e redis.');
            return self::FAILURE;
        }
        if (app('queue')->connected($connection)) {
            $this->error('Execute este comando num processo Artisan próprio, antes de abrir a ligação da fila.');
            return self::FAILURE;
        }
        $timeout = max(60, min(3600, (int) config('cms-cron.queue.timeout', 3600)));
        $lock = Cache::lock('cms-cron:queue-process:'.$connection, 7200);
        if (! $lock->get()) {
            $this->info('Já existe um ciclo da fila em execução.');
            return self::SUCCESS;
        }
        $retryKey = 'queue.connections.'.$connection.'.retry_after';
        $originalRetry = config($retryKey);
        try {
            $queues = config('cms-cron.queue.queues', ['default']);
            if ($driver === 'database') {
                $database = DB::connection(config('queue.connections.'.$connection.'.connection'));
                $table = config('queue.connections.'.$connection.'.table', 'jobs');
                if (! Schema::connection($database->getName())->hasTable($table)) {
                    $this->error('A tabela da fila ainda não está instalada.');
                    return self::FAILURE;
                }
                $queues = array_merge($database->table($table)->select('queue')->groupBy('queue')->orderByRaw('MIN(id)')->pluck('queue')->all(), $queues);
            }
            $queues = array_values(array_unique(array_filter($queues, fn ($queue) => is_string($queue) && preg_match('/^[a-zA-Z0-9._:-]+$/D', $queue))));
            if ($queues === []) {
                $this->error('Não existem nomes de filas válidos configurados.');
                return self::FAILURE;
            }
            // This process owns the cron worker; its reservation must outlive a long backup.
            config([$retryKey => max((int) $originalRetry, $timeout + 60)]);
            $status = Artisan::call('queue:work', [
                'connection' => $connection, '--queue' => implode(',', $queues),
                '--stop-when-empty' => true, '--sleep' => 1, '--tries' => 3,
                '--timeout' => $timeout,
                '--max-time' => max(1, min(50, (int) config('cms-cron.queue.max_time', 45))),
                '--max-jobs' => max(1, min(100, (int) config('cms-cron.queue.max_jobs', 25))),
            ]);
            // Worker output can contain private job arguments; do not copy it to the dashboard.
            $this->info('Ciclo da fila terminado. Consulte Tarefas para ver falhas individuais.');
            return $status;
        } finally {
            config([$retryKey => $originalRetry]);
            $lock->release();
        }
    }
}
