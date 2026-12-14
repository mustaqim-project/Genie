<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Security\RbacGovernanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RoleController extends Controller implements HasMiddleware
{
    public function __construct(
        protected RbacGovernanceService $rbac
    ) {
    }

    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:setting.view|setting.manage|setting.role.manage', only: ['index']),
            new Middleware('permission:setting.role.manage|setting.manage', except: ['index']),
        ];
    }
    /**
     * Tampilkan Cockpit Manajemen Peran & Hak Akses (RBAC) bergaya Apple HIG / Cooca Core.
     */
    public function index(): View
    {
        $roles = Role::with(['permissions', 'users'])->get();
        $members = User::with('roles')->latest()->get();
        $permissions = Permission::orderBy('module')->orderBy('name')->get()->groupBy('module');

        return view('settings.roles', compact('roles', 'members', 'permissions'));
    }

    /**
     * Buat Role Custom Baru
     */
    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);

        $code = !empty($validated['code'])
            ? strtoupper(trim($validated['code']))
            : 'R-' . strtoupper(Str::slug($validated['name']));

        if (in_array($code, RbacGovernanceService::SYSTEM_PROTECTED_ROLES, true)) {
            return back()->with('error', "Kode role '{$code}' dicadangkan untuk sistem dan tidak dapat dibuat ulang.");
        }

        if (Role::withTrashed()->where('code', $code)->exists()) {
            return back()->with('error', "Kode role '{$code}' sudah digunakan. Silakan gunakan kode lain.");
        }

        $permissionIds = [];
        if (!empty($validated['permissions'])) {
            $permissionIds = Permission::whereIn('id', $validated['permissions'])
                ->orWhereIn('code', $validated['permissions'])
                ->pluck('id')
                ->all();
            $this->rbac->assertPermissionCeiling($actor, $permissionIds);
        }

        $role = Role::create([
            'name' => trim($validated['name']),
            'code' => $code,
            'description' => $validated['description'] ?? null,
        ]);

        if (!empty($permissionIds)) {
            $role->permissions()->sync($permissionIds);
        }

        $this->rbac->recordAudit('ROLE_CREATED', 'Role', $role->id, null, [
            'code' => $role->code,
            'name' => $role->name,
            'permission_count' => count($permissionIds),
        ], $actor);

        return back()->with('success', "Role custom [{$role->code}] '{$role->name}' berhasil dibuat.");
    }

    /**
     * Perbarui Role & Matriks Permissions
     */
    public function update(Request $request, Role $role): RedirectResponse
    {
        $actor = $request->user();
        $this->rbac->assertCanManageRole($actor, $role);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);

        $oldPermCodes = $role->permissions()->pluck('code')->sort()->values()->all();

        $permissionIds = [];
        if (!empty($validated['permissions'])) {
            $permissionIds = Permission::whereIn('id', $validated['permissions'])
                ->orWhereIn('code', $validated['permissions'])
                ->pluck('id')
                ->all();
            $this->rbac->assertPermissionCeiling($actor, $permissionIds);
        }

        $role->update([
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
        ]);

        $role->permissions()->sync($permissionIds);
        $newPermCodes = Permission::whereIn('id', $permissionIds)->pluck('code')->sort()->values()->all();

        $this->rbac->recordAudit('ROLE_PERMISSIONS_UPDATED', 'Role', $role->id, [
            'code' => $role->code,
            'permissions' => $oldPermCodes,
        ], [
            'code' => $role->code,
            'permissions' => $newPermCodes,
        ], $actor);

        return back()->with('success', "Hak akses dan konfigurasi peran [{$role->code}] '{$role->name}' berhasil diperbarui.");
    }

    /**
     * Hapus Role Custom
     */
    public function destroy(Role $role): RedirectResponse
    {
        $actor = auth()->user();
        $this->rbac->assertCanManageRole($actor, $role);

        if (in_array($role->code, RbacGovernanceService::SYSTEM_PROTECTED_ROLES, true)) {
            return back()->with('error', "Role sistem [{$role->code}] bersifat terproteksi dan tidak boleh dihapus.");
        }

        if ($role->users()->count() > 0) {
            return back()->with('error', "Role [{$role->code}] masih digunakan oleh {$role->users()->count()} anggota tim. Pindahkan peran mereka terlebih dahulu sebelum menghapus.");
        }

        $name = $role->name;
        $code = $role->code;
        $role->permissions()->detach();
        $role->delete();

        $this->rbac->recordAudit('ROLE_DELETED', 'Role', $role->id, ['code' => $code, 'name' => $name], null, $actor);

        return back()->with('success', "Role [{$code}] '{$name}' berhasil dihapus.");
    }

    /**
     * Tambah Anggota Tim Baru dari Cockpit RBAC
     */
    public function storeMember(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role_id' => ['required', 'exists:roles,id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:100'],
        ]);

        $targetRole = Role::with('permissions')->findOrFail($validated['role_id']);
        $this->rbac->assertCanAssignRole($actor, $targetRole);

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
            'job_title' => $validated['job_title'] ?? null,
            'department' => $validated['department'] ?? null,
            'is_active' => true,
        ]);

        $user->roles()->sync([$targetRole->id]);

        $this->rbac->recordAudit('MEMBER_CREATED', 'User', $user->id, null, [
            'email' => $user->email,
            'role' => $targetRole->code,
        ], $actor);

        return back()->with('success', "Anggota tim '{$user->name}' berhasil didaftarkan ke sistem.");
    }

    /**
     * Ubah Peran Anggota Tim Secara Cepat
     */
    public function updateMemberRole(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        $validated = $request->validate([
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        $targetRole = Role::with('permissions')->findOrFail($validated['role_id']);
        $this->rbac->assertCanManageUser($actor, $user, $targetRole, 'role_change');

        $oldRoles = $user->roles()->pluck('code')->all();
        $user->roles()->sync([$targetRole->id]);
        $this->rbac->revokeUserSessionsAndTokens($user, $user->id === $actor->id ? $request->session()->getId() : null);

        $this->rbac->recordAudit('MEMBER_ROLE_UPDATED', 'User', $user->id, [
            'roles' => $oldRoles,
        ], [
            'roles' => [$targetRole->code],
        ], $actor);

        return back()->with('success', "Peran anggota '{$user->name}' berhasil diubah menjadi [{$targetRole->code}] {$targetRole->name}.");
    }

    /**
     * Hapus / Nonaktifkan Anggota Tim
     */
    public function destroyMember(User $user): RedirectResponse
    {
        $actor = auth()->user();
        if ($user->id === $actor->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if (strtolower((string) $user->email) === RbacGovernanceService::PRIMARY_ADMIN_EMAIL) {
            return back()->with('error', 'Akun Administrator Sistem utama tidak dapat dihapus.');
        }

        $this->rbac->assertCanManageUser($actor, $user, null, 'delete');

        $name = $user->name;
        $email = $user->email;
        $oldRoles = $user->roles()->pluck('code')->all();

        $this->rbac->revokeUserSessionsAndTokens($user);
        $user->roles()->detach();
        $user->delete();

        $this->rbac->recordAudit('MEMBER_DELETED', 'User', $user->id, [
            'email' => $email,
            'roles' => $oldRoles,
        ], null, $actor);

        return back()->with('success', "Anggota tim '{$name}' berhasil dihapus dari sistem.");
    }
}
