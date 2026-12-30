<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\GeographicZone;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AlertEpisodeNatureIndexRollbackTest extends TestCase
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

    public function test_rollback_succeeds_when_no_active_episode_collision_exists(): void
    {
        $zone = $this->zone('ZONE-ROLLBACK-OK');
        $this->activeEpisode($zone, simulated: false);

        $this->migration()->down();

        $indexes = $this->alertIndexes();
        $this->assertContains('alerts_one_active_episode_per_zone_rule', $indexes);
        $this->assertNotContains('alerts_one_active_episode_per_zone_rule_nature', $indexes);
        $this->assertSame(1, Alert::query()->where('episode_state', 'active')->count());
        $this->assertSame('active', Alert::query()->value('episode_state'));

        $this->migration()->up();
    }

    public function test_rollback_is_refused_when_real_and_simulated_episodes_are_both_active(): void
    {
        $zone = $this->zone('ZONE-ROLLBACK-CONFLIT');
        $real = $this->activeEpisode($zone, simulated: false);
        $simulated = $this->activeEpisode($zone, simulated: true);

        try {
            $this->migration()->down();
            $this->fail('Le rollback aurait dû être refusé.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Rollback refusé', $exception->getMessage());
            $this->assertStringContainsString($zone->id, $exception->getMessage());
            $this->assertStringContainsString('acces_collectif', $exception->getMessage());
            $this->assertStringNotContainsString('@', $exception->getMessage());
        }

        $indexes = $this->alertIndexes();
        $this->assertContains('alerts_one_active_episode_per_zone_rule_nature', $indexes);
        $this->assertNotContains('alerts_one_active_episode_per_zone_rule', $indexes);

        $real->refresh();
        $simulated->refresh();
        $this->assertSame('active', $real->episode_state);
        $this->assertSame('active', $simulated->episode_state);
        $this->assertNull($real->ended_at);
        $this->assertNull($simulated->ended_at);
        $this->assertFalse($real->is_simulated);
        $this->assertTrue($simulated->is_simulated);
        $this->assertSame(2, Alert::query()->where('episode_state', 'active')->count());
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');
        parent::tearDown();
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_30_260000_phase_a_active_episode_unique_per_nature.php');
    }

    /**
     * @return list<string>
     */
    private function alertIndexes(): array
    {
        return collect(DB::select("SELECT indexname FROM pg_indexes WHERE tablename = 'alerts'"))
            ->pluck('indexname')
            ->all();
    }

    private function zone(string $code): GeographicZone
    {
        return GeographicZone::query()->create([
            'code' => $code,
            'name' => $code,
            'is_simulated' => true,
        ]);
    }

    private function activeEpisode(GeographicZone $zone, bool $simulated): Alert
    {
        return Alert::query()->create([
            'geographic_zone_id' => $zone->id,
            'alert_type' => 'degradation_collective',
            'rule_code' => 'acces_collectif',
            'status' => 'a_qualifier',
            'episode_state' => 'active',
            'observation_state' => 'nouvelle',
            'is_simulated' => $simulated,
            'simulation_label' => $simulated ? Alert::SIMULATION_NOTICE : null,
        ]);
    }
}
