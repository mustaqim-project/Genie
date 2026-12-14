<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\LoginOtpMail;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Role sensitif yang mewajibkan Two-Factor Authentication (2FA) saat login pertama kali
     * R-OWN: Pimpinan / Direktur Utama
     * R-FIN: Finance / Bendahara Pengeluaran & Piutang
     * Di lingkungan produksi, R-DIR, R-ADM (System Admin), dan R-HR (HR Manager) juga wajib OTP pertama kali.
     */
    protected const ROLES_REQUIRING_2FA = ['R-OWN', 'R-FIN'];
    protected const ROLES_REQUIRING_2FA_PRODUCTION = ['R-OWN', 'R-FIN', 'R-ADM', 'R-HR', 'R-DOC-SPV', 'R-MGR'];

    /**
     * Tampilkan halaman login utama Genie (Apple HIG Split Layout)
     */
    public function showLoginForm()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        $roles = Role::with('users')->get();

        return view('auth.login', compact('roles'));
    }

    /**
     * Proses autentikasi login dengan proteksi Brute-Force dan routing 2FA
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $throttleKey = Str::lower($credentials['email']) . '|' . $request->ip();

        // 1. Proteksi Brute-Force Lockout (5x salah = kunci 15 menit)
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $minutes = ceil($seconds / 60);

            AuditLog::record('LOCKOUT', 'User', null, null, ['email' => $credentials['email'], 'ip' => $request->ip()]);

            return back()->withErrors([
                'email' => "Akun dikunci sementara karena terlalu banyak percobaan masuk yang salah. Silakan coba lagi dalam {$minutes} menit atau hubungi administrator.",
            ])->onlyInput('email');
        }

        // 2. Verifikasi kredensial terlebih dahulu (hindari enumerasi status akun sebelum cek sandi)
        $user = User::where('email', $credentials['email'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 900); // Kunci selama 900 detik (15 menit)
            $remaining = RateLimiter::remaining($throttleKey, 5);

            AuditLog::record('LOGIN_FAILED', 'User', $user?->id, null, ['email' => $credentials['email'], 'remaining' => $remaining]);

            $msg = $remaining > 0
                ? "Email atau kata sandi tidak cocok. Sisa percobaan: {$remaining} kali sebelum akun dikunci."
                : "Terlalu banyak percobaan. Akun dikunci sementara selama 15 menit.";

            return back()->withErrors(['email' => $msg])->onlyInput('email');
        }

        // 3. Cek apakah akun aktif setelah kata sandi terverifikasi
        if (!$user->is_active) {
            AuditLog::record('LOGIN_BLOCKED', 'User', $user->id, null, ['reason' => 'Account inactive']);
            return back()->withErrors([
                'email' => 'Akun Anda dinonaktifkan oleh Administrator Sistem. Hubungi HR / IT Lead untuk aktivasi.',
            ])->onlyInput('email');
        }

        // Kredensial valid, bersihkan counter throttle
        RateLimiter::clear($throttleKey);

        // 4. Periksa apakah peran pengguna mewajibkan OTP 2FA (cukup pada login pertama kali)
        $userRoleCodes = $user->roles()->pluck('code')->toArray();
        $required2FaRoles = app()->isProduction() ? self::ROLES_REQUIRING_2FA_PRODUCTION : self::ROLES_REQUIRING_2FA;
        $needs2Fa = !$user->hasCompletedFirstLoginOtp()
            && count(array_intersect($required2FaRoles, $userRoleCodes)) > 0;

        if ($needs2Fa) {
            // Generate OTP 6 digit acak yang aman
            $otpCode = (string) random_int(100000, 999999);
            $isStrictOtpEnv = !app()->environment(['local', 'testing']);

            // Pada lingkungan non-local/non-testing (staging/production), kirim kode OTP ke email pengguna
            if ($isStrictOtpEnv) {
                try {
                    Mail::to($user->email)->send(
                        new LoginOtpMail($user, $otpCode, $request->ip(), (string) $request->userAgent())
                    );
                } catch (\Throwable $e) {
                    Log::error('Gagal mengirimkan email OTP 2FA: ' . $e->getMessage(), [
                        'user_id' => $user->id,
                        'email' => $user->email,
                    ]);

                    return back()->withErrors([
                        'email' => 'Gagal mengirimkan kode OTP ke alamat email Anda. Pastikan sistem mail server telah terkonfigurasi atau hubungi Administrator.',
                    ])->onlyInput('email');
                }
            } else {
                Log::info("2FA OTP simulasi untuk {$user->email} (local/testing)");
            }

            Session::put('2fa', [
                'user_id' => $user->id,
                'email' => $user->email,
                'name' => $user->name,
                'role' => $userRoleCodes[0] ?? 'PENGGUNA',
                'code' => $otpCode,
                'demo_code' => $isStrictOtpEnv ? null : '123456', // Demo bypass HANYA untuk local/testing
                'is_production' => $isStrictOtpEnv,
                'attempts' => 0,
                'last_sent_at' => now(),
                'expires_at' => now()->addMinutes(10),
                'remember' => $request->boolean('remember'),
            ]);

            $infoMessage = $isStrictOtpEnv
                ? 'Kode verifikasi 2-Langkah telah dikirimkan ke alamat email ' . $user->email . '. Silakan periksa inbox atau spam.'
                : 'Kode verifikasi 2-Langkah telah disiapkan untuk akun ' . $user->email;

            return redirect()->route('login.otp')->with('info', $infoMessage);
        }

        // 5. Login normal jika bukan role berisiko tinggi
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        session(['auth_monday_cycle' => now()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString()]);

        AuditLog::record('LOGIN_SUCCESS', 'User', $user->id, null, ['auth_type' => 'STANDARD', 'email' => $user->email]);

        $landingRoute = $user->hasPermission('dashboard.view')
            ? route('dashboard')
            : ($user->hasAnyPermission(['hrm.portal', 'hrm.view', 'hrm.manage']) ? route('hrm.portal') : route('todos.index'));

        return redirect()->intended($landingRoute)
            ->with('success', 'Selamat datang kembali di Genie, ' . $user->name);
    }

    /**
     * Tampilkan halaman input OTP 6-Digit (2FA)
     */
    public function showOtpForm()
    {
        $twoFaData = Session::get('2fa');
        if (!$twoFaData) {
            return redirect()->route('login');
        }

        return view('auth.otp', compact('twoFaData'));
    }

    /**
     * Verifikasi kode OTP 6-Digit
     */
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'otp' => 'required|string|size:6',
        ]);

        $twoFaData = Session::get('2fa');
        if (!$twoFaData) {
            return redirect()->route('login')->withErrors(['email' => 'Sesi 2FA Anda telah kedaluwarsa. Silakan masuk kembali.']);
        }

        if (empty($twoFaData['expires_at']) || now()->isAfter(\Carbon\Carbon::parse($twoFaData['expires_at']))) {
            Session::forget('2fa');
            return redirect()->route('login')->withErrors(['otp' => 'Kode OTP 2FA telah kedaluwarsa. Silakan masuk kembali.']);
        }

        // Periksa batas percobaan (maksimal 3x)
        if (($twoFaData['attempts'] ?? 0) >= 3) {
            Session::forget('2fa');
            return redirect()->route('login')->withErrors([
                'email' => 'Kode verifikasi 2FA salah 3 kali. Sesi ditutup demi keamanan.',
            ]);
        }

        $inputOtp = trim((string) $request->input('otp'));
        $isProduction = $twoFaData['is_production'] ?? app()->isProduction();

        // Pada produksi, HANYA kode asli yang dikirim ke email yang valid (demo_code dilarang)
        $validCodes = array_filter([
            (string) ($twoFaData['code'] ?? ''),
            $isProduction ? null : (isset($twoFaData['demo_code']) ? (string) $twoFaData['demo_code'] : null),
        ]);

        $otpMatched = false;
        foreach ($validCodes as $validCode) {
            if (hash_equals($validCode, $inputOtp)) {
                $otpMatched = true;
                break;
            }
        }

        if (!$otpMatched) {
            $twoFaData['attempts'] = ($twoFaData['attempts'] ?? 0) + 1;
            Session::put('2fa', $twoFaData);

            $sisa = 3 - $twoFaData['attempts'];
            if ($sisa <= 0) {
                Session::forget('2fa');
                return redirect()->route('login')->withErrors([
                    'email' => 'Kode verifikasi 2FA salah 3 kali. Sesi ditutup demi keamanan.',
                ]);
            }

            return back()->withErrors([
                'otp' => "Kode verifikasi tidak sesuai. Sisa kesempatan: {$sisa} kali.",
            ]);
        }

        // Sukses verifikasi OTP (login pertama kali selesai; login berikutnya tidak perlu OTP lagi)
        $user = User::find($twoFaData['user_id']);
        if (!$user || !$user->is_active) {
            Session::forget('2fa');
            return redirect()->route('login')->withErrors(['email' => 'Akun tidak valid atau dinonaktifkan.']);
        }

        if (!$user->hasCompletedFirstLoginOtp()) {
            $user->forceFill(['otp_verified_at' => now()])->save();
        }

        Auth::login($user, $twoFaData['remember'] ?? false);
        Session::forget('2fa');
        $request->session()->regenerate();
        session(['auth_monday_cycle' => now()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString()]);

        AuditLog::record('LOGIN_SUCCESS', 'User', $user->id, null, ['auth_type' => '2FA', 'email' => $user->email]);

        $landingRoute = $user->hasPermission('dashboard.view')
            ? route('dashboard')
            : ($user->hasAnyPermission(['hrm.portal', 'hrm.view', 'hrm.manage']) ? route('hrm.portal') : route('todos.index'));

        return redirect()->intended($landingRoute)
            ->with('success', 'Verifikasi 2-Langkah berhasil. Selamat datang, ' . $user->name);
    }

    /**
     * Kirim ulang kode OTP 2FA (Resend OTP)
     */
    public function resendOtp(Request $request)
    {
        $twoFaData = Session::get('2fa');
        if (!$twoFaData) {
            return redirect()->route('login')->withErrors(['email' => 'Sesi 2FA tidak ditemukan. Silakan masuk kembali.']);
        }

        $user = User::find($twoFaData['user_id']);
        if (!$user || !$user->is_active) {
            Session::forget('2fa');
            return redirect()->route('login')->withErrors(['email' => 'Akun tidak ditemukan atau dinonaktifkan.']);
        }

        // Pembatasan Cooldown 60 detik antar pengiriman
        $lastSent = isset($twoFaData['last_sent_at']) ? \Carbon\Carbon::parse($twoFaData['last_sent_at']) : null;
        if ($lastSent && $lastSent->diffInSeconds(now()) < 60) {
            $secondsLeft = 60 - $lastSent->diffInSeconds(now());
            return back()->withErrors(['otp' => "Mohon tunggu {$secondsLeft} detik sebelum meminta pengiriman ulang kode OTP."]);
        }

        // Generate kode baru
        $otpCode = (string) random_int(100000, 999999);
        $isStrictOtpEnv = !app()->environment(['local', 'testing']);

        if ($isStrictOtpEnv) {
            try {
                Mail::to($user->email)->send(
                    new LoginOtpMail($user, $otpCode, $request->ip(), (string) $request->userAgent())
                );
            } catch (\Throwable $e) {
                Log::error('Gagal mengirimkan ulang email OTP 2FA: ' . $e->getMessage());
                return back()->withErrors(['otp' => 'Gagal mengirimkan ulang kode OTP. Periksa konfigurasi email atau hubungi IT Support.']);
            }
        } else {
            Log::info("Resend 2FA OTP simulasi untuk {$user->email} (local/testing)");
        }

        $twoFaData['code'] = $otpCode;
        $twoFaData['last_sent_at'] = now();
        $twoFaData['expires_at'] = now()->addMinutes(10);
        Session::put('2fa', $twoFaData);

        return back()->with('info', 'Kode verifikasi 2FA baru telah dikirimkan ke alamat email ' . $user->email);
    }

    /**
     * Tampilkan formulir lupa password
     */
    public function showForgotPasswordForm()
    {
        return view('auth.forgot-password');
    }

    /**
     * Kirim tautan reset password (token disimpan ter-hash di password_reset_tokens)
     */
    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        $email = strtolower(trim((string) $request->email));
        $user = User::where('email', $email)->first();

        $allowDemoToken = app()->environment(['local', 'testing']);
        $resetToken = null;

        if ($user && $user->is_active) {
            $resetToken = Str::random(48);
            \Illuminate\Support\Facades\DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                [
                    'token' => hash('sha256', $resetToken),
                    'created_at' => now(),
                ]
            );

            $resetUrl = route('password.reset', ['token' => $resetToken, 'email' => $email]);
            try {
                Mail::raw(
                    "Permintaan reset kata sandi GENIE ERP untuk {$email}.\nBuka tautan berikut (berlaku 30 menit):\n{$resetUrl}\n\nJika bukan Anda yang meminta, abaikan email ini.",
                    function ($m) use ($email) {
                        $m->to($email)->subject('Reset Kata Sandi - GENIE ERP');
                    }
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim email reset password: ' . $e->getMessage());
            }
        }

        return view('auth.reset-sent', [
            'email' => $email,
            'token' => $allowDemoToken ? $resetToken : null,
            'userExists' => $allowDemoToken ? (bool) $user : false,
        ]);
    }

    /**
     * Tampilkan formulir ganti password baru (dengan Password Strength Meter)
     */
    public function showResetPasswordForm(Request $request, $token)
    {
        $email = strtolower(trim((string) $request->query('email', '')));
        $record = \Illuminate\Support\Facades\DB::table('password_reset_tokens')->where('email', $email)->first();

        if (
            !$record
            || !hash_equals((string) $record->token, hash('sha256', (string) $token))
            || now()->subMinutes(30)->isAfter(\Carbon\Carbon::parse($record->created_at))
        ) {
            return view('auth.reset-expired');
        }

        return view('auth.reset-password', compact('token', 'email'));
    }

    /**
     * Simpan kata sandi baru dengan 5 aturan keamanan dan cabut seluruh sesi/token lama
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
            'password' => 'required|string|min:10|confirmed',
        ]);

        $email = strtolower(trim((string) $request->email));
        $record = \Illuminate\Support\Facades\DB::table('password_reset_tokens')->where('email', $email)->first();

        if (
            !$record
            || !hash_equals((string) $record->token, hash('sha256', (string) $request->token))
            || now()->subMinutes(30)->isAfter(\Carbon\Carbon::parse($record->created_at))
        ) {
            return view('auth.reset-expired');
        }

        $password = $request->password;

        // 5 Aturan Password Strength GENIE
        $rules = [
            'Panjang minimal 10 karakter' => strlen($password) >= 10,
            'Memuat huruf besar dan huruf kecil' => preg_match('/[A-Z]/', $password) && preg_match('/[a-z]/', $password),
            'Memuat angka' => preg_match('/\d/', $password),
            'Memuat simbol/karakter khusus' => preg_match('/[^A-Za-z0-9]/', $password),
            'Tidak memuat bagian email' => !str_contains(strtolower($password), strtolower(explode('@', $email)[0])),
        ];

        $failed = array_keys(array_filter($rules, fn($passed) => !$passed));
        if (!empty($failed)) {
            return back()->withErrors([
                'password' => 'Kata sandi belum memenuhi kriteria: ' . implode(', ', $failed),
            ]);
        }

        $user = User::where('email', $email)->first();
        if ($user) {
            $user->password = Hash::make($password);
            $user->remember_token = null;
            $user->save();

            // Cabut seluruh token API/MCP & sesi aktif pengguna pasca reset sandi
            \App\Models\McpCredential::where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            AuditLog::record('PASSWORD_RESET', 'User', $user->id, null, ['email' => $email]);
        }

        \Illuminate\Support\Facades\DB::table('password_reset_tokens')->where('email', $email)->delete();

        return redirect()->route('login')
            ->with('success', 'Kata sandi Anda berhasil diperbarui. Silakan masuk menggunakan sandi baru.');
    }

    /**
     * Logout pengguna dari sesi Genie
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('success', 'Anda telah berhasil keluar dari sistem Genie.');
    }

    /**
     * Beralih peran / Quick Login simulasi untuk testing RBAC prototipe
     */
    public function quickLogin(string $roleCode)
    {
        // Blokir akses akun demo selain lingkungan local/testing
        if (!app()->environment(['local', 'testing'])) {
            abort(403, 'Akses cepat akun demo hanya diizinkan pada lingkungan local/testing demi keamanan.');
        }

        $role = Role::where('code', $roleCode)->first();
        if (!$role) {
            return back()->with('error', 'Peran tidak ditemukan.');
        }

        $user = $role->users()->where('is_active', true)->first() ?? $role->users()->first();
        if (!$user) {
            return back()->with('error', 'Belum ada pengguna yang memiliki peran ini.');
        }

        if (!$user->is_active) {
            return back()->with('error', "Pengguna untuk peran [{$role->code}] sedang dinonaktifkan.");
        }

        Auth::login($user);
        request()->session()->regenerate();
        session(['auth_monday_cycle' => now()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString()]);

        return redirect()->route('dashboard')
            ->with('success', "Beralih peran aktif sebagai: [{$role->code}] {$role->name} ({$user->name})");
    }
}
