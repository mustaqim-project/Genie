<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles')) {
            return;
        }

        $permission = Permission::firstOrCreate(
            ['code' => 'hrm.portal'],
            [
                'name' => 'Akses Absen & Portal Karyawan (ESS)',
                'module' => 'HRM',
            ]
        );

        $defaultRoleCodes = [
            'R-ADM', 'R-OWN', 'R-DOC', 'R-DOC-SPV', 'R-DO',
            'R-TRF', 'R-FLD', 'R-FIN', 'R-HR', 'R-CS', 'R-AM', 'R-MGR',
        ];

        $roles = Role::whereIn('code', $defaultRoleCodes)->get();
        foreach ($roles as $role) {
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        Permission::where('code', 'hrm.portal')->delete();
    }
};
