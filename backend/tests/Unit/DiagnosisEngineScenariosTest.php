<?php

namespace Tests\Unit;

use App\Modules\Diagnosis\DiagnosisEngine;
use App\Modules\Diagnosis\DiagnosisInput;
use App\Modules\Diagnosis\DiagnosisSettings;
use App\Modules\Diagnosis\FixedPoint;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DiagnosisEngineScenariosTest extends TestCase
{
    private DiagnosisEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new DiagnosisEngine(DiagnosisSettings::defaults());
    }

    #[DataProvider('scenarios')]
    public function test_scenarios_s1_to_s15(string $id, array $input, string $status, string $code, string $confidence): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray($input));

        $this->assertSame($status, $result->diagnosticStatus, $id.' status');
        $this->assertSame($code, $result->conclusionCode, $id.' conclusion');
        $this->assertSame($confidence, FixedPoint::fromHundredths($result->confidenceHundredths), $id.' confidence');
        $this->assertFalse($result->toArray()['packet_loss_available']);
        $this->assertSame('non disponible', $result->toArray()['packet_loss_label']);
        $this->assertStringNotContainsString('fibre', strtolower($result->conclusionLabel));
        $this->assertNotContains('resultat_insuffisant', array_column($result->hypotheses, 'code'));
        $this->assertNotContains('perte_de_paquets', array_column($result->hypotheses, 'code'));
        $this->assertNotContains('connexion_satisfaisante', array_column($result->hypotheses, 'code'));
    }

    public function test_s9_keeps_both_hypotheses_when_inseparable(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray(self::baseS9()));
        $codes = array_column($result->hypotheses, 'code');
        $this->assertContains('degradation_probable_wifi', $codes);
        $this->assertContains('latence_anormale', $codes);
        $this->assertSame('0.45', FixedPoint::fromHundredths(FixedPoint::hundredths($result->hypotheses[0]['confidence'])));
    }

    public function test_s15_keeps_latency_hypothesis(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray(self::baseS15()));
        $this->assertSame('resultat_insuffisant', $result->conclusionCode);
        $this->assertSame('latence_anormale', $result->hypotheses[0]['code']);
        $this->assertSame('0.45', FixedPoint::fromHundredths(FixedPoint::hundredths($result->hypotheses[0]['confidence'])));
    }

    public function test_s4_and_s12_have_no_rssi_bonus(): void
    {
        $s4 = $this->engine->diagnose(DiagnosisInput::fromArray(self::scenarioInputs()['S4']));
        $s12 = $this->engine->diagnose(DiagnosisInput::fromArray(self::scenarioInputs()['S12']));
        $this->assertSame('0.35', FixedPoint::fromHundredths($s4->confidenceHundredths));
        $this->assertSame('0.35', FixedPoint::fromHundredths($s12->confidenceHundredths));
        $this->assertStringContainsString('aucun bonus', json_encode($s4->hypotheses, JSON_UNESCAPED_UNICODE));
    }

    public function test_s12_compares_only_declared_download(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray(self::scenarioInputs()['S12']));
        $evidence = $result->hypotheses[0]['evidence'];
        $download = collect($evidence)->firstWhere('indicator', 'download_mbps');
        $this->assertNotNull($download);
        $this->assertSame('25.00', $download['threshold']);
        $this->assertNull(collect($evidence)->firstWhere('indicator', 'upload_mbps'));
        $this->assertContains('offre_declaree_incomplete', array_column($result->limitations, 'code'));
    }

    public function test_s8_variation_is_limitation_not_cause(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray(self::scenarioInputs()['S8']));
        $this->assertSame('connexion_satisfaisante', $result->conclusionCode);
        $this->assertContains('variation_http_elevee_appoint', array_column($result->limitations, 'code'));
        $this->assertSame([], $result->hypotheses);
    }

    public function test_s14_limits_network_hypothesis_without_making_it_conclusion(): void
    {
        $result = $this->engine->diagnose(DiagnosisInput::fromArray(self::scenarioInputs()['S14']));
        $this->assertSame('anomalie_probable_serveur_mesure', $result->conclusionCode);
        $this->assertSame('inconclusive', $result->diagnosticStatus);
        $network = collect($result->hypotheses)->firstWhere('code', 'degradation_probable_connexion');
        $this->assertNotNull($network);
        $this->assertSame('0.10', FixedPoint::fromHundredths(FixedPoint::hundredths($network['confidence'])));
    }

    #[DataProvider('frontiers')]
    public function test_frontiers_f34_f35_f36(int $hundredths, string $status, string $code): void
    {
        $decision = $this->engine->decideFromComputedConfidence($hundredths, false, 'degradation_probable_connexion');
        $this->assertSame($status, $decision['diagnostic_status']);
        $this->assertSame($code, $decision['conclusion_code']);
    }

    public function test_intermediate_rssi_is_neither_faible_nor_correct(): void
    {
        $wifi = $this->engine->classifyWifi(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -70,
            'rssi_status' => 'available',
        ]));
        $this->assertSame('intermediaire', $wifi['class']);

        $result = $this->engine->diagnose(DiagnosisInput::fromArray([
            'server_status' => 'ok',
            'download_mbps' => 3,
            'upload_mbps' => 2,
            'rtt_ms' => 30,
            'connection_state' => 'connected',
            'rssi_dbm' => -70,
            'rssi_status' => 'available',
        ]));
        $this->assertSame('resultat_insuffisant', $result->conclusionCode);
        $this->assertSame('intermediaire', $result->observedValues['wifi']['rssi_class']);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: string, 3: string, 4: string}>
     */
    public static function scenarios(): array
    {
        $cases = [];
        foreach (self::scenarioInputs() as $id => $input) {
            $expected = self::expected()[$id];
            $cases[$id] = [$id, $input, $expected[0], $expected[1], $expected[2]];
        }

        return $cases;
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: string}>
     */
    public static function frontiers(): array
    {
        return [
            'F34' => [34, 'inconclusive', 'resultat_insuffisant'],
            'F35' => [35, 'conclusive', 'degradation_probable_connexion'],
            'F36' => [36, 'conclusive', 'degradation_probable_connexion'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    private static function expected(): array
    {
        return [
            'S1' => ['inconclusive', 'test_invalide_ou_serveur_indisponible', '0.80'],
            'S2' => ['inconclusive', 'resultat_insuffisant', '0.20'],
            'S3' => ['conclusive', 'degradation_probable_wifi', '0.57'],
            'S4' => ['conclusive', 'degradation_probable_connexion', '0.35'],
            'S5' => ['inconclusive', 'resultat_insuffisant', '0.20'],
            'S6' => ['conclusive', 'connexion_satisfaisante', '0.45'],
            'S7' => ['conclusive', 'latence_anormale', '0.45'],
            'S8' => ['conclusive', 'connexion_satisfaisante', '0.57'],
            'S9' => ['inconclusive', 'resultat_insuffisant', '0.45'],
            'S10' => ['conclusive', 'connexion_satisfaisante', '0.57'],
            'S11' => ['conclusive', 'connexion_satisfaisante', '0.57'],
            'S12' => ['conclusive', 'degradation_probable_connexion', '0.35'],
            'S13' => ['conclusive', 'degradation_probable_wifi', '0.65'],
            'S14' => ['inconclusive', 'anomalie_probable_serveur_mesure', '0.40'],
            'S15' => ['inconclusive', 'resultat_insuffisant', '0.45'],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function scenarioInputs(): array
    {
        return [
            'S1' => [
                'server_status' => 'unavailable',
                'invalid_signals' => ['serveur_injoignable', 'transfert_absent'],
                'download_mbps' => 0,
                'upload_mbps' => 0,
            ],
            'S2' => [
                'server_status' => 'ok',
                'upload_mbps' => 2,
            ],
            'S3' => [
                'server_status' => 'ok',
                'connection_state' => 'connected',
                'rssi_dbm' => -82,
                'rssi_status' => 'available',
                'rssi_source' => 'android_wifi_manager',
                'link_speed_mbps' => 12,
                'link_speed_status' => 'available',
                'download_mbps' => 2.8,
                'upload_mbps' => 1.5,
                'rtt_ms' => 40,
            ],
            'S4' => [
                'server_status' => 'ok',
                'connection_state' => 'connected',
                'rssi_dbm' => -55,
                'rssi_status' => 'available',
                'download_mbps' => 3.0,
                'upload_mbps' => 2.0,
                'rtt_ms' => 30,
                'servers_used' => 1,
            ],
            'S5' => [
                'server_status' => 'ok',
                'collection_status' => 'permission_denied',
                'connection_state' => 'unknown',
                'rssi_status' => 'permission_denied',
                'download_mbps' => 3.0,
                'upload_mbps' => 2.0,
                'rtt_ms' => 35,
            ],
            'S6' => [
                'server_status' => 'ok',
                'connection_state' => 'not_connected',
                'collection_status' => 'not_connected_to_wifi',
                'connection_state_status' => 'not_connected_to_wifi',
                'download_mbps' => 40,
                'upload_mbps' => 10,
                'rtt_ms' => 25,
            ],
            'S7' => [
                'server_status' => 'ok',
                'connection_state' => 'connected',
                'rssi_dbm' => -58,
                'rssi_status' => 'available',
                'download_mbps' => 45,
                'upload_mbps' => 10,
                'rtt_ms' => 120,
                'http_response_time_variation_ms' => 10,
                'http_response_time_variation_available' => true,
            ],
            'S8' => [
                'server_status' => 'ok',
                'connection_state' => 'connected',
                'rssi_dbm' => -58,
                'rssi_status' => 'available',
                'download_mbps' => 45,
                'upload_mbps' => 10,
                'rtt_ms' => 30,
                'http_response_time_variation_ms' => 40,
                'http_response_time_variation_available' => true,
            ],
            'S9' => self::baseS9(),
            'S10' => [
                'server_status' => 'ok',
                'connection_state' => 'connected',
                'rssi_dbm' => -55,
                'rssi_status' => 'available',
                'download_mbps' => 40,
                'upload_mbps' => 10,
                'rtt_ms' => 25,
            ],
            'S11' => [
                'server_status' => 'ok',
                'connection_state' => 'connected',
                'rssi_dbm' => -55,
                'rssi_status' => 'available',
                'download_mbps' => 8,
                'upload_mbps' => 3,
                'rtt_ms' => 30,
            ],
            'S12' => [
                'server_status' => 'ok',
                'connection_state' => 'connected',
                'rssi_dbm' => -50,
                'rssi_status' => 'available',
                'declared_download_mbps' => 50,
                'download_mbps' => 10,
                'upload_mbps' => 8,
                'rtt_ms' => 30,
                'servers_used' => 1,
            ],
            'S13' => [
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
            ],
            'S14' => [
                'server_status' => 'degraded',
                'connection_state' => 'connected',
                'rssi_dbm' => -55,
                'rssi_status' => 'available',
                'download_mbps' => 3,
                'upload_mbps' => 2,
                'rtt_ms' => 40,
                'servers_used' => 1,
            ],
            'S15' => self::baseS15(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function baseS9(): array
    {
        return [
            'server_status' => 'ok',
            'connection_state' => 'connected',
            'rssi_dbm' => -80,
            'rssi_status' => 'available',
            'link_speed_mbps' => 30,
            'link_speed_status' => 'available',
            'download_mbps' => 4,
            'upload_mbps' => 2,
            'rtt_ms' => 110,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function baseS15(): array
    {
        return [
            'server_status' => 'ok',
            'collection_status' => 'unavailable',
            'connection_state' => 'unknown',
            'rssi_status' => 'unavailable',
            'download_mbps' => 3,
            'upload_mbps' => 2,
            'rtt_ms' => 120,
        ];
    }
}
