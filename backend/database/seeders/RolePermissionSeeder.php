<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissionIds = [];

        foreach (PermissionCatalog::permissions() as $name => $label) {
            $permission = Permission::query()->updateOrCreate(
                ['name' => $name],
                ['label' => $label],
            );
            $permissionIds[$name] = $permission->id;
        }

        foreach (PermissionCatalog::roles() as $name => $definition) {
            $role = Role::query()->updateOrCreate(
                ['name' => $name],
                ['label' => $definition['label']],
            );

            $role->permissions()->sync(
                collect($definition['permissions'])->map(fn (string $permission) => $permissionIds[$permission])->all()
            );
        }
    }
}
