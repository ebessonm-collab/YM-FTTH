<?php

namespace App\Support;

use App\Models\User;

class UserPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function from(User $user, bool $includePermissions = true): array
    {
        $user->loadMissing(['roles', 'profile.zone']);

        $payload = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'account_kind' => $user->account_kind,
            'status' => $user->status,
            'email_verified' => $user->hasVerifiedEmail(),
            'roles' => $user->roleNames(),
            'is_simulated' => $user->isDemo(),
            'simulation_label' => $user->isDemo() ? 'compte_demonstration' : null,
            'profile' => $user->profile ? [
                'geographic_zone_id' => $user->profile->geographic_zone_id,
                'zone' => $user->profile->zone ? [
                    'id' => $user->profile->zone->id,
                    'code' => $user->profile->zone->code,
                    'name' => $user->profile->zone->name,
                    'is_simulated' => $user->profile->zone->is_simulated,
                    'simulation_label' => $user->profile->zone->simulation_label,
                ] : null,
                'declared_offer_label' => $user->profile->declared_offer_label,
                'declared_subscriber_ref' => $user->profile->declared_subscriber_ref,
                'declared_download_mbps' => $user->profile->declared_download_mbps,
                'declared_upload_mbps' => $user->profile->declared_upload_mbps,
                'subscription_info_verified' => false,
                'subscription_notice' => 'Les informations d\'abonnement sont déclaratives. Elles ne sont pas vérifiées auprès de Moov Africa.',
            ] : null,
        ];

        if ($includePermissions) {
            $payload['permissions'] = $user->permissionNames();
        }

        return $payload;
    }
}
