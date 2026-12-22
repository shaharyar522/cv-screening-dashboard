<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TestSeeder;

/** Base for tests that use the database. */
abstract class DatabaseTestCase extends TestCase
{
    use RefreshDatabase;

    /** Roles and reference data are seeded once, then every test rolls back to them. */
    protected $seeder = TestSeeder::class;

    /**
     * Building the tables is the slowest part of the suite. Reuse the test database when the
     * migrations and seeders are unchanged and no earlier run left data behind.
     */
    protected function beforeRefreshingDatabase()
    {
        if (! str_contains(DB::getDatabaseName(), '_test')) {
            throw new \RuntimeException('Tests must use a test database, not '.DB::getDatabaseName().'.');
        }
        if (! RefreshDatabaseState::$migrated && Schema::hasTable('test_schema')) {
            RefreshDatabaseState::$migrated = DB::table('test_schema')->value('hash') === self::schemaHash()
                && collect(['users', 'candidates', 'cv_files', 'import_batches', 'settings'])->every(fn ($t) => DB::table($t)->doesntExist());
        }
    }

    public static function schemaHash(): string
    {
        $files = [...glob(dirname(__DIR__).'/database/migrations/*.php'), ...glob(dirname(__DIR__).'/database/seeders/*.php'), __DIR__.'/Support/TestSeeder.php'];

        return hash('sha256', implode('', array_map('hash_file', array_fill(0, count($files), 'sha256'), $files)));
    }
}
