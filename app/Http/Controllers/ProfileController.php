<?php

namespace App\Http\Controllers;

use App\Services\Security\RbacGovernanceService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
        ];
    }
    /**
     * Tampilkan halaman profil pengguna saat ini beserta hak akses yang dimiliki
     */
    public function show()
    {
        $user = Auth::user();
        $user->load('roles.permissions');
        $permissions = $user->allPermissions();

        return view('auth.profile', compact('user', 'permissions'));
    }

    /**
     * Perbarui data profil pengguna
     */
    public function update(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'job_title' => 'nullable|string|max:100',
        ]);

        $user->update($validated);

        return back()->with('success', 'Profil Anda berhasil diperbarui.');
    }

    /**
     * Ubah kata sandi pengguna
     */
    public function updatePassword(Request $request, RbacGovernanceService $rbac)
    {
        $user = Auth::user();

        $passwordRule = app()->isProduction()
            ? Password::min(10)->letters()->mixedCase()->numbers()->symbols()
            : Password::min(10)->letters()->numbers();

        $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'string', $passwordRule, 'confirmed'],
        ]);

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi saat ini tidak cocok.']);
        }

        $emailPrefix = strtolower(explode('@', (string) $user->email)[0] ?? '');
        if ($emailPrefix !== '' && strlen($emailPrefix) >= 3 && str_contains(strtolower((string) $request->password), $emailPrefix)) {
            return back()->withErrors(['password' => 'Kata sandi baru tidak boleh memuat bagian dari alamat email Anda.']);
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        $request->session()->regenerate();
        $rbac->revokeUserSessionsAndTokens($user, $request->session()->getId());
        $rbac->recordAudit('PASSWORD_CHANGED', 'User', $user->id, null, ['email' => $user->email], $user);

        return back()->with('success', 'Kata sandi Anda berhasil diubah dan seluruh sesi perangkat lain telah dicabut.');
    }
}
