<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Permissions incidents ajoutées en Phase B.
     *
     * @var list<string>
     */
    private array $newPermissions = [
        PermissionCatalog::INCIDENTS_READ_ALL,
        PermissionCatalog::INCIDENTS_PUBLISH,
        PermissionCatalog::INCIDENTS_TRANSITION,
        PermissionCatalog::INCIDENTS_COMMENT,
        PermissionCatalog::INCIDENTS_LINK_REPORT,
    ];

    /**
     * Toutes les permissions incidents connues après Phase B.
     *
     * @var list<string>
     */
    private array $incidentPermissions = [
        PermissionCatalog::INCIDENTS_READ,
        PermissionCatalog::INCIDENTS_READ_ALL,
        PermissionCatalog::INCIDENTS_CREATE_MANUAL,
        PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT,
        PermissionCatalog::INCIDENTS_ASSIGN,
        PermissionCatalog::INCIDENTS_PUBLISH,
        PermissionCatalog::INCIDENTS_TRANSITION,
        PermissionCatalog::INCIDENTS_COMMENT,
        PermissionCatalog::INCIDENTS_LINK_REPORT,
        PermissionCatalog::INCIDENTS_READ_PUBLISHED_ZONE,
    ];

    public function up(): void
    {
        $ids = $this->ensurePermissions($this->permissionLabels());
        $this->syncIncidentPermissions($ids, $this->validatedIncidentMatrix());
    }

    public function down(): void
    {
        // Restaure l'état antérieur des autres rôles et permissions, puis
        // supprime les permissions ajoutées en Phase B. L'analyste ne
        // récupère jamais incidents.create.from_alert : ce droit
        // contredisait déjà la décision validée en Phase 6.
        $ids = $this->existingPermissionIds($this->incidentPermissions);
        $this->syncIncidentPermissions($ids, $this->previousIncidentMatrix());

        $newIds = $this->existingPermissionIds($this->newPermissions);
        if ($newIds !== []) {
            DB::table('permission_role')->whereIn('permission_id', array_values($newIds))->delete();
            DB::table('permissions')->whereIn('id', array_values($newIds))->delete();
        }
    }

    /**
     * @param  array<string, string>  $labels
     * @return array<string, int>
     */
    private function ensurePermissions(array $labels): array
    {
        $ids = [];
        foreach ($labels as $name => $label) {
            $existing = DB::table('permissions')->where('name', $name)->first();
            if ($existing !== null) {
                $ids[$name] = (int) $existing->id;

                continue;
            }

            $ids[$name] = (int) DB::table('permissions')->insertGetId([
                'name' => $name,
                'label' => $label,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    /**
     * @param  list<string>  $names
     * @return array<string, int>
     */
    private function existingPermissionIds(array $names): array
    {
        return DB::table('permissions')
            ->whereIn('name', $names)
            ->pluck('id', 'name')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  array<string, int>  $permissionIds
     * @param  array<string, list<string>>  $matrix
     */
    private function syncIncidentPermissions(array $permissionIds, array $matrix): void
    {
        $incidentIds = array_values($permissionIds);
        if ($incidentIds === []) {
            return;
        }

        foreach ($matrix as $roleName => $allowed) {
            $role = DB::table('roles')->where('name', $roleName)->first();
            if ($role === null) {
                continue;
            }

            DB::table('permission_role')
                ->where('role_id', $role->id)
                ->whereIn('permission_id', $incidentIds)
                ->delete();

            foreach ($allowed as $permissionName) {
                if (! isset($permissionIds[$permissionName])) {
                    continue;
                }

                $exists = DB::table('permission_role')
                    ->where('permission_id', $permissionIds[$permissionName])
                    ->where('role_id', $role->id)
                    ->exists();
                if ($exists) {
                    continue;
                }

                DB::table('permission_role')->insert([
                    'permission_id' => $permissionIds[$permissionName],
                    'role_id' => $role->id,
                ]);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function permissionLabels(): array
    {
        $labels = [];
        foreach ($this->incidentPermissions as $name) {
            $labels[$name] = PermissionCatalog::permissions()[$name];
        }

        return $labels;
    }

    /**
     * @return array<string, list<string>>
     */
    private function validatedIncidentMatrix(): array
    {
        return [
            'subscriber' => [
                PermissionCatalog::INCIDENTS_READ_PUBLISHED_ZONE,
            ],
            'support_agent' => [
                PermissionCatalog::INCIDENTS_READ,
                PermissionCatalog::INCIDENTS_COMMENT,
            ],
            'analyst' => [
                PermissionCatalog::INCIDENTS_READ,
                PermissionCatalog::INCIDENTS_COMMENT,
            ],
            'supervisor' => [
                PermissionCatalog::INCIDENTS_READ,
                PermissionCatalog::INCIDENTS_CREATE_MANUAL,
                PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT,
                PermissionCatalog::INCIDENTS_ASSIGN,
                PermissionCatalog::INCIDENTS_PUBLISH,
                PermissionCatalog::INCIDENTS_TRANSITION,
                PermissionCatalog::INCIDENTS_COMMENT,
                PermissionCatalog::INCIDENTS_LINK_REPORT,
            ],
            'administrator' => [
                PermissionCatalog::INCIDENTS_READ,
                PermissionCatalog::INCIDENTS_READ_ALL,
                PermissionCatalog::INCIDENTS_CREATE_MANUAL,
                PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT,
                PermissionCatalog::INCIDENTS_ASSIGN,
                PermissionCatalog::INCIDENTS_PUBLISH,
                PermissionCatalog::INCIDENTS_TRANSITION,
                PermissionCatalog::INCIDENTS_COMMENT,
                PermissionCatalog::INCIDENTS_LINK_REPORT,
                PermissionCatalog::INCIDENTS_READ_PUBLISHED_ZONE,
            ],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function previousIncidentMatrix(): array
    {
        return [
            'subscriber' => [
                PermissionCatalog::INCIDENTS_READ_PUBLISHED_ZONE,
            ],
            'support_agent' => [
                PermissionCatalog::INCIDENTS_READ,
            ],
            'analyst' => [
                PermissionCatalog::INCIDENTS_READ,
            ],
            'supervisor' => [
                PermissionCatalog::INCIDENTS_READ,
                PermissionCatalog::INCIDENTS_CREATE_MANUAL,
                PermissionCatalog::INCIDENTS_ASSIGN,
            ],
            'administrator' => [
                PermissionCatalog::INCIDENTS_READ,
                PermissionCatalog::INCIDENTS_CREATE_MANUAL,
                PermissionCatalog::INCIDENTS_CREATE_FROM_ALERT,
                PermissionCatalog::INCIDENTS_ASSIGN,
                PermissionCatalog::INCIDENTS_READ_PUBLISHED_ZONE,
            ],
        ];
    }
};
