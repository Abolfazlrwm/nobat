<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Schema;

/**
 * Every migration must roll back cleanly on the database it runs on — a
 * down() that only works on SQLite is discovered during an incident, not a
 * deploy. Runs against whatever DB_CONNECTION the suite uses (SQLite locally,
 * MySQL 8.4 in the CI matrix).
 */
class MigrationReversibilityTest extends TestCase
{
    public function test_the_whole_schema_rolls_back_and_migrates_again(): void
    {
        try {
            $this->artisan('migrate:fresh')->assertSuccessful();
            $this->artisan('migrate:reset')->assertSuccessful();

            foreach (['appointments', 'businesses', 'payments', 'webhook_endpoints'] as $table) {
                $this->assertFalse(Schema::hasTable($table), "{$table} survived migrate:reset");
            }

            $this->artisan('migrate')->assertSuccessful();

            $this->assertTrue(Schema::hasColumns('appointments', ['discount_code_id', 'discount_amount', 'series_token']));
        } finally {
            // Shared-schema runs (MySQL) must re-migrate for the next test class.
            RefreshDatabaseState::$migrated = false;
        }
    }
}
