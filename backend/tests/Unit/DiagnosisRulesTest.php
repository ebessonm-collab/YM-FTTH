<?php

namespace Tests\Unit;

use App\Modules\Diagnosis\DiagnosisEngine;
use App\Modules\Diagnosis\DiagnosisInput;
use App\Modules\Diagnosis\DiagnosisSettings;
use App\Modules\Diagnosis\FixedPoint;
use Tests\TestCase;

class DiagnosisRulesTest extends TestCase
{
    private DiagnosisEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new DiagnosisEngine(DiagnosisSettings::defaults());
    }

    public function test_r1_unavailable_never_concludes_on_wifi_or_internet(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'unavailable',
            'invalid_signals' => ['serveur_injoignable'],
            'download_mbps' => 2,
            'upload_mbps' => 2,
            'rtt_ms' => 20,
            'connection_state' => 'connected',
            'rssi_dbm' => -90,
            'rssi_status' => 'available',
        ]));

        $this->assertSame('test_invalide_ou_serveur_indisponible', $result->conclusionCode);
        $this->assertSame([], $result->hypotheses);
        $this->assertSame('0.70', FixedPoint::fromHundredths($result->confidenceHundredths));
    }

    public function test_r2_requires_faible_rssi_and_low_throughput(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -75,
            'rssi_status' => 'available',
            'download_mbps' => 4.99,
            'upload_mbps' => 8,
            'rtt_ms' => 20,
        ]));
        $this->assertSame('degradation_probable_wifi', $result->conclusionCode);
    }

    public function test_r2_is_not_triggered_by_intermediate_rssi(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -74,
            'rssi_status' => 'available',
            'download_mbps' => 3,
            'upload_mbps' => 2,
            'rtt_ms' => 20,
        ]));
        $this->assertSame('resultat_insuffisant', $result->conclusionCode);
        $this->assertNotContains('degradation_probable_wifi', array_column($result->hypotheses, 'code'));
    }

    public function test_r3_absent_wifi_is_not_proof_wifi_is_good(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'rssi_status' => 'unavailable',
            'download_mbps' => 3,
            'upload_mbps' => 2,
            'rtt_ms' => 20,
        ]));
        $this->assertSame('resultat_insuffisant', $result->conclusionCode);
        $this->assertContains('wifi_indisponible', array_column($result->limitations, 'code'));
        $this->assertNotContains('degradation_probable_connexion', array_column($result->hypotheses, 'code'));
    }

    public function test_r4_off_wifi_can_emit_internet_hypothesis(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'not_connected',
            'collection_status' => 'not_connected_to_wifi',
            'download_mbps' => 3,
            'upload_mbps' => 2,
            'rtt_ms' => 20,
        ]));
        $this->assertSame('degradation_probable_connexion', $result->conclusionCode);
        $this->assertSame('0.35', FixedPoint::fromHundredths($result->confidenceHundredths));
    }

    public function test_r5_latency_must_exceed_threshold(): void
    {
        $equal = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -55,
            'rssi_status' => 'available',
            'download_mbps' => 40,
            'upload_mbps' => 10,
            'rtt_ms' => 80,
        ]));
        $this->assertSame('connexion_satisfaisante', $equal->conclusionCode);

        $above = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -55,
            'rssi_status' => 'available',
            'download_mbps' => 40,
            'upload_mbps' => 10,
            'rtt_ms' => 80.01,
        ]));
        $this->assertSame('latence_anormale', $above->conclusionCode);
    }

    public function test_r5_variation_adds_appoint_only_with_latency(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -55,
            'rssi_status' => 'available',
            'download_mbps' => 40,
            'upload_mbps' => 10,
            'rtt_ms' => 120,
            'http_response_time_variation_ms' => 30,
            'http_response_time_variation_available' => true,
        ]));
        $this->assertSame('latence_anormale', $result->conclusionCode);
        $this->assertSame('0.49', FixedPoint::fromHundredths($result->confidenceHundredths));
    }

    public function test_r6_high_variation_alone_creates_no_cause(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -55,
            'rssi_status' => 'available',
            'download_mbps' => 40,
            'upload_mbps' => 10,
            'rtt_ms' => 20,
            'http_response_time_variation_ms' => 40,
            'http_response_time_variation_available' => true,
        ]));
        $this->assertSame('connexion_satisfaisante', $result->conclusionCode);
        $this->assertSame([], $result->hypotheses);
    }

    public function test_r7_history_bonus_and_missing_history_is_not_contradiction(): void
    {
        $withHistory = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -82,
            'rssi_status' => 'available',
            'link_speed_mbps' => 12,
            'link_speed_status' => 'available',
            'download_mbps' => 2.8,
            'upload_mbps' => 1.5,
            'rtt_ms' => 40,
            'recent_families' => ['wifi', 'wifi', 'wifi'],
        ]));
        $this->assertSame('0.65', FixedPoint::fromHundredths($withHistory->confidenceHundredths));

        $without = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -82,
            'rssi_status' => 'available',
            'link_speed_mbps' => 12,
            'link_speed_status' => 'available',
            'download_mbps' => 2.8,
            'upload_mbps' => 1.5,
            'rtt_ms' => 40,
        ]));
        $this->assertSame('0.57', FixedPoint::fromHundredths($without->confidenceHundredths));
    }

    public function test_r8_declared_download_is_never_compared_to_upload(): void
    {
        $download = $this->engine->classifyThroughput(10, 50, 'debit_descendant_faible_mbps');
        $upload = $this->engine->classifyThroughput(8, null, 'debit_montant_faible_mbps');
        $this->assertTrue($download['faible']);
        $this->assertSame('25.00', $download['threshold']);
        $this->assertFalse($upload['faible']);
        $this->assertSame('1.00', $upload['threshold']);
    }

    public function test_r9_floor_equality_is_usable(): void
    {
        $this->assertSame('conclusive', $this->engine->decideFromComputedConfidence(35, false, 'latence_anormale')['diagnostic_status']);
        $this->assertSame('inconclusive', $this->engine->decideFromComputedConfidence(34, false, 'latence_anormale')['diagnostic_status']);
    }

    public function test_unknown_server_status_blocks_healthy_conclusion(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'unknown',
            'download_mbps' => 40,
            'upload_mbps' => 10,
            'rtt_ms' => 20,
            'connection_state' => 'connected',
            'rssi_dbm' => -55,
            'rssi_status' => 'available',
        ]));
        $this->assertSame('resultat_insuffisant', $result->conclusionCode);
        $this->assertSame('unknown', $result->measurementServerStatus);
        $this->assertContains('etat_serveur_inconnu', array_column($result->limitations, 'code'));
    }

    public function test_zero_transfer_with_explicit_ok_is_not_r1(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'download_mbps' => 0,
            'upload_mbps' => 0,
            'rtt_ms' => 20,
            'connection_state' => 'not_connected',
            'collection_status' => 'not_connected_to_wifi',
        ]));
        $this->assertNotSame('test_invalide_ou_serveur_indisponible', $result->conclusionCode);
    }

    public function test_r7_malus_requires_eligible_history(): void
    {
        $base = [
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -82,
            'rssi_status' => 'available',
            'link_speed_mbps' => 12,
            'link_speed_status' => 'available',
            'download_mbps' => 2.8,
            'upload_mbps' => 1.5,
            'rtt_ms' => 40,
            'recent_families' => ['connexion', 'connexion', 'connexion'],
        ];

        $eligible = $this->engine->diagnose(DiagnosisInput::fromArray($base + ['history_eligible' => true]));
        $this->assertSame('0.49', FixedPoint::fromHundredths($eligible->confidenceHundredths));

        $ineligible = $this->engine->diagnose(DiagnosisInput::fromArray($base + ['history_eligible' => false]));
        $this->assertSame('0.57', FixedPoint::fromHundredths($ineligible->confidenceHundredths));
    }

    public function test_r10_degraded_does_not_enter_r1(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'degraded',
            'download_mbps' => 40,
            'upload_mbps' => 10,
            'rtt_ms' => 20,
            'connection_state' => 'connected',
            'rssi_dbm' => -55,
            'rssi_status' => 'available',
        ]));
        $this->assertSame('anomalie_probable_serveur_mesure', $result->conclusionCode);
        $this->assertNotSame('test_invalide_ou_serveur_indisponible', $result->conclusionCode);
    }

    public function test_packet_loss_is_never_used_as_evidence(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -55,
            'rssi_status' => 'available',
            'download_mbps' => 40,
            'upload_mbps' => 10,
            'rtt_ms' => 25,
        ]));
        $encoded = json_encode($result->toArray());
        $this->assertStringNotContainsString('perte_de_paquets"', $encoded);
        $this->assertContains('perte_de_paquets_non_disponible', array_column($result->limitations, 'code'));
    }

    public function test_confidence_is_bounded(): void
    {
        $this->assertSame(10, FixedPoint::clamp(3, 10, 82));
        $this->assertSame(82, FixedPoint::clamp(90, 10, 82));
        $this->assertSame(57, FixedPoint::hundredths('0.57'));
        $this->assertTrue(FixedPoint::lessThan('4.99', '5.00'));
        $this->assertFalse(FixedPoint::lessThan('5.00', '5.00'));
        $this->assertSame(2500, FixedPoint::multiplyHundredths('50', '0.50'));
    }
}
