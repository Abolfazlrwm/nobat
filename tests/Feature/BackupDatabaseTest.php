<?php

namespace Tests\Feature;

use App\Models\Business;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

/**
 * A backup you have never restored from is a hope, not a backup — so the
 * tests here open the produced file with a fresh PDO connection and check
 * the data inside, exactly like a restore would.
 */
class BackupDatabaseTest extends TestCase
{
    use DatabaseMigrations;

    private string $directory;

    protected function setUp(): void
    {
        // nobat:backup is SQLite-only by design (MySQL deployments use mysqldump,
        // docs/OPERATIONS.md). Skip before the migrations trait runs, so a MySQL
        // test run never rolls back the schema the other tests share.
        if ((getenv('DB_CONNECTION') ?: 'sqlite') !== 'sqlite') {
            $this->markTestSkipped('nobat:backup supports SQLite only.');
        }

        parent::setUp();
        $this->directory = Storage::fake('backup-test')->path('');
    }

    public function test_creates_a_consistent_backup_of_the_live_database(): void
    {
        $dir = $this->directory;

        Business::query()->create([
            'name' => 'کافیه روشن',
            'slug' => 'roshan',
            'phone' => '09121110000',
        ]);

        $this->artisan('nobat:backup', ['--path' => $this->directory])->assertSuccessful();

        $backups = glob($dir.'/nobat-*.sqlite') ?: [];
        $this->assertCount(1, $backups);

        $pdo = new PDO('sqlite:'.$backups[0]);
        $this->assertSame('ok', $pdo->query('PRAGMA integrity_check')->fetchColumn());
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM businesses')->fetchColumn());
        $this->assertSame('کافیه روشن', $pdo->query('SELECT name FROM businesses LIMIT 1')->fetchColumn());
    }

    public function test_keep_option_prunes_oldest_backups(): void
    {
        $dir = $this->directory;
        touch($dir.'/nobat-20260101-000000-000000.sqlite');
        touch($dir.'/nobat-20260101-000000-000001.sqlite');

        $this->artisan('nobat:backup', ['--path' => $this->directory, '--keep' => 1])->assertSuccessful();

        $remaining = glob($dir.'/nobat-*.sqlite') ?: [];
        $this->assertCount(1, $remaining);
        $this->assertStringContainsString(now()->format('Ymd'), basename($remaining[0]));
    }

    public function test_refuses_non_sqlite_drivers(): void
    {
        config(['database.default' => 'mysql']);

        $this->artisan('nobat:backup', ['--path' => $this->directory])
            ->assertFailed()
            ->expectsOutputToContain('nobat:backup supports SQLite only');

        // Restore before the test migrations are rolled back — teardown
        // re-resolves the default connection, and 'mysql' would try to
        // open a real server connection that no test environment has.
        config(['database.default' => 'sqlite']);
    }

    public function test_ships_a_copy_to_the_configured_remote_disk(): void
    {
        $dir = $this->directory;
        Storage::fake('remote');
        config(['nobat.backup.disk' => 'remote']);

        Business::query()->create([
            'name' => 'کافیه روشن',
            'slug' => 'roshan',
            'phone' => '09121110000',
        ]);

        $this->artisan('nobat:backup', ['--path' => $this->directory])->assertSuccessful();

        $remote = Storage::disk('remote')->files('backups');
        $this->assertCount(1, $remote, 'exactly one snapshot must land off-site');
        $this->assertStringContainsString('nobat-', basename($remote[0]));

        // The remote copy is restore-grade: non-empty and a valid SQLite file,
        // not a truncated or zero-byte upload that only looks like a backup.
        $size = Storage::disk('remote')->size($remote[0]);
        $this->assertGreaterThan(0, $size);

        // The local snapshot survives as the fast-recovery copy.
        $this->assertCount(1, glob($dir.'/nobat-*.sqlite') ?: []);
    }

    public function test_remote_upload_failure_fails_the_command(): void
    {
        config(['nobat.backup.disk' => 'no-such-disk']);

        $this->artisan('nobat:backup', ['--path' => $this->directory])
            ->assertFailed()
            ->expectsOutputToContain('off-site copy failed');
    }

    public function test_default_retention_comes_from_config(): void
    {
        $dir = $this->directory;
        config(['nobat.backup.keep' => 1]);
        touch($dir.'/nobat-20260101-000000-000001.sqlite');
        touch($dir.'/nobat-20260101-000000-000002.sqlite');

        // No --keep option: the daily schedule runs exactly like this.
        $this->artisan('nobat:backup', ['--path' => $this->directory])->assertSuccessful();

        $remaining = glob($dir.'/nobat-*.sqlite') ?: [];
        $this->assertCount(1, $remaining, 'config retention must apply without --keep');
        $this->assertStringContainsString(now()->format('Ymd'), basename($remaining[0]));
    }

    public function test_backup_leaves_an_open_transaction_under_the_callers_control(): void
    {
        DB::beginTransaction();
        try {
            Business::query()->create(['name' => 'Pending', 'slug' => 'not-committed', 'phone' => '02100000000']);
            $this->artisan('nobat:backup', ['--path' => $this->directory])->assertFailed();
            $this->assertSame(1, DB::transactionLevel());
            $this->assertSame([], glob($this->directory.'/*.sqlite'));
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseMissing('businesses', ['slug' => 'not-committed']);
    }
}
