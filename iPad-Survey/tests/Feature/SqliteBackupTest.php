<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

class SqliteBackupTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $path) {
            if (is_dir($path)) {
                File::deleteDirectory($path);
            } elseif (is_file($path)) {
                File::delete($path);
            }
        }

        parent::tearDown();
    }

    public function test_backup_command_writes_a_valid_snapshot_and_can_run_again(): void
    {
        $source = $this->tempPath('source.sqlite');
        $directory = $this->tempDirectory('backups');
        $pdo = new PDO('sqlite:'.$source);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE sample (id INTEGER PRIMARY KEY, note TEXT)');
        $pdo->exec("INSERT INTO sample (note) VALUES ('keep-me')");
        unset($pdo);

        config([
            'database.connections.backup_source' => [
                'driver' => 'sqlite',
                'database' => $source,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'backup.directory' => $directory,
            'backup.retention_days' => 14,
        ]);

        $this->artisan('db:backup', ['--connection' => 'backup_source'])
            ->expectsOutputToContain('Backup written to')
            ->assertSuccessful();

        $sourcePdo = new PDO('sqlite:'.$source);
        $sourcePdo->exec("INSERT INTO sample (note) VALUES ('after-backup')");
        unset($sourcePdo);

        $backups = File::files($directory);
        $this->assertCount(1, $backups);
        $this->assertMatchesRegularExpression(
            '/^ipad-survey-\d{4}-\d{2}-\d{2}-\d{6}\.sqlite$/',
            $backups[0]->getFilename(),
        );
        $this->assertStringStartsWith("SQLite format 3\0", File::get($backups[0]->getPathname()));

        $backupPdo = new PDO('sqlite:'.$backups[0]->getPathname());
        $notes = $backupPdo->query('SELECT note FROM sample ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(['keep-me'], $notes);

        $this->artisan('db:backup', ['--connection' => 'backup_source'])
            ->assertSuccessful();

        $this->assertCount(2, File::files($directory));
        $sourceNotes = (new PDO('sqlite:'.$source))
            ->query('SELECT note FROM sample ORDER BY id')
            ->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(['keep-me', 'after-backup'], $sourceNotes);
    }

    public function test_backup_prunes_files_older_than_the_retention_window(): void
    {
        $source = $this->tempPath('source.sqlite');
        $directory = $this->tempDirectory('backups');
        $pdo = new PDO('sqlite:'.$source);
        $pdo->exec('CREATE TABLE sample (id INTEGER PRIMARY KEY, note TEXT)');
        $pdo->exec("INSERT INTO sample (note) VALUES ('keep-me')");
        unset($pdo);

        $expired = $directory.'/ipad-survey-2000-01-01-000000.sqlite';
        $recent = $directory.'/ipad-survey-2099-01-01-000000.sqlite';
        $unrelated = $directory.'/notes.txt';
        File::put($expired, 'expired');
        File::put($recent, 'recent');
        File::put($unrelated, 'leave me');
        touch($expired, now()->subDays(15)->getTimestamp());
        touch($recent, now()->subDays(10)->getTimestamp());

        config([
            'database.connections.backup_source' => [
                'driver' => 'sqlite',
                'database' => $source,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'backup.directory' => $directory,
        ]);

        $this->artisan('db:backup', ['--connection' => 'backup_source', '--days' => 14])
            ->assertSuccessful();

        $this->assertFileDoesNotExist($expired);
        $this->assertFileExists($recent);
        $this->assertFileExists($unrelated);

        $kept = collect(File::files($directory))
            ->map(fn ($file) => $file->getFilename())
            ->filter(fn (string $name) => str_ends_with($name, '.sqlite'))
            ->values();
        $this->assertCount(2, $kept);
        $this->assertTrue($kept->contains('ipad-survey-2099-01-01-000000.sqlite'));
    }

    public function test_shorter_retention_can_be_configured_and_invalid_values_do_not_prune(): void
    {
        $source = $this->tempPath('source.sqlite');
        $directory = $this->tempDirectory('backups');
        $pdo = new PDO('sqlite:'.$source);
        $pdo->exec('CREATE TABLE sample (id INTEGER PRIMARY KEY)');
        unset($pdo);

        $tenDays = $directory.'/ipad-survey-2001-01-01-000000.sqlite';
        File::put($tenDays, 'keep until a shorter window');
        touch($tenDays, now()->subDays(10)->getTimestamp());

        config([
            'database.connections.backup_source' => [
                'driver' => 'sqlite',
                'database' => $source,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'backup.directory' => $directory,
            'backup.retention_days' => 7,
        ]);

        $this->artisan('db:backup', ['--connection' => 'backup_source', '--days' => 0])
            ->expectsOutputToContain('positive integer')
            ->assertFailed();
        $this->assertFileExists($tenDays);
        $this->assertCount(1, File::files($directory));

        $this->artisan('db:backup', ['--connection' => 'backup_source', '--days' => 'nope'])
            ->assertFailed();
        $this->assertFileExists($tenDays);

        $this->artisan('db:backup', ['--connection' => 'backup_source'])
            ->assertSuccessful();

        $this->assertFileDoesNotExist($tenDays);
    }

    public function test_retention_defaults_to_fourteen_days_in_storage_app_backups(): void
    {
        $this->assertSame(14, config('backup.retention_days'));
        $this->assertSame(storage_path('app/backups'), config('backup.directory'));
    }

    public function test_backup_refuses_non_sqlite_and_memory_databases(): void
    {
        $this->artisan('db:backup', ['--connection' => 'mysql'])
            ->expectsOutputToContain('sqlite')
            ->assertFailed();

        $this->artisan('db:backup')
            ->expectsOutputToContain('file-backed')
            ->assertFailed();
    }

    public function test_backup_command_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('db:backup')
            ->assertSuccessful();

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'db:backup'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
    }

    private function tempPath(string $filename): string
    {
        $path = sys_get_temp_dir().'/ipad-backup-'.uniqid('', true).'-'.$filename;
        $this->cleanup[] = $path;

        return $path;
    }

    private function tempDirectory(string $name): string
    {
        $path = sys_get_temp_dir().'/ipad-backup-'.uniqid('', true).'-'.$name;
        File::ensureDirectoryExists($path);
        $this->cleanup[] = $path;

        return $path;
    }
}
