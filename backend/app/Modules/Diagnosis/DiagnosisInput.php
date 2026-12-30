<?php

namespace App\Modules\Diagnosis;

final class DiagnosisInput
{
    /**
     * @param  list<string>  $invalidSignals
     * @param  list<string>  $recentFamilies
     */
    public function __construct(
        public readonly string $serverStatus,
        public readonly array $invalidSignals = [],
        public readonly mixed $downloadMbps = null,
        public readonly mixed $uploadMbps = null,
        public readonly mixed $rttMs = null,
        public readonly mixed $httpVariationMs = null,
        public readonly bool $httpVariationAvailable = false,
        public readonly ?string $connectionState = null,
        public readonly ?string $connectionStateStatus = null,
        public readonly ?string $collectionStatus = null,
        public readonly mixed $rssiDbm = null,
        public readonly ?string $rssiStatus = null,
        public readonly ?string $rssiSource = null,
        public readonly mixed $linkSpeedMbps = null,
        public readonly ?string $linkSpeedStatus = null,
        public readonly mixed $bandGhz = null,
        public readonly mixed $declaredDownloadMbps = null,
        public readonly mixed $declaredUploadMbps = null,
        public readonly array $recentFamilies = [],
        public readonly bool $historyEligible = true,
        public readonly int $serversUsed = 1,
        public readonly ?string $downloadSource = 'prototype_measurement',
        public readonly ?string $uploadSource = 'prototype_measurement',
        public readonly ?string $rttSource = 'prototype_measurement',
        public readonly ?string $variationSource = 'prototype_measurement',
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            serverStatus: (string) ($data['server_status'] ?? 'ok'),
            invalidSignals: array_values($data['invalid_signals'] ?? []),
            downloadMbps: $data['download_mbps'] ?? null,
            uploadMbps: $data['upload_mbps'] ?? null,
            rttMs: $data['rtt_ms'] ?? null,
            httpVariationMs: $data['http_response_time_variation_ms'] ?? null,
            httpVariationAvailable: (bool) ($data['http_response_time_variation_available'] ?? false),
            connectionState: $data['connection_state'] ?? null,
            connectionStateStatus: $data['connection_state_status'] ?? null,
            collectionStatus: $data['collection_status'] ?? null,
            rssiDbm: $data['rssi_dbm'] ?? null,
            rssiStatus: $data['rssi_status'] ?? null,
            rssiSource: $data['rssi_source'] ?? null,
            linkSpeedMbps: $data['link_speed_mbps'] ?? null,
            linkSpeedStatus: $data['link_speed_status'] ?? null,
            bandGhz: $data['band_ghz'] ?? null,
            declaredDownloadMbps: $data['declared_download_mbps'] ?? null,
            declaredUploadMbps: $data['declared_upload_mbps'] ?? null,
            recentFamilies: array_values($data['recent_families'] ?? []),
            historyEligible: (bool) ($data['history_eligible'] ?? true),
            serversUsed: (int) ($data['servers_used'] ?? 1),
        );
    }
}
