<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\GeographicZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IncidentPermissionMigrationTest extends TestCase
{
    /**
     * @var list<string>
     */
    protected array $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh');
    }

    public function test_migrate_updates_an_existing_database_seeded_with_the_old_catalog(): void
    {
        $migration = require database_path('migrations/2026_12_31_110000_phase_b_incident_permissions.php');
        $migration->down();
        DB::table('migrations')->where('migration', '2026_12_31_110000_phase_b_incident_permissions')->delete();
        $this->seedOldCatalog();

        $zone = GeographicZone::query()->create([
            'code' => 'ZONE-INC-PERM',
            'name' => 'Zone permissions fictive',
            'is_simulated' => true,
        ]);
        $analyst = $this->operator('analyst', $zone);
        $supervisor = $this->operator('supervisor', $zone);
        $alert = $this->confirmedAlert($zone);

        $this->assertTrue($analyst->hasPermission(PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT));
        $this->assertFalse($supervisor->hasPermission(PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT));

        Artisan::call('migrate', ['--force' => true]);

        $analyst = $analyst->fresh(['roles.permissions']);
        $supervisor = $supervisor->fresh(['roles.permissions']);
        $this->assertFalse($analyst->hasPermission(PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT));
        $this->assertTrue($analyst->hasPermission(PermissionCatalog::INCIDENTS_COMMENT));
        $this->assertTrue($supervisor->hasPermission(PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT));
        $this->assertTrue($supervisor->hasPermission(PermissionCatalog::INCIDENTS_PUBLISH));

        Sanctum::actingAs($analyst);
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/to-incident', [
            'title' => 'Tentative analyste après migration',
        ])->assertForbidden();

        Sanctum::actingAs($supervisor);
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/to-incident', [
            'title' => 'Incident superviseur après migration',
        ])->assertCreated();
    }

    public function test_permission_migration_is_idempotent(): void
    {
        $this->seedRoles();
        $migration = require database_path('migrations/2026_12_31_110000_phase_b_incident_permissions.php');

        $permissionCount = Permission::query()->count();
        $pivotCount = DB::table('permission_role')->count();

        $migration->up();
        $migration->up();

        $this->assertSame($permissionCount, Permission::query()->count());
        $this->assertSame($pivotCount, DB::table('permission_role')->count());
        $this->assertSame(
            1,
            Permission::query()->where('name', PermissionCatalog::INCIDENTS_PUBLISH)->count(),
        );

        $analyst = Role::query()->where('name', 'analyst')->firstOrFail();
        $this->assertFalse($analyst->permissions()->where('name', PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT)->exists());
        $this->assertTrue($analyst->permissions()->where('name', PermissionCatalog::INCIDENTS_COMMENT)->exists());
    }

    public function test_permission_migration_down_restores_the_previous_role_state(): void
    {
        $this->seedRoles();
        $migration = require database_path('migrations/2026_12_31_110000_phase_b_incident_permissions.php');
        $migration->down();

        $analystRole = Role::query()->where('name', 'analyst')->firstOrFail();
        $supervisorRole = Role::query()->where('name', 'supervisor')->firstOrFail();
        $supportRole = Role::query()->where('name', 'support_agent')->firstOrFail();
        $adminRole = Role::query()->where('name', 'administrator')->firstOrFail();

        $this->assertFalse($analystRole->permissions()->where('name', PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT)->exists());
        $this->assertTrue($analystRole->permissions()->where('name', PermissionCatalog::INCIDENTS_READ)->exists());
        $this->assertFalse($analystRole->permissions()->where('name', PermissionCatalog::INCIDENTS_COMMENT)->exists());
        $this->assertFalse($supervisorRole->permissions()->where('name', PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT)->exists());
        $this->assertTrue($supervisorRole->permissions()->where('name', PermissionCatalog::INCIDENTS_CREATE_MANUAL)->exists());
        $this->assertTrue($supervisorRole->permissions()->where('name', PermissionCatalog::INCIDENTS_ASSIGN)->exists());
        $this->assertFalse($supervisorRole->permissions()->where('name', PermissionCatalog::INCIDENTS_PUBLISH)->exists());
        $this->assertTrue($supportRole->permissions()->where('name', PermissionCatalog::INCIDENTS_READ)->exists());
        $this->assertFalse($supportRole->permissions()->where('name', PermissionCatalog::INCIDENTS_COMMENT)->exists());
        $this->assertTrue($adminRole->permissions()->where('name', PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT)->exists());
        $this->assertFalse($adminRole->permissions()->where('name', PermissionCatalog::INCIDENTS_READ_ALL)->exists());
        $this->assertFalse(Permission::query()->where('name', PermissionCatalog::INCIDENTS_PUBLISH)->exists());

        $zone = GeographicZone::query()->create([
            'code' => 'ZONE-INC-DOWN',
            'name' => 'Zone rollback permissions fictive',
            'is_simulated' => true,
        ]);
        $analyst = $this->operator('analyst', $zone);
        $alert = $this->confirmedAlert($zone);
        Sanctum::actingAs($analyst);
        $this->postJson('/api/v1/operator/alerts/'.$alert->id.'/to-incident', [
            'title' => 'Tentative analyste après rollback',
        ])->assertForbidden();

        $migration->up();
        $permissionCount = Permission::query()->count();
        $pivotCount = DB::table('permission_role')->count();
        $migration->up();

        $this->assertSame($permissionCount, Permission::query()->count());
        $this->assertSame($pivotCount, DB::table('permission_role')->count());
        $this->assertFalse(
            Role::query()->where('name', 'analyst')->firstOrFail()
                ->permissions()->where('name', PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT)->exists()
        );
        $this->assertTrue(
            Role::query()->where('name', 'supervisor')->firstOrFail()
                ->permissions()->where('name', PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT)->exists()
        );
    }

    public function test_seeder_matches_the_validated_incident_matrix(): void
    {
        $this->seedRoles();

        $analyst = Role::query()->where('name', 'analyst')->firstOrFail();
        $supervisor = Role::query()->where('name', 'supervisor')->firstOrFail();
        $support = Role::query()->where('name', 'support_agent')->firstOrFail();

        $this->assertFalse($analyst->permissions()->where('name', PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT)->exists());
        $this->assertTrue($analyst->permissions()->where('name', PermissionCatalog::INCIDENTS_COMMENT)->exists());
        $this->assertTrue($supervisor->permissions()->where('name', PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT)->exists());
        $this->assertTrue($support->permissions()->where('name', PermissionCatalog::INCIDENTS_COMMENT)->exists());
        $this->assertFalse($support->permissions()->where('name', PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT)->exists());
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh');
        parent::tearDown();
    }

    private function seedOldCatalog(): void
    {
        $labels = PermissionCatalog::permissions();
        $new = [
            PermissionCatalog::INCIDENTS_READ_ALL,
            PermissionCatalog::INCIDENTS_PUBLISH,
            PermissionCatalog::INCIDENTS_TRANSITION,
            PermissionCatalog::INCIDENTS_COMMENT,
            PermissionCatalog::INCIDENTS_LINK_REPORT,
        ];

        $permissionIds = [];
        foreach ($labels as $name => $label) {
            if (in_array($name, $new, true)) {
                continue;
            }
            $permission = Permission::query()->updateOrCreate(
                ['name' => $name],
                ['label' => $label],
            );
            $permissionIds[$name] = $permission->id;
        }

        $roles = [
            'subscriber' => [
                'label' => 'Abonné',
                'permissions' => [
                    PermissionCatalog::PROFILE_READ_SELF,
                    PermissionCatalog::PROFILE_UPDATE_SELF,
                    PermissionCatalog::TESTS_CREATE_SELF,
                    PermissionCatalog::TESTS_READ_SELF,
                    PermissionCatalog::REPORTS_CREATE_SELF,
                    PermissionCatalog::REPORTS_READ_SELF,
                    PermissionCatalog::INCIDENTS_READ_PUBLISHED_ZONE,
                ],
            ],
            'support_agent' => [
                'label' => 'Agent support',
                'permissions' => [
                    PermissionCatalog::OPERATOR_ACCESS,
                    PermissionCatalog::PROFILE_READ_SELF,
                    PermissionCatalog::REPORTS_READ_ZONE,
                    PermissionCatalog::REPORTS_QUALIFY,
                    PermissionCatalog::TESTS_READ_ZONE,
                    PermissionCatalog::INCIDENTS_READ,
                    PermissionCatalog::DIAGNOSIS_READ_ZONE,
                    PermissionCatalog::ALERTS_READ,
                    PermissionCatalog::ALERTS_READ_ZONE,
                    PermissionCatalog::ALERTS_CONFIRM,
                    PermissionCatalog::ALERTS_REJECT,
                ],
            ],
            'analyst' => [
                'label' => 'Analyste réseau',
                'permissions' => [
                    PermissionCatalog::OPERATOR_ACCESS,
                    PermissionCatalog::PROFILE_READ_SELF,
                    PermissionCatalog::REPORTS_READ_ZONE,
                    PermissionCatalog::TESTS_READ_ZONE,
                    PermissionCatalog::DIAGNOSIS_READ_ZONE,
                    PermissionCatalog::ALERTS_READ,
                    PermissionCatalog::ALERTS_READ_ZONE,
                    PermissionCatalog::INCIDENTS_READ,
                    PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT,
                ],
            ],
            'supervisor' => [
                'label' => 'Superviseur',
                'permissions' => [
                    PermissionCatalog::OPERATOR_ACCESS,
                    PermissionCatalog::PROFILE_READ_SELF,
                    PermissionCatalog::REPORTS_READ_ZONE,
                    PermissionCatalog::REPORTS_QUALIFY,
                    PermissionCatalog::TESTS_READ_ZONE,
                    PermissionCatalog::ALERTS_READ,
                    PermissionCatalog::ALERTS_READ_ZONE,
                    PermissionCatalog::ALERTS_CONFIRM,
                    PermissionCatalog::ALERTS_REJECT,
                    PermissionCatalog::INCIDENTS_READ,
                    PermissionCatalog::INCIDENTS_CREATE_MANUAL,
                    PermissionCatalog::INCIDENTS_ASSIGN,
                    PermissionCatalog::DIAGNOSIS_READ_ZONE,
                ],
            ],
            'administrator' => [
                'label' => 'Administrateur',
                'permissions' => array_keys($permissionIds),
            ],
        ];

        foreach ($roles as $name => $definition) {
            $role = Role::query()->updateOrCreate(
                ['name' => $name],
                ['label' => $definition['label']],
            );
            $role->permissions()->sync(
                collect($definition['permissions'])->map(fn (string $permission) => $permissionIds[$permission])->all()
            );
        }
    }

    private function operator(string $role, GeographicZone $zone): User
    {
        $user = User::factory()->withRole($role)->create();
        $user->profile()->update(['geographic_zone_id' => $zone->id]);

        return $user->fresh(['roles.permissions', 'profile']);
    }

    private function confirmedAlert(GeographicZone $zone): Alert
    {
        return Alert::query()->create([
            'geographic_zone_id' => $zone->id,
            'alert_type' => 'degradation_collective',
            'rule_code' => 'acces_collectif',
            'status' => 'confirmee',
            'episode_state' => 'active',
            'observation_state' => 'nouvelle',
            'is_simulated' => true,
            'simulation_label' => 'Simulation — données fictives',
        ]);
    }
}
