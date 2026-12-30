<?php

namespace App\Modules\Correlation;

class CorrelationSettingsValidator
{
    /**
     * @return array<string, array{type: string, min?: float|int, max?: float|int}>
     */
    public static function bounds(): array
    {
        return [
            'min_distinct_subscribers' => ['type' => 'int', 'min' => 2, 'max' => 10000],
            'min_abnormal_ratio' => ['type' => 'decimal', 'min' => 0.10, 'max' => 1.00],
            'observation_window_minutes' => ['type' => 'int', 'min' => 5, 'max' => 1440],
            'evaluation_interval_minutes' => ['type' => 'int', 'min' => 1, 'max' => 60],
            'persistence_min_observations' => ['type' => 'int', 'min' => 1, 'max' => 48],
            'disappearance_missed_evaluations' => ['type' => 'int', 'min' => 1, 'max' => 48],
            'rule_collective_measurements_enabled' => ['type' => 'bool'],
            'rule_collective_reports_enabled' => ['type' => 'bool'],
            'config_version' => ['type' => 'version'],
        ];
    }

    /**
     * @param  array<string, mixed>  $incoming
     * @param  array<string, string>  $current
     * @return array{ok: bool, values?: array<string, string>, errors?: array<string, list<string>>}
     */
    public function validate(array $incoming, array $current): array
    {
        $errors = [];
        $merged = $current;
        $bounds = self::bounds();

        foreach ($incoming as $key => $value) {
            if (! isset($bounds[$key])) {
                $errors[$key][] = 'Paramètre de corrélation inconnu.';

                continue;
            }

            $normalized = $this->normalize($key, $value, $bounds[$key]);
            if ($normalized === null) {
                $errors[$key][] = 'Valeur invalide ou hors bornes.';

                continue;
            }

            $merged[$key] = $normalized;
        }

        if ((int) $merged['evaluation_interval_minutes'] > (int) $merged['observation_window_minutes']) {
            $errors['evaluation_interval_minutes'][] = 'La fréquence d\'évaluation ne peut pas dépasser la fenêtre d\'observation.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        return ['ok' => true, 'values' => $merged];
    }

    /**
     * @param  array{type: string, min?: float|int, max?: float|int}  $bound
     */
    private function normalize(string $key, mixed $value, array $bound): ?string
    {
        if ($bound['type'] === 'bool') {
            if (is_bool($value)) {
                return $value ? '1' : '0';
            }
            if ($value === 1 || $value === 0 || $value === '1' || $value === '0') {
                return (string) $value;
            }

            return null;
        }

        if ($bound['type'] === 'version') {
            return is_string($value) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}-c[0-9]+$/', $value) === 1
                ? $value
                : null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        $number = $bound['type'] === 'int' ? (int) $value : (float) $value;
        if ($bound['type'] === 'int' && (string) (int) $value !== (string) $value && ! is_int($value)) {
            if ((float) $value != (int) $value) {
                return null;
            }
        }

        if ($number < $bound['min'] || $number > $bound['max']) {
            return null;
        }

        return $bound['type'] === 'int' ? (string) (int) $number : number_format((float) $number, 2, '.', '');
    }
}
