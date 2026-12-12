<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use PDO;
use PDOException;
use Throwable;

class BackupSqliteDatabase extends Command
{
    protected $signature = 'db:backup
        {--days= : Number of days of backups to keep. Defaults to backup.retention_days (14).}
        {--connection= : Database connection to back up. Defaults to the default connection.}';

    protected $description = 'Create a consistent SQLite backup and prune backups older than the retention window';

    private const BACKUP_PATTERN = '/^ipad-survey-\d{4}-\d{2}-\d{2}-\d{6}(?:-\d+)?\.sqlite$/';

    public function handle(): int
    {
        try {
            $days = $this->retentionDays();
            $database = $this->sqliteDatabasePath();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $directory = (string) config('backup.directory');
        File::ensureDirectoryExists($directory);

        $destination = $this->uniqueBackupPath($directory);
        $pdo = null;

        try {
            $pdo = new PDO('sqlite:'.$database, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $pdo->exec('VACUUM INTO '.$pdo->quote($destination));
        } catch (PDOException $exception) {
            if (is_file($destination)) {
                File::delete($destination);
            }

            $this->error('SQLite backup failed: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            $pdo = null;
        }

        $removed = $this->prune($directory, $days);

        $this->info('Backup written to '.$destination);
        $this->line('Pruned '.$removed.' expired backup'.($removed === 1 ? '' : 's').'.');

        return self::SUCCESS;
    }

    private function retentionDays(): int
    {
        $option = $this->option('days');
        $days = ($option === null || $option === '')
            ? config('backup.retention_days', 14)
            : $option;

        if (is_string($days) && ! preg_match('/^\d+$/', $days)) {
            throw new \InvalidArgumentException('Retention days must be a positive integer.');
        }

        $days = (int) $days;

        if ($days < 1) {
            throw new \InvalidArgumentException('Retention days must be a positive integer.');
        }

        return $days;
    }

    private function sqliteDatabasePath(): string
    {
        $connection = $this->option('connection') ?: config('database.default');
        $config = config('database.connections.'.$connection);

        if (! is_array($config) || ($config['driver'] ?? null) !== 'sqlite') {
            throw new \RuntimeException('SQLite backups require a sqlite database connection.');
        }

        $database = $config['database'] ?? null;

        if (! is_string($database) || $database === '' || $database === ':memory:') {
            throw new \RuntimeException('SQLite backups require a file-backed database.');
        }

        return $database;
    }

    private function uniqueBackupPath(string $directory): string
    {
        $stamp = now()->format('Y-m-d-His');
        $path = $directory.'/ipad-survey-'.$stamp.'.sqlite';
        $suffix = 2;

        while (is_file($path)) {
            $path = $directory.'/ipad-survey-'.$stamp.'-'.$suffix.'.sqlite';
            $suffix++;
        }

        return $path;
    }

    private function prune(string $directory, int $days): int
    {
        $cutoff = now()->subDays($days)->getTimestamp();
        $removed = 0;

        foreach (File::files($directory) as $file) {
            if (preg_match(self::BACKUP_PATTERN, $file->getFilename()) !== 1) {
                continue;
            }

            if ($file->getMTime() >= $cutoff) {
                continue;
            }

            File::delete($file->getPathname());
            $removed++;
        }

        return $removed;
    }
}
