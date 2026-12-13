<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cek Email Anda - Genie ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --f: -apple-system, BlinkMacSystemFont, "SF Pro Text", "Plus Jakarta Sans", sans-serif; }
        body { font-family: var(--f); background-color: #0B0B0D; color: #F8FAFC; }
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
            <h1 class="text-2xl sm:text-3xl font-semibold text-white tracking-tight">Cek Email Anda</h1>
            <p class="text-slate-400 text-sm mt-1.5">
                Tautan pemulihan kata sandi telah disiapkan untuk <b class="text-white">{{ $email }}</b>.
            </p>
        </div>

        <div class="bg-[#1C1C1E] p-6 sm:p-8 rounded-2xl border border-white/[0.08] space-y-5">
            <div class="p-4 rounded-xl bg-sky-950/70 border border-sky-500/30 text-xs text-sky-300 leading-relaxed">
                Jika alamat email tersebut terdaftar dan aktif, tautan pemulihan kata sandi (berlaku 30 menit, 1 kali pakai) telah dikirimkan ke kotak masuk Anda.
            </div>

            @if(!app()->isProduction() && !empty($token))
                <a href="{{ route('password.reset', ['token' => $token, 'email' => $email]) }}"
                    class="btn-apple flex items-center justify-center w-full py-3 px-6 bg-[#0284c7] hover:bg-[#0071E3] text-white text-sm font-semibold active:scale-95 transition-colors">
                    Buka Tautan Reset Sandi (Mode Non-Produksi) &rarr;
                </a>
            @endif

            <div class="pt-4 border-t border-white/[0.08] text-center">
                <a href="{{ route('login') }}" class="text-xs text-slate-400 hover:text-white transition-colors">
                    &larr; Kembali ke halaman login
                </a>
            </div>
        </div>
    </div>
</body>
</html>
