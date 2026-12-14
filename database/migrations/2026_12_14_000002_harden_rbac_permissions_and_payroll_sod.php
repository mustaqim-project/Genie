<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payroll_runs') && !Schema::hasColumn('payroll_runs', 'created_by_user_id')) {
            Schema::table('payroll_runs', function (Blueprint $table): void {
                $table->foreignUuid('created_by_user_id')->nullable()->after('status')->constrained('users')->nullOnDelete();
            });
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('roles') && Schema::hasTable('role_permissions')) {
            $deletePerm = Permission::updateOrCreate(
                ['code' => 'document.delete'],
                [
                    'name' => 'Menghapus Draft Dokumen Pabean',
                    'module' => 'Core Bisnis - Document',
                ]
            );

            $rolesToGrant = Role::whereIn('code', ['R-ADM', 'R-OWN', 'R-DOC-SPV'])->get();
            foreach ($rolesToGrant as $role) {
                $role->permissions()->syncWithoutDetaching([$deletePerm->id]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payroll_runs') && Schema::hasColumn('payroll_runs', 'created_by_user_id')) {
            Schema::table('payroll_runs', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('created_by_user_id');
            });
        }
    }
};
