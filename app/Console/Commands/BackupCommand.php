<?php

namespace App\Console\Commands;

use App\Shared\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Respaldo comprimido de la base de datos con mysqldump.
 *
 * - Guarda en storage/app/private/backups (fuera de public/).
 * - La contraseña NO va en la línea de comandos: se pasa con un archivo de
 *   opciones temporal (permisos restringidos) que se borra al terminar.
 * - Elimina respaldos más antiguos que --keep días (por defecto 14).
 * - Binario: DB_DUMP_BINARY_PATH en .env, o mysqldump del PATH / de XAMPP.
 */
class BackupCommand extends Command
{
    protected $signature = 'erp:backup {--keep=14 : Días de retención de respaldos}';

    protected $description = 'Genera un respaldo comprimido de la base de datos y depura los antiguos.';

    public function handle(AuditLogger $audit): int
    {
        $db = config('database.connections.'.config('database.default'));
        if (($db['driver'] ?? null) !== 'mysql' && ($db['driver'] ?? null) !== 'mariadb') {
            $this->error('El respaldo solo soporta MySQL/MariaDB.');

            return self::FAILURE;
        }

        $dir = storage_path('app/private/backups');
        File::ensureDirectoryExists($dir, 0750);

        $file = sprintf('%s/%s-%s.sql.gz', $dir, preg_replace('/[^A-Za-z0-9_-]/', '', (string) $db['database']), now()->format('Ymd-His'));
        $options = tempnam(sys_get_temp_dir(), 'erpbk');
        chmod($options, 0600);
        file_put_contents($options, "[client]\nuser=\"{$this->esc((string) $db['username'])}\"\npassword=\"{$this->esc((string) ($db['password'] ?? ''))}\"\nhost=\"{$this->esc((string) $db['host'])}\"\nport=".(int) $db['port']."\n");

        $gz = gzopen($file, 'wb9');
        $process = new Process([
            $this->binary(), "--defaults-extra-file={$options}", '--single-transaction', '--skip-lock-tables',
            '--routines', '--default-character-set=utf8mb4', (string) $db['database'],
        ]);
        $process->setTimeout(1800);

        try {
            $process->run(function (string $type, string $buffer) use ($gz) {
                if ($type === Process::OUT) {
                    gzwrite($gz, $buffer);
                }
            });
        } finally {
            gzclose($gz);
            @unlink($options);
        }

        if (! $process->isSuccessful()) {
            @unlink($file);
            // El mensaje de error de mysqldump no contiene la contraseña (no va en argumentos).
            $this->error('Falló el respaldo: '.trim(mb_substr($process->getErrorOutput(), 0, 300)));
            $audit->log('backup.failed', 'Respaldo fallido', null, []);

            return self::FAILURE;
        }

        $size = filesize($file);
        $this->info(sprintf('Respaldo creado: %s (%s KB)', basename($file), number_format($size / 1024, 1)));
        $audit->log('backup.created', 'Respaldo de base de datos creado', null, ['file' => basename($file), 'bytes' => $size]);

        $removed = 0;
        $limit = now()->subDays(max(1, (int) $this->option('keep')))->getTimestamp();
        foreach (File::glob($dir.'/*.sql.gz') as $old) {
            if ($old !== $file && filemtime($old) < $limit) {
                unlink($old);
                $removed++;
            }
        }
        if ($removed > 0) {
            $this->line("Respaldos antiguos eliminados: {$removed}");
        }

        return self::SUCCESS;
    }

    private function esc(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
    }

    private function binary(): string
    {
        $configured = (string) env('DB_DUMP_BINARY_PATH', '');
        if ($configured !== '') {
            return $configured;
        }

        $xampp = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';

        return PHP_OS_FAMILY === 'Windows' && is_file($xampp) ? $xampp : 'mysqldump';
    }
}
