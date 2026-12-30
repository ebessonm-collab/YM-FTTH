<?php

namespace App\Modules\Diagnosis;

use App\Models\DiagnosisSetting;
use Illuminate\Support\Facades\Schema;

final class DiagnosisSettings
{
    /**
     * @param  array<string, int|string>  $values
     */
    public function __construct(
        public readonly array $values,
        public readonly string $engineVersion,
        public readonly string $rulesetVersion,
        public readonly string $disclaimer,
    ) {}

    public static function defaults(): self
    {
        return new self(
            values: [
                'seuil_rssi_faible_dbm' => -75,
                'seuil_rssi_confort_dbm' => -67,
                'seuil_liaison_faible_mbps' => 20,
                'debit_descendant_faible_mbps' => '5.00',
                'debit_montant_faible_mbps' => '1.00',
                'ratio_debit_faible' => '0.50',
                'seuil_latence_elevee_ms' => '80.00',
                'seuil_variation_http_elevee_ms' => '25.00',
                'historique_min_tests' => 3,
                'plafond_confiance' => '0.82',
                'plancher_confiance' => '0.10',
                'plancher_confiance_utile' => '0.35',
                'ecart_hypotheses_inseparables' => '0.08',
            ],
            engineVersion: '4.0.0',
            rulesetVersion: '2026-12-30-r3',
            disclaimer: 'Mesure de bout en bout depuis le téléphone vers le serveur du prototype. Hypothèses, pas une confirmation de panne. Ce n\'est pas une mesure officielle de Moov Africa. Une coupure physique de fibre ne peut pas être affirmée sans donnée opérateur.',
        );
    }

    public static function fromConfig(): self
    {
        $defaults = self::defaults();
        $thresholds = array_merge($defaults->values, (array) config('diagnosis.thresholds', []));

        if (Schema::hasTable('diagnosis_settings')) {
            foreach (DiagnosisSetting::query()->get() as $row) {
                if (array_key_exists($row->key, $thresholds)) {
                    $thresholds[$row->key] = $row->value;
                }
            }
        }

        $thresholds['seuil_rssi_faible_dbm'] = (int) $thresholds['seuil_rssi_faible_dbm'];
        $thresholds['seuil_rssi_confort_dbm'] = (int) $thresholds['seuil_rssi_confort_dbm'];
        $thresholds['seuil_liaison_faible_mbps'] = (int) $thresholds['seuil_liaison_faible_mbps'];
        $thresholds['historique_min_tests'] = (int) $thresholds['historique_min_tests'];

        return new self(
            values: $thresholds,
            engineVersion: (string) config('diagnosis.engine_version', $defaults->engineVersion),
            rulesetVersion: (string) config('diagnosis.ruleset_version', $defaults->rulesetVersion),
            disclaimer: (string) config('diagnosis.disclaimer', $defaults->disclaimer),
        );
    }

    public function int(string $key): int
    {
        return (int) $this->values[$key];
    }

    public function decimal(string $key): string
    {
        return (string) $this->values[$key];
    }

    public function hundredths(string $key): int
    {
        return FixedPoint::hundredths($this->values[$key]) ?? 0;
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return $this->values;
    }
}
