<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\GeographicZone;
use App\Models\UserConsent;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\UserPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(UserPayload::from($request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'geographic_zone_id' => ['nullable', 'uuid', Rule::exists('geographic_zones', 'id')],
            'declared_offer_label' => ['nullable', 'string', 'max:120'],
            'declared_subscriber_ref' => ['nullable', 'string', 'max:80'],
            'declared_download_mbps' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'declared_upload_mbps' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ]);

        if (array_key_exists('name', $validated)) {
            $user->forceFill(['name' => $validated['name']])->save();
        }

        $profile = $user->profile()->firstOrCreate(['user_id' => $user->id]);
        $profile->fill([
            'geographic_zone_id' => $validated['geographic_zone_id'] ?? $profile->geographic_zone_id,
            'declared_offer_label' => array_key_exists('declared_offer_label', $validated)
                ? $validated['declared_offer_label']
                : $profile->declared_offer_label,
            'declared_subscriber_ref' => array_key_exists('declared_subscriber_ref', $validated)
                ? $validated['declared_subscriber_ref']
                : $profile->declared_subscriber_ref,
            'declared_download_mbps' => array_key_exists('declared_download_mbps', $validated)
                ? $validated['declared_download_mbps']
                : $profile->declared_download_mbps,
            'declared_upload_mbps' => array_key_exists('declared_upload_mbps', $validated)
                ? $validated['declared_upload_mbps']
                : $profile->declared_upload_mbps,
            'subscription_info_verified' => false,
        ])->save();

        AuditLogger::record('profile.updated', $user, $user::class, (string) $user->id);

        return ApiResponse::success(UserPayload::from($user->fresh(['roles.permissions', 'profile.zone'])));
    }

    public function consents(Request $request): JsonResponse
    {
        $consents = $request->user()->consents()->orderBy('consent_type')->get()->map(fn (UserConsent $consent) => [
            'consent_type' => $consent->consent_type,
            'granted' => $consent->granted,
            'granted_at' => optional($consent->granted_at)?->toIso8601String(),
            'revoked_at' => optional($consent->revoked_at)?->toIso8601String(),
        ]);

        return ApiResponse::success($consents);
    }

    public function updateConsents(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'consents' => ['required', 'array', 'min:1'],
            'consents.*.consent_type' => ['required', 'in:terms,measurements,precise_location,notifications'],
            'consents.*.granted' => ['required', 'boolean'],
        ]);

        $user = $request->user();

        foreach ($validated['consents'] as $item) {
            if ($item['consent_type'] === 'terms' && $item['granted'] !== true) {
                return ApiResponse::error(
                    'validation_failed',
                    'Le consentement aux conditions d\'utilisation reste obligatoire.',
                    422,
                );
            }

            UserConsent::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'consent_type' => $item['consent_type'],
                ],
                [
                    'granted' => $item['granted'],
                    'granted_at' => $item['granted'] ? now() : null,
                    'revoked_at' => $item['granted'] ? null : now(),
                    'source' => 'profile',
                ],
            );
        }

        AuditLogger::record('profile.consents_updated', $user, $user::class, (string) $user->id);

        return $this->consents($request);
    }

    public function devices(Request $request): JsonResponse
    {
        $devices = $request->user()->devices()->orderByDesc('last_seen_at')->get()->map(fn (Device $device) => [
            'id' => $device->id,
            'platform' => $device->platform,
            'device_label' => $device->device_label,
            'app_version' => $device->app_version,
            'last_seen_at' => optional($device->last_seen_at)?->toIso8601String(),
        ]);

        return ApiResponse::success($devices);
    }

    public function storeDevice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform' => ['required', 'in:android,ios,web'],
            'device_label' => ['nullable', 'string', 'max:80'],
            'app_version' => ['nullable', 'string', 'max:30'],
        ]);

        $device = $request->user()->devices()->create([
            ...$validated,
            'last_seen_at' => now(),
        ]);

        return ApiResponse::success([
            'id' => $device->id,
            'platform' => $device->platform,
            'device_label' => $device->device_label,
            'app_version' => $device->app_version,
            'last_seen_at' => optional($device->last_seen_at)?->toIso8601String(),
        ], 201);
    }

    public function zones(): JsonResponse
    {
        $zones = GeographicZone::query()->orderBy('name')->get()->map(fn (GeographicZone $zone) => [
            'id' => $zone->id,
            'code' => $zone->code,
            'name' => $zone->name,
            'is_simulated' => $zone->is_simulated,
            'simulation_label' => $zone->simulation_label,
        ]);

        return ApiResponse::success($zones);
    }
}
