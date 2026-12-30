<?php

namespace App\Modules\Diagnosis;

final class DiagnosisSettingsValidator
{
    /**
     * @return array<string, array{type: string, min: float|int, max: float|int}>
     */
    public static function bounds(): array
    {
        return [
            'seuil_rssi_faible_dbm' => ['type' => 'int', 'min' => -120, 'max' => -1],
            'seuil_rssi_confort_dbm' => ['type' => 'int', 'min' => -119, 'max' => 0],
            'seuil_liaison_faible_mbps' => ['type' => 'int', 'min' => 1, 'max' => 1000],
            'debit_descendant_faible_mbps' => ['type' => 'decimal', 'min' => 0.10, 'max' => 1000],
            'debit_montant_faible_mbps' => ['type' => 'decimal', 'min' => 0.10, 'max' => 1000],
            'ratio_debit_faible' => ['type' => 'decimal', 'min' => 0.10, 'max' => 1.00],
            'seuil_latence_elevee_ms' => ['type' => 'decimal', 'min' => 1, 'max' => 5000],
            'seuil_variation_http_elevee_ms' => ['type' => 'decimal', 'min' => 1, 'max' => 5000],
            'historique_min_tests' => ['type' => 'int', 'min' => 1, 'max' => 20],
            'plafond_confiance' => ['type' => 'decimal', 'min' => 0.50, 'max' => 0.95],
            'plancher_confiance' => ['type' => 'decimal', 'min' => 0.01, 'max' => 0.40],
            'plancher_confiance_utile' => ['type' => 'decimal', 'min' => 0.10, 'max' => 0.80],
            'ecart_hypotheses_inseparables' => ['type' => 'decimal', 'min' => 0.01, 'max' => 0.30],
        ];
    }

    /**
     * @param  array<string, mixed>  $incoming
     * @param  array<string, int|string>  $current
     * @return array{ok: bool, values?: array<string, int|string>, errors?: array<string, list<string>>}
     */
    public function validate(array $incoming, array $current): array
    {
        $errors = [];
        $merged = $current;
        $bounds = self::bounds();

        foreach ($incoming as $key => $value) {
            if (! isset($bounds[$key])) {
                $errors['thresholds.'.$key][] = 'Paramètre inconnu.';

                continue;
            }

            $parsed = $this->parse($key, $value, $bounds[$key]);
            if ($parsed === null) {
                $errors['thresholds.'.$key][] = 'Valeur numérique attendue, dans les bornes autorisées.';

                continue;
            }

            $merged[$key] = $parsed;
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $coherence = $this->coherenceErrors($merged);
        if ($coherence !== []) {
            return ['ok' => false, 'errors' => $coherence];
        }

        return ['ok' => true, 'values' => $merged];
    }

    /**
     * @param  array{type: string, min: float|int, max: float|int}  $bound
     */
    private function parse(string $key, mixed $value, array $bound): int|string|null
    {
        if (is_bool($value) || is_array($value) || $value === null || $value === '') {
            return null;
        }

        if (is_string($value) && ! is_numeric($value)) {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        if ($bound['type'] === 'int') {
            if (is_string($value) && ! preg_match('/^-?\d+$/', trim($value))) {
                return null;
            }
            $int = (int) $value;
            if ($int < $bound['min'] || $int > $bound['max']) {
                return null;
            }

            return $int;
        }

        $hundredths = FixedPoint::hundredths($value);
        if ($hundredths === null) {
            return null;
        }
        $min = FixedPoint::hundredths($bound['min']);
        $max = FixedPoint::hundredths($bound['max']);
        if ($min === null || $max === null || $hundredths < $min || $hundredths > $max) {
            return null;
        }

        return FixedPoint::fromHundredths($hundredths);
    }

    /**
     * @param  array<string, int|string>  $values
     * @return array<string, list<string>>
     */
    private function coherenceErrors(array $values): array
    {
        $errors = [];
        $faible = (int) $values['seuil_rssi_faible_dbm'];
        $confort = (int) $values['seuil_rssi_confort_dbm'];
        if ($faible >= $confort) {
            $errors['thresholds.seuil_rssi_faible_dbm'][] = 'Le seuil RSSI faible doit être strictement inférieur au seuil RSSI confort.';
        }

        $plancher = FixedPoint::hundredths($values['plancher_confiance']) ?? 0;
        $utile = FixedPoint::hundredths($values['plancher_confiance_utile']) ?? 0;
        $plafond = FixedPoint::hundredths($values['plafond_confiance']) ?? 0;
        if ($plancher >= $utile) {
            $errors['thresholds.plancher_confiance'][] = 'Le plancher de confiance doit être strictement inférieur au plancher utile.';
        }
        if ($utile >= $plafond) {
            $errors['thresholds.plancher_confiance_utile'][] = 'Le plancher utile doit être strictement inférieur au plafond.';
        }
        if ($plancher >= $plafond) {
            $errors['thresholds.plafond_confiance'][] = 'Le plafond doit être strictement supérieur au plancher.';
        }

        $descendant = FixedPoint::hundredths($values['debit_descendant_faible_mbps']) ?? 0;
        $montant = FixedPoint::hundredths($values['debit_montant_faible_mbps']) ?? 0;
        if ($montant > $descendant) {
            $errors['thresholds.debit_montant_faible_mbps'][] = 'Le seuil montant de prototype ne peut pas dépasser le seuil descendant.';
        }

        return $errors;
    }
}
