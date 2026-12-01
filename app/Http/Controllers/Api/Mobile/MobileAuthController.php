<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\CalendarEvent;
use App\Models\ClientInvoice;
use App\Models\Employee;
use App\Models\McpCredential;
use App\Models\Project;
use App\Models\Shipment;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MobileAuthController extends Controller
{
    /**
     * Login Mobile App -> mengembalikan Bearer Token (SHA-256 McpCredential).
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $email = strtolower(trim((string) $validated['email']));
        $lockoutKey = 'mobile_login_attempts_' . md5($email . '|' . $request->ip());
        $attempts = (int) \Illuminate\Support\Facades\Cache::get($lockoutKey, 0);
        if ($attempts >= 5) {
            \App\Models\AuditLog::record('MOBILE_LOCKOUT', 'User', null, null, ['email' => $email, 'ip' => $request->ip()]);
            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak percobaan login gagal. Akun dikunci sementara selama 15 menit.',
            ], 429);
        }

        $user = User::where('email', $email)->first();
        if (!$user || !Hash::check($validated['password'], $user->password)) {
            \Illuminate\Support\Facades\Cache::put($lockoutKey, $attempts + 1, now()->addMinutes(15));
            \App\Models\AuditLog::record('MOBILE_LOGIN_FAILED', 'User', $user?->id, null, ['email' => $email, 'ip' => $request->ip()]);
            return response()->json([
                'success' => false,
                'message' => 'Email atau kata sandi salah.',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Akun pengguna tidak aktif.',
            ], 403);
        }

        \Illuminate\Support\Facades\Cache::forget($lockoutKey);

        // Wajib tantangan 2FA OTP cukup pada login pertama kali peran sensitif saat produksi / diaktifkan
        $enforce2fa = (bool) config('auth.mobile_enforce_2fa', app()->isProduction());
        if ($enforce2fa && !$user->hasCompletedFirstLoginOtp() && $user->hasAnyRole(['R-OWN', 'R-DIR', 'R-FIN', 'R-ADM', 'R-HR'])) {
            $otpCode = (string) random_int(100000, 999999);
            $challengeToken = 'mob2fa_' . Str::random(40);
            \Illuminate\Support\Facades\Cache::put('mobile_2fa_' . hash('sha256', $challengeToken), [
                'user_id' => $user->id,
                'otp_hash' => hash('sha256', $otpCode),
                'device_name' => $validated['device_name'] ?? 'GENIE Mobile App',
                'attempts' => 0,
            ], now()->addMinutes(10));

            try {
                \Illuminate\Support\Facades\Mail::to($user->email)->send(
                    new \App\Mail\LoginOtpMail($user, $otpCode, (string) $request->ip(), (string) $request->userAgent())
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mengirim email OTP mobile 2FA: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'requires_2fa' => true,
                'challenge_token' => $challengeToken,
                'message' => 'Kode verifikasi 2FA telah dikirim ke email terdaftar Anda.',
            ], 202);
        }

        return $this->issueMobileTokenResponse($user, $validated['device_name'] ?? 'GENIE Mobile App');
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge_token' => 'required|string',
            'otp' => 'required|string|size:6',
        ]);

        $cacheKey = 'mobile_2fa_' . hash('sha256', trim($validated['challenge_token']));
        $challenge = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (!$challenge) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi verifikasi OTP mobile tidak valid atau telah kedaluwarsa.',
            ], 401);
        }

        if (!hash_equals((string) $challenge['otp_hash'], hash('sha256', trim($validated['otp'])))) {
            $challenge['attempts'] = ($challenge['attempts'] ?? 0) + 1;
            if ($challenge['attempts'] >= 3) {
                \Illuminate\Support\Facades\Cache::forget($cacheKey);
                return response()->json([
                    'success' => false,
                    'message' => 'Kode OTP salah 3 kali. Silakan ulangi proses login.',
                ], 401);
            }
            \Illuminate\Support\Facades\Cache::put($cacheKey, $challenge, now()->addMinutes(10));
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP tidak sesuai.',
            ], 422);
        }

        \Illuminate\Support\Facades\Cache::forget($cacheKey);
        $user = User::find($challenge['user_id']);
        if (!$user || !$user->is_active) {
            return response()->json(['success' => false, 'message' => 'Akun pengguna tidak aktif.'], 403);
        }

        if (!$user->hasCompletedFirstLoginOtp()) {
            $user->forceFill(['otp_verified_at' => now()])->save();
        }

        return $this->issueMobileTokenResponse($user, (string) ($challenge['device_name'] ?? 'GENIE Mobile App'));
    }

    protected function issueMobileTokenResponse(User $user, string $deviceName): JsonResponse
    {
        $plainToken = 'genie_mob_' . Str::random(48);
        McpCredential::create([
            'user_id' => $user->id,
            'name' => $deviceName,
            'provider_hint' => 'mobile',
            'scope_roles' => $user->roles()->pluck('code')->toArray(),
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays(14),
        ]);

        \App\Models\AuditLog::record('MOBILE_LOGIN_SUCCESS', 'User', $user->id, null, ['device' => $deviceName]);
        $employee = Employee::where('user_id', $user->id)->first(['id', 'nik', 'full_name', 'position', 'team', 'work_mode']);

        return response()->json([
            'success' => true,
            'token_type' => 'Bearer',
            'access_token' => $plainToken,
            'expires_at' => now()->addDays(14)->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'job_title' => $user->job_title,
                'department' => $user->department,
                'roles' => $user->roles()->pluck('name', 'code'),
                'employee' => $employee,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var McpCredential|null $credential */
        $credential = $request->attributes->get('mobile_credential');
        if ($credential) {
            $credential->update(['revoked_at' => now()]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Berhasil keluar dan mencabut token mobile.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $employee = Employee::where('user_id', $user->id)->first(['id', 'nik', 'full_name', 'position', 'team', 'work_mode']);

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'job_title' => $user->job_title,
                'department' => $user->department,
                'roles' => $user->roles()->pluck('name', 'code'),
                'employee' => $employee,
            ],
        ]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $isSuper = $user->isSuperAdmin();

        return response()->json([
            'success' => true,
            'data' => [
                'active_shipments' => ($isSuper || $user->hasAnyPermission(['document.view', 'do.view', 'traffic.view', 'dashboard.view']))
                    ? Shipment::whereNull('closed_at')->count()
                    : null,
                'my_pending_todos' => Todo::where('assigned_to_user_id', $user->id)->where('status', '!=', 'DONE')->count(),
                'active_projects' => ($isSuper || $user->hasAnyPermission(['document.view', 'hrm.view', 'crm.view', 'dashboard.view']))
                    ? Project::where('status', 'ACTIVE')->count()
                    : null,
                'upcoming_events_today' => CalendarEvent::where('user_id', $user->id)->whereDate('start_at', now()->toDateString())->count(),
                'outstanding_ar_idr' => ($isSuper || $user->hasAnyPermission(['finance.view', 'dashboard.financial']))
                    ? (float) ClientInvoice::whereNotIn('status', ['PAID', 'VOID', 'CANCELLED'])->sum('total_tagihan_idr')
                    : null,
            ],
        ]);
    }

    /**
     * Ambil parameter pengaturan terpusat untuk sinkronisasi perilaku Mobile App.
     */
    public function settings(): JsonResponse
    {
        $all = \App\Models\SystemSetting::getAllGrouped();

        return response()->json([
            'success' => true,
            'data' => [
                'sales_geofence_radius_m' => (int) ($all['sales_geofence_radius_m'] ?? 200),
                'sales_ping_interval_sec' => (int) ($all['sales_ping_interval_sec'] ?? 30),
                'hrm_allow_field_attendance' => (bool) ($all['hrm_allow_field_attendance'] ?? true),
                'hrm_block_mock_gps' => (bool) ($all['hrm_block_mock_gps'] ?? true),
                'core_default_free_time_days' => (int) ($all['core_default_free_time_days'] ?? 7),
            ],
        ]);
    }
}
