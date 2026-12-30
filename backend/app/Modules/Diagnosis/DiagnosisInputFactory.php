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

        $quality = $measurement?->server_response_quality ?? 'ok';
        $download = $measurement?->download_mbps;
        $upload = $measurement?->upload_mbps;
        $signals = [];

        $transferAbsent = ($download !== null && (FixedPoint::hundredths($download) ?? 0) <= 0)
            || ($upload !== null && (FixedPoint::hundredths($upload) ?? 0) <= 0);
        if ($transferAbsent) {
            $signals[] = 'transfert_absent';
        }

        $serverStatus = 'ok';
        if (in_array($quality, ['unavailable', 'error', 'failed', 'unreachable'], true) || $transferAbsent) {
            $serverStatus = 'unavailable';
            if (in_array($quality, ['unavailable', 'error', 'failed', 'unreachable'], true)) {
                $signals[] = 'serveur_injoignable';
            }
        } elseif ($quality === 'degraded') {
            $serverStatus = 'degraded';
        }

        return new DiagnosisInput(
            serverStatus: $serverStatus,
            invalidSignals: $signals,
            downloadMbps: $download,
            uploadMbps: $upload,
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
            recentFamilies: $this->recentFamilies($session),
            serversUsed: 1,
            downloadSource: $measurement?->source,
            uploadSource: $measurement?->source,
            rttSource: $measurement?->source,
            variationSource: $measurement?->source,
        );
    }

    /**
     * @return list<string>
     */
    private function recentFamilies(TestSession $session): array
    {
        $runs = DiagnosisRun::query()
            ->whereHas('session', fn ($query) => $query->where('user_id', $session->user_id))
            ->where('test_session_id', '!=', $session->id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $families = [];
        foreach ($runs as $run) {
            $family = $this->familyFromRun($run);
            if ($family !== null) {
                $families[] = $family;
            }
        }

        return $families;
    }

    private function familyFromRun(DiagnosisRun $run): ?string
    {
        $code = $run->conclusion_code;
        if ($code === 'resultat_insuffisant') {
            $payload = $run->payload ?? [];
            $code = $payload['hypotheses'][0]['code'] ?? $code;
        }

        return match ($code) {
            'degradation_probable_wifi' => 'wifi',
            'degradation_probable_connexion' => 'connexion',
            'latence_anormale' => 'latence',
            default => null,
        };
    }
}
