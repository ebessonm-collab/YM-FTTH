<?php

namespace App\Support;

use App\Models\User;
use App\Models\WifiMeasurement;
use Illuminate\Validation\ValidationException;

class WifiMeasurementRecorder
{
    public const STATUSES = [
        'available',
        'permission_denied',
        'unsupported',
        'not_connected_to_wifi',
        'unavailable',
        'consent_not_granted',
        'not_collected',
        'error',
    ];

    public const SOURCES = [
        'android_wifi_manager',
        'android_connectivity_manager',
        'client_reported',
        'not_collected',
        'platform_not_android',
    ];

    public const CONNECTION_STATES = [
        'connected',
        'not_connected',
        'unknown',
    ];

    /**
     * @param  array<string, mixed>  $wifi
     * @return array<string, mixed>
     */
    public function normalize(User $user, array $wifi): array
    {
        $this->rejectIdentifiers($wifi);

        $consentGranted = $user->hasGrantedConsent('measurements');
        if (! $consentGranted) {
            return $this->emptyPayload('consent_not_granted');
        }

        $collectionStatus = $this->status($wifi['collection_status'] ?? null, 'not_collected');
        $available = (bool) ($wifi['available'] ?? false);

        $payload = [
            'available' => $available,
            'collection_status' => $collectionStatus,
            'connection_state' => $this->connectionState($wifi['connection_state'] ?? null),
            'connection_state_status' => $this->status($wifi['connection_state_status'] ?? null, $available ? 'unavailable' : $collectionStatus),
            'connection_state_source' => $this->source($wifi['connection_state_source'] ?? null),
            'rssi_dbm' => $this->availableValue($wifi, 'rssi_dbm', 'rssi_status'),
            'rssi_status' => $this->status($wifi['rssi_status'] ?? null, 'not_collected'),
            'rssi_source' => $this->source($wifi['rssi_source'] ?? null),
            'link_speed_mbps' => $this->availableValue($wifi, 'link_speed_mbps', 'link_speed_status'),
            'link_speed_status' => $this->status($wifi['link_speed_status'] ?? null, 'not_collected'),
            'link_speed_source' => $this->source($wifi['link_speed_source'] ?? null),
            'frequency_mhz' => $this->availableValue($wifi, 'frequency_mhz', 'frequency_status'),
            'frequency_status' => $this->status($wifi['frequency_status'] ?? null, 'not_collected'),
            'frequency_source' => $this->source($wifi['frequency_source'] ?? null),
            'band_ghz' => $this->availableValue($wifi, 'band_ghz', 'band_status'),
            'band_status' => $this->status($wifi['band_status'] ?? null, 'not_collected'),
            'band_source' => $this->source($wifi['band_source'] ?? null),
            'ssid_collected' => false,
            'bssid_collected' => false,
            'is_simulated' => false,
        ];

        if ($payload['band_ghz'] === null && $payload['frequency_mhz'] !== null) {
            $payload['band_ghz'] = $this->bandFromFrequency((int) $payload['frequency_mhz']);
            if ($payload['band_ghz'] !== null && $payload['band_status'] !== 'available') {
                $payload['band_status'] = 'available';
                $payload['band_source'] = $payload['frequency_source'] ?? 'android_wifi_manager';
            }
        }

        if (! $available) {
            $payload['rssi_dbm'] = null;
            $payload['link_speed_mbps'] = null;
            $payload['frequency_mhz'] = null;
            $payload['band_ghz'] = null;
        }

        return $payload;
    }

