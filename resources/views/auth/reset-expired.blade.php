<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tautan Tidak Berlaku - Genie ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "Plus Jakarta Sans", sans-serif; background-color: #0B0B0D; color: #F8FAFC; }
        .mk {
            display: grid; place-items: center; width: 36px; height: 36px; border-radius: 10px;
            background: #0284c7;
            color: #fff; font-weight: 700; font-size: 20px;
        }
        .btn-apple { border-radius: 12px; min-height: 44px; }
    </style>
</head>
<body class="h-full min-h-screen flex items-center justify-center p-4 sm:p-6 bg-[#0B0B0D]">
    <div class="max-w-md w-full">
        <div class="text-center mb-8">
            <div class="flex justify-center mb-3"><div class="mk">G</div></div>
            <h1 class="text-2xl sm:text-3xl font-semibold text-white tracking-tight">Tautan Kedaluwarsa</h1>
            <p class="text-slate-400 text-sm mt-1.5">
                Tautan pemulihan sandi sudah tidak berlaku atau sudah pernah digunakan.
            </p>
        </div>

        <div class="bg-[#1C1C1E] p-6 sm:p-8 rounded-2xl border border-white/[0.08] space-y-5">
            <p class="text-xs text-slate-300 leading-relaxed text-center">
                Demi keamanan akun perusahaan, tautan reset hanya berlaku 30 menit. Silakan ajukan tautan baru untuk melanjutkan.
            </p>

            <a href="{{ route('password.request') }}"
                class="btn-apple flex items-center justify-center w-full py-3 px-6 bg-[#0284c7] hover:bg-[#0071E3] text-white text-sm font-semibold active:scale-95 transition-colors">
                Minta Tautan Baru &rarr;
            </a>

            <div class="pt-4 border-t border-white/[0.08] text-center">
                <a href="{{ route('login') }}" class="text-xs text-slate-400 hover:text-white transition-colors">
                    &larr; Kembali ke halaman login
                </a>
            </div>
        </div>
    </div>
</body>
</html>
