<?php

namespace App\Modules\Correlation;

use App\Models\TestSession;
use App\Models\UserReport;
use App\Modules\Reports\ReportCatalog;

class SignalQualifier
{
    /** @var list<string> */
    public const ACCESS_DIAGNOSIS_CODES = [
        'degradation_probable_connexion',
        'latence_anormale',
    ];

    /** @var list<string> */
    public const ACCESS_REPORT_CATEGORIES = [
        'debit_faible',
        'latence',
        'coupures_ressenties',
    ];

    public function __construct(private readonly ZoneTrust $zones) {}

    /**
     * @return array{admissible: bool, abnormal: bool, simulated: bool, reason: ?string}
     */
    public function qualifySession(TestSession $session, string $zoneId, bool $measurementsEnabled): array
    {
        if (! $measurementsEnabled) {
            return $this->rejected('regle_mesures_desactivee');
        }

        if ($session->status !== 'completed' || $session->finished_at === null) {
            return $this->rejected('session_incomplete');
        }

        if (! $this->zones->sessionIsReliable($session, $zoneId)) {
            return $this->rejected('session_zone_non_fiable');
        }

        $measurement = $session->networkMeasurement;
        if ($measurement === null) {
            return $this->rejected('mesure_absente');
        }

        if ($measurement->download_mbps === null || $measurement->upload_mbps === null || $measurement->rtt_ms === null) {
            return $this->rejected('mesure_invalide');
        }

        $serverStatus = $measurement->measurement_server_status ?? 'unknown';
        $serverSource = $measurement->measurement_server_status_source;
        if ($serverSource !== 'go_measurement_server' || ! in_array($serverStatus, ['ok', 'degraded', 'unavailable', 'unknown'], true)) {
            return $this->rejected('serveur_unknown');
        }

        if ($serverStatus === 'unknown') {
            return $this->rejected('serveur_unknown');
        }
        if ($serverStatus === 'unavailable') {
            return $this->rejected('serveur_unavailable');
        }
        if ($serverStatus === 'degraded') {
            return $this->rejected('serveur_degraded');
        }

        $diagnosis = $session->diagnosisRun;
        if ($diagnosis === null) {
            return $this->rejected('diagnostic_absent');
        }

        if ($diagnosis->diagnostic_status !== 'conclusive') {
            return $this->rejected('diagnostic_inconclusif');
        }

        if (in_array($diagnosis->conclusion_code, ['test_invalide_ou_serveur_indisponible', 'anomalie_probable_serveur_mesure', 'resultat_insuffisant'], true)) {
            return $this->rejected('diagnostic_inexploitable');
        }

        $abnormal = in_array($diagnosis->conclusion_code, self::ACCESS_DIAGNOSIS_CODES, true);
        $simulated = (bool) $session->is_simulated || (bool) $measurement->is_simulated;

        return [
            'admissible' => true,
            'abnormal' => $abnormal,
            'simulated' => $simulated,
            'reason' => $diagnosis->conclusion_code === 'degradation_probable_wifi' ? 'anomalie_wifi_seulement' : null,
        ];
    }

    /**
     * @return array{admissible: bool, abnormal: bool, simulated: bool, reason: ?string}
     */
    public function qualifyReport(UserReport $report, string $zoneId, bool $reportsEnabled): array
    {
        if (! $reportsEnabled) {
            return $this->rejected('regle_signalements_desactivee');
        }

        if ($report->trashed()) {
            return $this->rejected('signalement_supprime');
        }

        if ($report->status === 'rejete') {
            return $this->rejected('signalement_rejete');
        }

        if (! $this->zones->reportIsReliable($report, $zoneId)) {
            return $this->rejected('signalement_zone_non_fiable');
        }

        $category = $report->qualified_category ?: $report->category;
        if (! in_array($category, ReportCatalog::CATEGORIES, true)) {
            return $this->rejected('categorie_inconnue');
        }

        if ($category === 'wifi') {
            return $this->rejected('signalement_wifi_exclu');
        }

        if ($category === 'autre') {
            return $this->rejected('signalement_autre_exclu');
        }

        if (! in_array($category, self::ACCESS_REPORT_CATEGORIES, true)) {
            return $this->rejected('categorie_inconnue');
        }

        return [
            'admissible' => true,
            'abnormal' => true,
            'simulated' => (bool) $report->is_simulated,
            'reason' => null,
        ];
    }

    /**
     * @return array{admissible: bool, abnormal: bool, simulated: bool, reason: ?string}
     */
    private function rejected(string $reason): array
    {
        return [
            'admissible' => false,
            'abnormal' => false,
            'simulated' => false,
            'reason' => $reason,
        ];
    }
}