    public function persist(string $sessionId, array $payload): void
    {
        WifiMeasurement::query()->updateOrCreate(
            ['test_session_id' => $sessionId],
            $payload,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toApi(?WifiMeasurement $wifi): ?array
    {
        if ($wifi === null) {
            return null;
        }

        return [
            'available' => $wifi->available,
            'collection_status' => $wifi->collection_status,
            'connection_state' => $wifi->connection_state,
            'connection_state_status' => $wifi->connection_state_status,
            'connection_state_source' => $wifi->connection_state_source,
            'rssi_dbm' => $wifi->rssi_status === 'available' ? $wifi->rssi_dbm : null,
            'rssi_status' => $wifi->rssi_status,
            'rssi_source' => $wifi->rssi_source,
            'link_speed_mbps' => $wifi->link_speed_status === 'available' ? $wifi->link_speed_mbps : null,
            'link_speed_status' => $wifi->link_speed_status,
            'link_speed_source' => $wifi->link_speed_source,
            'frequency_mhz' => $wifi->frequency_status === 'available' ? $wifi->frequency_mhz : null,
            'frequency_status' => $wifi->frequency_status,
            'frequency_source' => $wifi->frequency_source,
            'band_ghz' => $wifi->band_status === 'available' ? $wifi->band_ghz : null,
            'band_status' => $wifi->band_status,
            'band_source' => $wifi->band_source,
            'ssid_collected' => false,
            'bssid_collected' => false,
            'is_simulated' => $wifi->is_simulated,
            'notice' => 'Les informations Wi-Fi sont facultatives. Le SSID et le BSSID ne sont pas collectés.',
        ];
    }

    /**
     * @param  array<string, mixed>  $wifi
     */
    private function rejectIdentifiers(array $wifi): void
    {
        $forbidden = ['ssid', 'bssid', 'wifi_ssid', 'wifi_bssid', 'ssid_hash', 'bssid_hash'];
        foreach ($forbidden as $key) {
            if (array_key_exists($key, $wifi) && $wifi[$key] !== null && $wifi[$key] !== '') {
                throw ValidationException::withMessages([
                    'wifi.'.$key => ['Le SSID et le BSSID ne sont pas collectés à ce stade.'],
                ]);
            }
        }

        if (($wifi['ssid_collected'] ?? false) === true || ($wifi['bssid_collected'] ?? false) === true) {
            throw ValidationException::withMessages([
                'wifi.ssid_collected' => ['Le SSID et le BSSID ne sont pas collectés à ce stade.'],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPayload(string $status): array
    {
        return [
            'available' => false,
            'collection_status' => $status,
            'connection_state' => null,
            'connection_state_status' => $status,
            'connection_state_source' => 'not_collected',
            'rssi_dbm' => null,
            'rssi_status' => $status,
            'rssi_source' => 'not_collected',
            'link_speed_mbps' => null,
            'link_speed_status' => $status,
            'link_speed_source' => 'not_collected',
            'frequency_mhz' => null,
            'frequency_status' => $status,
            'frequency_source' => 'not_collected',
            'band_ghz' => null,
            'band_status' => $status,
            'band_source' => 'not_collected',
            'ssid_collected' => false,
            'bssid_collected' => false,
            'is_simulated' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $wifi
     */
    private function availableValue(array $wifi, string $valueKey, string $statusKey): mixed
    {
        $status = $this->status($wifi[$statusKey] ?? null, 'not_collected');
        if ($status !== 'available') {
            return null;
        }

        return $wifi[$valueKey] ?? null;
    }

    private function status(mixed $value, string $fallback): string
    {
        if (is_string($value) && in_array($value, self::STATUSES, true)) {
            return $value;
        }

        return $fallback;
    }

    private function source(mixed $value): ?string
    {
        if (is_string($value) && in_array($value, self::SOURCES, true)) {
            return $value;
        }

        return $value === null ? null : 'client_reported';
    }

    private function connectionState(mixed $value): ?string
    {
        if (is_string($value) && in_array($value, self::CONNECTION_STATES, true)) {
            return $value;
        }

        return null;
    }

    private function bandFromFrequency(int $frequencyMhz): ?float
    {
        if ($frequencyMhz >= 2400 && $frequencyMhz < 2500) {
            return 2.4;
        }
        if ($frequencyMhz >= 4900 && $frequencyMhz < 5900) {
            return 5.0;
        }
        if ($frequencyMhz >= 5925 && $frequencyMhz <= 7125) {
            return 6.0;
        }

        return null;
    }
}
