<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\AuditLog;
use App\Models\McpCredential;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RbacGovernanceService
{
    public const SYSTEM_PROTECTED_ROLES = ['R-ADM', 'R-OWN'];
    public const PRIMARY_ADMIN_EMAIL = 'admin@agungtrans.co.id';

    /**
     * Pastikan aktor tidak dapat memodifikasi role sistem (R-ADM/R-OWN) atau role miliknya sendiri
     * jika bukan SuperAdmin, serta mencegah penghapusan/pelemahan SuperAdmin.
     */
    public function assertCanManageRole(User $actor, Role $targetRole): void
    {
        if (in_array($targetRole->code, self::SYSTEM_PROTECTED_ROLES, true) && !$actor->isSuperAdmin()) {
            abort(403, "Forbidden: Role sistem [{$targetRole->code}] hanya dapat dikelola oleh SuperAdmin / Pimpinan.");
        }

        if (!$actor->isSuperAdmin() && $actor->roles()->where('roles.id', $targetRole->id)->exists()) {
            abort(403, 'Forbidden: Anda tidak diizinkan mengubah konfigurasi atau izin role Anda sendiri.');
        }
    }

    /**
     * Validasi privilege ceiling saat menetapkan sekumpulan permission ke role:
     * Non-SuperAdmin hanya boleh memberikan permission yang juga dimilikinya sendiri.
     *
     * @param  array<int, string|int>  $permissionIds
     */
    public function assertPermissionCeiling(User $actor, array $permissionIds): void
    {
        if ($actor->isSuperAdmin() || empty($permissionIds)) {
            return;
        }

        $requestedCodes = Permission::whereIn('id', $permissionIds)->pluck('code');
        foreach ($requestedCodes as $code) {
            if (!$actor->hasPermission((string) $code)) {
                abort(403, "Forbidden: Privilege Escalation ditolak — Anda tidak memiliki izin [{$code}] untuk diberikan ke role lain.");
            }
        }
    }

    /**
     * Pastikan aktor boleh mengelola user target dan/atau menetapkan role baru kepadanya.
     */
    public function assertCanManageUser(User $actor, User $targetUser, ?Role $newRole = null, string $operation = 'manage'): void
    {
        $targetIsSuper = $targetUser->isSuperAdmin()
            || strtolower((string) $targetUser->email) === self::PRIMARY_ADMIN_EMAIL;

        if ($targetIsSuper && !$actor->isSuperAdmin()) {
            abort(403, 'Forbidden: Hanya SuperAdmin / Pimpinan yang berhak mengelola akun SuperAdmin.');
        }

        if ($newRole !== null) {
            $this->assertCanAssignRole($actor, $newRole);

            if (!$actor->isSuperAdmin() && $targetUser->id === $actor->id) {
                abort(403, 'Forbidden: Anda tidak diizinkan mengubah peran akun Anda sendiri.');
            }

            // Cegah penurunan peran jika user target adalah satu-satunya SuperAdmin aktif tersisa
            if ($targetIsSuper && !in_array($newRole->code, self::SYSTEM_PROTECTED_ROLES, true)) {
                $this->assertNotLastActiveSuperAdmin($targetUser, 'mengubah peran');
            }
        }

        if (in_array($operation, ['deactivate', 'delete'], true)) {
            if ($targetUser->id === $actor->id) {
                abort(403, 'Forbidden: Anda tidak diizinkan menonaktifkan atau menghapus akun Anda sendiri.');
            }
            if (strtolower((string) $targetUser->email) === self::PRIMARY_ADMIN_EMAIL) {
                abort(403, 'Forbidden: Akun Administrator Sistem utama bersifat terproteksi.');
            }
            if ($targetIsSuper) {
                $this->assertNotLastActiveSuperAdmin($targetUser, $operation === 'delete' ? 'menghapus' : 'menonaktifkan');
            }
        }
    }

    public function assertCanAssignRole(User $actor, Role $role): void
    {
        if (in_array($role->code, self::SYSTEM_PROTECTED_ROLES, true) && !$actor->isSuperAdmin()) {
            abort(403, "Forbidden: Role sistem [{$role->code}] hanya dapat ditetapkan oleh SuperAdmin / Pimpinan.");
        }

        if ($actor->isSuperAdmin()) {
            return;
        }

        $role->loadMissing('permissions');
        foreach ($role->permissions as $perm) {
            if (!$actor->hasPermission($perm->code)) {
                abort(403, "Forbidden: Privilege Escalation ditolak — Role [{$role->code}] memiliki izin [{$perm->code}] di luar wewenang Anda.");
            }
        }
    }

    protected function assertNotLastActiveSuperAdmin(User $targetUser, string $actionVerb): void
    {
        $otherActiveSuperAdminCount = User::where('is_active', true)
            ->where('id', '!=', $targetUser->id)
            ->whereHas('roles', fn ($q) => $q->whereIn('code', self::SYSTEM_PROTECTED_ROLES))
            ->count();

        if ($otherActiveSuperAdminCount < 1) {
            abort(422, "Operasi ditolak: Tidak dapat {$actionVerb} SuperAdmin aktif terakhir di sistem.");
        }
    }

    /**
     * Cabut seluruh sesi web (kecuali optional $exceptSessionId), remember_token, dan MCP/Mobile tokens user.
     */
    public function revokeUserSessionsAndTokens(User $user, ?string $exceptSessionId = null): void
    {
        $user->forceFill(['remember_token' => null])->saveQuietly();
        $user->unsetRelation('roles');

        McpCredential::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        if (Schema::hasTable('sessions')) {
            $query = DB::table('sessions')->where('user_id', $user->id);
            if ($exceptSessionId !== null && $exceptSessionId !== '') {
                $query->where('id', '!=', $exceptSessionId);
            }
            $query->delete();
        }
    }

    public function recordAudit(string $action, string $objectType, ?string $objectId, ?array $oldValue, ?array $newValue, ?User $actor = null): void
    {
        AuditLog::record(
            action: $action,
            objectType: $objectType,
            objectId: $objectId,
            oldValue: $oldValue,
            newValue: $newValue,
            actorId: $actor?->id ?? auth()->id(),
            actorType: 'USER'
        );
    }

    /**
     * Hitung daftar permission codes efektif yang dimiliki user (termasuk SuperAdmin).
     *
     * @return Collection<int, string>
     */
    public function effectivePermissionCodes(User $user): Collection
    {
        return $user->allPermissions()->pluck('code');
    }
}
