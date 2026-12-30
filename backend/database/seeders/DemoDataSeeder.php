<?php

namespace Database\Seeders;

use App\Models\GeographicZone;
use App\Models\Role;
use App\Models\TestServer;
use App\Models\User;
use App\Models\UserConsent;
use App\Models\UserProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) && ! (bool) config('moov.demo_mode')) {
            return;
        }

        TestServer::query()->updateOrCreate(
            ['name' => 'Serveur de mesure prototype local'],
            [
                'base_url' => rtrim((string) config('moov.measurement_public_base_url', 'http://127.0.0.1:8085'), '/'),
                'is_active' => true,
                'is_simulated' => false,
            ],
        );

        $password = (string) env('DEMO_ACCOUNT_PASSWORD', '');
        if ($password === '') {
            $this->command?->warn('DEMO_ACCOUNT_PASSWORD absent : les comptes de démonstration ne sont pas créés.');

            return;
        }

        $zones = [
            [
                'code' => 'ZONE-DEMO-NORD',
                'name' => 'Zone démo Nord fictive',
                'wkt' => 'POLYGON((0 0, 0 1, 1 1, 1 0, 0 0))',
            ],
            [
                'code' => 'ZONE-DEMO-SUD',
                'name' => 'Zone démo Sud fictive',
                'wkt' => 'POLYGON((2 2, 2 3, 3 3, 3 2, 2 2))',
            ],
        ];

        $zoneIds = [];
        foreach ($zones as $definition) {
            $zone = GeographicZone::query()->updateOrCreate(
                ['code' => $definition['code']],
                [
                    'name' => $definition['name'],
                    'is_simulated' => true,
                    'simulation_label' => 'donnee_synthetique_demonstration',
                ],
            );
            DB::update(
                'UPDATE geographic_zones SET geom = ST_Multi(ST_GeomFromText(?, 4326)) WHERE id = ?',
                [$definition['wkt'], $zone->id],
            );
            $zoneIds[$definition['code']] = $zone->id;
        }

        $accounts = [
            ['email' => 'abonne.demo@example.test', 'name' => 'Abonné Démo', 'role' => 'subscriber', 'zone' => 'ZONE-DEMO-NORD'],
            ['email' => 'abonne.sud.demo@example.test', 'name' => 'Abonné Démo Sud', 'role' => 'subscriber', 'zone' => 'ZONE-DEMO-SUD'],
            ['email' => 'support.demo@example.test', 'name' => 'Support Démo', 'role' => 'support_agent', 'zone' => 'ZONE-DEMO-NORD'],
            ['email' => 'analyste.demo@example.test', 'name' => 'Analyste Démo', 'role' => 'analyst', 'zone' => 'ZONE-DEMO-NORD'],
            ['email' => 'superviseur.demo@example.test', 'name' => 'Superviseur Démo', 'role' => 'supervisor', 'zone' => 'ZONE-DEMO-NORD'],
            ['email' => 'admin.demo@example.test', 'name' => 'Admin Démo', 'role' => 'administrator', 'zone' => null],
        ];

        foreach ($accounts as $account) {
            $user = User::query()->updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => $password,
                    'account_kind' => 'demo',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ],
            );

            $role = Role::query()->where('name', $account['role'])->firstOrFail();
            $user->roles()->sync([$role->id]);

            UserProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'geographic_zone_id' => $account['zone'] ? $zoneIds[$account['zone']] : null,
                    'declared_offer_label' => $account['role'] === 'subscriber' ? 'Offre fictive de démonstration' : null,
                    'declared_subscriber_ref' => null,
                    'subscription_info_verified' => false,
                ],
            );

            UserConsent::query()->updateOrCreate(
                ['user_id' => $user->id, 'consent_type' => 'terms'],
                [
                    'granted' => true,
                    'granted_at' => now(),
                    'source' => 'seed',
                ],
            );

            if ($account['role'] === 'subscriber') {
                UserConsent::query()->updateOrCreate(
                    ['user_id' => $user->id, 'consent_type' => 'measurements'],
                    [
                        'granted' => true,
                        'granted_at' => now(),
                        'source' => 'seed',
                    ],
                );
            }
        }
    }
}
