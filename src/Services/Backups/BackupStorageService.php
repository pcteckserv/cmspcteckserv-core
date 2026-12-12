<?php

namespace Pcteckserv\CmsCore\Services\Backups;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Pcteckserv\CmsCore\Models\BackupDestination;
use Pcteckserv\CmsCore\Services\Backups\BackupException as RuntimeException;

class BackupStorageService
{
    public function __construct(private readonly GoogleDriveBackupService $google, private readonly FtpBackupService $ftp) {}

    public function put(BackupDestination $destination, string $localFile, string $filename): string
    {
        $size = filesize($localFile);
        if ($size === false) {
            throw new RuntimeException('Não foi possível determinar o tamanho do backup.');
        }
        $this->assertCapacity($destination, $size);
        if ($destination->protocol === 'google') {
            return $this->google->put($destination, $localFile, $filename);
        }
        $path = rtrim($destination->remote_path, '/').'/'.basename($filename);
        $this->assertSafeRemotePath($destination, $path);
        if (in_array($destination->protocol, ['ftp', 'ftps'], true)) {
            $this->ftp->put($destination, $localFile, $path);
        } else {
            $stream = fopen($localFile, 'rb');
            if ($stream === false) {
                throw new RuntimeException('Não foi possível abrir o backup.');
            }
            try {
                if (! Storage::disk($destination->disk)->put($path, $stream)) {
                    throw new RuntimeException('Não foi possível enviar o backup.');
                }
            } finally {
                fclose($stream);
            }
            if (! Storage::disk($destination->disk)->exists($path)) {
                throw new RuntimeException('O destino não confirmou o backup.');
            }
        }

        return $path;
    }

    public function delete(BackupDestination $destination, string $path): void
    {
        if ($destination->protocol === 'google') {
            $this->google->delete($destination, $path);

            return;
        }
        $this->assertSafeRemotePath($destination, $path);
        if (in_array($destination->protocol, ['ftp', 'ftps'], true)) {
            $this->ftp->delete($destination, $path);
        } elseif (! Storage::disk($destination->disk)->delete($path)) {
            throw new RuntimeException('Não foi possível eliminar o backup remoto.');
        }
    }

    public function download(BackupDestination $destination, string $path, string $target): void
    {
        if ($destination->protocol === 'google') {
            $this->google->download($destination, $path, $target);

            return;
        }
        $this->assertSafeRemotePath($destination, $path);
        if (in_array($destination->protocol, ['ftp', 'ftps'], true)) {
            $this->ftp->download($destination, $path, $target);

            return;
        }
        $input = Storage::disk($destination->disk)->readStream($path);
        if (! is_resource($input)) {
            throw new RuntimeException('Não foi possível ler o backup.');
        }
        $output = fopen($target, 'wb');
        try {
            if (! $output || stream_copy_to_stream($input, $output) === false) {
                throw new RuntimeException('Não foi possível ler o backup.');
            }
        } finally {
            fclose($input);
            if (is_resource($output)) {
                fclose($output);
            }
        }
    }

    public function test(BackupDestination $destination): void
    {
        $file = tempnam(sys_get_temp_dir(), 'cms-backup-test-');
        if ($file === false) {
            throw new RuntimeException('Não foi possível criar o teste.');
        }
        file_put_contents($file, 'teste');
        $path = null;
        try {
            $path = $this->put($destination, $file, '.cms-backup-test-'.Str::uuid().'.txt');
        } finally {
            @unlink($file);
            if ($path !== null) {
                $this->delete($destination, $path);
            }
        }
    }

    public function refreshUsage(BackupDestination $destination): int
    {
        try {
            if ($destination->protocol === 'google') {
                $used = $this->google->usage($destination);
            } elseif (in_array($destination->protocol, ['ftp', 'ftps'], true)) {
                $used = $this->ftp->usage($destination);
            } else {
                $disk = Storage::disk($destination->disk);
                $used = 0;
                foreach ($disk->allFiles($destination->remote_path) as $path) {
                    $used += $disk->size($path);
                }
            }
            $destination->forceFill(['storage_used_bytes' => $used, 'storage_checked_at' => now()])->save();

            return $used;
        } catch (\Throwable $exception) {
            $destination->forceFill(['storage_used_bytes' => null, 'storage_checked_at' => null])->save();
            throw new BackupQuotaException('Não foi possível verificar a ocupação do destino. O backup com limite configurado foi bloqueado.', 0, $exception);
        }
    }

    public function assertCapacity(BackupDestination $destination, int $incomingBytes = 0): void
    {
        // Consultar sempre o destino: o valor mostrado no painel é apenas informativo.
        $destination->refresh();
        $limit = $destination->storage_limit_bytes;
        if ($limit === null) {
            return;
        }
        $used = $this->refreshUsage($destination);
        if ($used >= $limit || $incomingBytes > $limit - $used) {
            throw new BackupQuotaException('Backup bloqueado: o limite de espaço do destino foi atingido ou o backup excede o espaço disponível. Liberte espaço ou aumente o limite.');
        }
    }

    private function assertSafeRemotePath(BackupDestination $destination, string $path): void
    {
        $root = rtrim($destination->remote_path, '/').'/';
        if (preg_match('~(^|/)\.\.(/|$)|[\x00-\x1f\\\\]~', $path) || ! str_starts_with($path, $root) || $path === $root) {
            throw new RuntimeException('Caminho remoto inválido.');
        }
    }
}
