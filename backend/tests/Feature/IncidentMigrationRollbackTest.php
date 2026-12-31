<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IncidentMigrationRollbackTest extends TestCase
{
    /**
     * @var list<string>
     */
    protected array $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh');
    }

    public function test_phase_b_migration_rolls_back_and_reapplies(): void
    {
        $this->assertTrue(Schema::hasTable('incident_comments'));
        $this->assertTrue($this->indexExists('incident_reports_one_incident_per_report'));

        $migration = require database_path('migrations/2026_12_31_100000_phase_b_incident_lifecycle.php');
        $migration->down();

        $this->assertFalse(Schema::hasTable('incident_comments'));
        $this->assertFalse($this->indexExists('incident_reports_one_incident_per_report'));
        $this->assertTrue(Schema::hasTable('incidents'));

        $migration->up();

        $this->assertTrue(Schema::hasTable('incident_comments'));
        $this->assertTrue($this->indexExists('incident_reports_one_incident_per_report'));
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');
        parent::tearDown();
    }

    private function indexExists(string $name): bool
    {
        return collect(DB::select('SELECT indexname FROM pg_indexes WHERE indexname = ?', [$name]))->isNotEmpty();
    }
}
