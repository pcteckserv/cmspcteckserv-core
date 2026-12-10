<?php

namespace Pcteckserv\CmsCore\Services\Backups;

final class BackupQueue
{
    public static function connection(): string
    {
        $connection = (string) config('queue.default');
        $driver = config('queue.connections.'.$connection.'.driver');
        // A backup must never run inline or after the HTTP response in a web process.
        if (in_array($driver, ['sync', 'null', 'deferred', 'background', 'failover'], true)) {
            if (config('queue.connections.database.driver') !== 'database') {
                throw new BackupException('Configure uma fila database para executar backups em segundo plano.');
            }
            return 'database';
        }
        if (! is_string($driver) || $driver === '') {
            throw new BackupException('A ligação da fila de backups não está configurada.');
        }
        return $connection;
    }
}
