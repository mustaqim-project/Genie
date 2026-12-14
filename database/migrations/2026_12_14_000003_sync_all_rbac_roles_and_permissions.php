<?php

use App\Models\Permission;
use App\Models\Role;
use App\Services\Security\RbacPermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sinkronkan seluruh Role standar dan seluruh Permission granular (menu sidebar, CRUD, dan fungsi controller)
     * ke server production secara idempoten dan non-destruktif.
     */
    public function up(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions') || !Schema::hasTable('role_permissions')) {
            return;
        }

        $roles = [];
        foreach (RbacPermissionCatalog::roles() as $r) {
            $role = Role::withTrashed()->where('code', $r['code'])->first();
            if (!$role) {
                $role = Role::create($r);
            } elseif ($role->trashed()) {
                $role->restore();
            }
            $roles[$r['code']] = $role;
        }

        $permissions = [];
        foreach (RbacPermissionCatalog::permissions() as $p) {
            $perm = Permission::withTrashed()->updateOrCreate(
                ['code' => $p['code']],
                [
                    'name' => $p['name'],
                    'module' => $p['module'],
                    'deleted_at' => null,
                ]
            );
            $permissions[$p['code']] = $perm->id;
        }

        $matrix = RbacPermissionCatalog::rolePermissionMatrix(array_keys($permissions));
        foreach ($matrix as $roleCode => $permCodes) {
            if (!isset($roles[$roleCode])) {
                continue;
            }
            $ids = array_values(array_filter(array_map(fn(string $c) => $permissions[$c] ?? null, $permCodes)));
            $roles[$roleCode]->permissions()->syncWithoutDetaching($ids);
        }
    }

    public function down(): void
    {
        // Sengaja dibiarkan kosong (non-destructive) agar rollback migration tidak menghapus permission aktif production.
    }
};
