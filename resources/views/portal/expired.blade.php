<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>{{ $title ?? 'Tautan Pelacakan Kedaluwarsa' }} - GENIE ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.475.0/dist/umd/lucide.min.js" integrity="sha384-prOTt12iGU6/k2uoXJ3az4BWS2qoxykgxJb6pjfmRK7MYOMnMe7bWWBMPZqxwVks" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", "Inter", sans-serif;
            background-color: #F2F2F7;
        }
        .dark body {
            background-color: #0E0E10;
        }
    </style>
    <script>
        if (localStorage.getItem('genie-portal-theme') === 'dark' || (!('genie-portal-theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
</head>
<body class="min-h-screen flex items-center justify-center p-4 bg-[#F2F2F7] dark:bg-[#0E0E10]">

    <div class="max-w-md w-full bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.08] dark:border-white/[0.1] p-6 sm:p-8 text-center space-y-5">
        
        <!-- Icon Lock / Clock Warning -->
        <div class="w-14 h-14 rounded-2xl bg-[#FF9500]/12 text-[#FF9500] flex items-center justify-center mx-auto">
            <i data-lucide="shield-alert" class="w-7 h-7" aria-hidden="true"></i>
        </div>

        <div class="space-y-2">
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-[#FF3B30]/10 text-[#FF3B30] dark:text-[#FF453A]">
                Akses Kedaluwarsa
            </span>
            <h1 class="text-[20px] font-bold text-slate-900 dark:text-white tracking-tight">
                {{ $title ?? 'Tautan Pelacakan Telah Kedaluwarsa' }}
            </h1>
            <p class="text-[13px] text-slate-500 dark:text-slate-400 leading-relaxed">
                {{ $message }}
            </p>
        </div>

        @if(isset($expiredAt))
        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/[0.08] text-left text-[12px] font-mono tabular-nums">
            <div class="flex justify-between text-[#FF3B30] dark:text-[#FF453A]">
                <span>Kedaluwarsa Pada:</span>
                <span class="font-semibold">{{ $expiredAt->format('d/m/Y H:i') }} WIB</span>
            </div>
        </div>
        @endif

        <!-- Action: Hubungi Account Manager -->
        @php
            $waNumber = $supportWhatsappNumber ?? \App\Http\Controllers\ClientPortalController::resolveSupportWhatsappNumber();
        @endphp
        <div class="pt-2 space-y-2.5">
            <a href="https://wa.me/{{ $waNumber }}?text={{ urlencode('Halo Tim Agung Trans Solusindo, mohon bantuan untuk menerbitkan link portal pelacakan baru untuk pengapalan kargo kami karena tautan sebelumnya telah kedaluwarsa. Terima kasih.') }}"
               target="_blank"
               class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-[#34C759] hover:bg-[#2EB84F] text-white text-[13px] font-semibold transition-colors" rel="noopener noreferrer">
                <i data-lucide="message-circle" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Minta Tautan Baru via WhatsApp</span>
            </a>

            <div class="text-[11px] text-slate-500 dark:text-slate-400">
                PT Agung Trans Solusindo - Divisi Kepabeanan &amp; Forwarding
            </div>
        </div>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (window.lucide) lucide.createIcons();
        });
    </script>
</body>
</html>
