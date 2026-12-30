<?php

namespace App\Modules\Diagnosis;

use App\Models\DiagnosisRun;
use App\Models\TestSession;

final class DiagnosisInputFactory
{
    public function fromSession(TestSession $session): DiagnosisInput
    {
        $session->loadMissing(['networkMeasurement', 'wifiMeasurement', 'user.profile']);
        $measurement = $session->networkMeasurement;
        $wifi = $session->wifiMeasurement;
        $profile = $session->user?->profile;

        $status = $this->recordedServerStatus($measurement?->measurement_server_status, $measurement?->measurement_server_status_source);
        $signals = [];
        if ($status === 'unavailable') {
            $signals[] = 'serveur_injoignable';
        }

        $history = $this->eligibleHistory($session);

        return new DiagnosisInput(
            serverStatus: $status,
            invalidSignals: $signals,
            downloadMbps: $measurement?->download_mbps,
            uploadMbps: $measurement?->upload_mbps,
            rttMs: $measurement?->rtt_ms,
            httpVariationMs: $measurement?->http_response_time_variation_available ? $measurement->http_response_time_variation_ms : null,
            httpVariationAvailable: (bool) ($measurement?->http_response_time_variation_available),
            connectionState: $wifi?->connection_state,
            connectionStateStatus: $wifi?->connection_state_status,
            collectionStatus: $wifi?->collection_status,
            rssiDbm: $wifi?->rssi_status === 'available' ? $wifi->rssi_dbm : null,
            rssiStatus: $wifi?->rssi_status,
            rssiSource: $wifi?->rssi_source,
            linkSpeedMbps: $wifi?->link_speed_status === 'available' ? $wifi->link_speed_mbps : null,
            linkSpeedStatus: $wifi?->link_speed_status,
            bandGhz: $wifi?->band_status === 'available' ? $wifi->band_ghz : null,
            declaredDownloadMbps: $profile?->declared_download_mbps,
            declaredUploadMbps: $profile?->declared_upload_mbps,
            recentFamilies: $history['families'],
            historyEligible: $history['eligible'],
            serversUsed: 1,
            downloadSource: $measurement?->source,
            uploadSource: $measurement?->source,
            rttSource: $measurement?->source,
            variationSource: $measurement?->source,
        );
    }

    public function recordedServerStatus(?string $status, ?string $source): string
    {
        $allowed = ['ok', 'degraded', 'unavailable', 'unknown'];
        if ($source !== 'go_measurement_server' || ! is_string($status) || ! in_array($status, $allowed, true)) {
            return 'unknown';
        }

        return $status;
    }

    /**
     * @return array{eligible: bool, families: list<string>}
     */
    private function eligibleHistory(TestSession $session): array
    {
        if ($session->device_id === null || $session->test_server_id === null) {
            return ['eligible' => false, 'families' => []];
        }

        $runs = DiagnosisRun::query()
            ->with('session')
            ->whereHas('session', function ($query) use ($session): void {
                $query->where('user_id', $session->user_id)
                    ->where('device_id', $session->device_id)
                    ->where('test_server_id', $session->test_server_id)
                    ->where('status', 'completed');
            })
            ->where('test_session_id', '!=', $session->id)
            ->where('created_at', '>=', now()->subDay())
            ->orderByDesc('created_at')
            ->limit(3)
            ->get();

        if ($runs->count() < 3) {
            return ['eligible' => false, 'families' => []];
        }

        $families = [];
        foreach ($runs as $run) {
            if ($run->diagnostic_status !== 'conclusive') {
                return ['eligible' => false, 'families' => []];
            }
            if (in_array($run->measurement_server_status, ['unavailable', 'unknown'], true)) {
                return ['eligible' => false, 'families' => []];
            }
            $family = $this->familyFromRun($run);
            if ($family === null) {
                return ['eligible' => false, 'families' => []];
            }
            $families[] = $family;
        }

        return ['eligible' => true, 'families' => $families];
    }

    private function familyFromRun(DiagnosisRun $run): ?string
    {
        return match ($run->conclusion_code) {
            'degradation_probable_wifi' => 'wifi',
            'degradation_probable_connexion' => 'connexion',
            'latence_anormale' => 'latence',
            default => null,
        };
    }
}
