@extends('layouts.app')

@section('title', 'Profil & Keamanan Akun')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="Profil & Keamanan Akun"
        subtitle="Kelola data pribadi, kata sandi, dan ringkasan hak akses akun Anda."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Profil & Keamanan Akun']
        ]"
        :badge="$user->is_active ? 'Akun Aktif' : 'Nonaktif'"
        badgeTone="{{ $user->is_active ? 'emerald' : 'rose' }}"
    />

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left Column: User Summary & Permissions -->
        <div class="space-y-6">
            <!-- Profile Summary Surface -->
            <section class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-6 text-center">
                <div class="w-16 h-16 rounded-2xl bg-[#0284c7] dark:bg-[#0A84FF] text-white font-semibold text-xl flex items-center justify-center mx-auto mb-3.5">
                    {{ strtoupper(substr($user->name, 0, 1)) }}
                </div>
                <h2 class="text-lg font-bold text-slate-900 dark:text-white mb-0">{{ $user->name }}</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 font-mono mt-0.5">{{ $user->email }}</p>

                <div class="mt-3.5 flex flex-wrap justify-center gap-1.5">
                    @foreach($user->roles as $role)
                        <span class="px-2.5 py-1 rounded-lg text-[11px] font-semibold font-mono bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38BDF8]">
                            {{ $role->code }} &middot; {{ $role->name }}
                        </span>
                    @endforeach
                </div>

                <dl class="mt-5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08] text-left text-xs divide-y divide-black/[0.04] dark:divide-white/[0.06]">
                    <div class="flex justify-between py-2">
                        <dt class="text-slate-500 dark:text-slate-400">Jabatan</dt>
                        <dd class="font-semibold text-slate-800 dark:text-white">{{ $user->job_title ?? '-' }}</dd>
                    </div>
                    <div class="flex justify-between py-2">
                        <dt class="text-slate-500 dark:text-slate-400">Departemen</dt>
                        <dd class="font-semibold text-slate-800 dark:text-white">{{ $user->department ?? '-' }}</dd>
                    </div>
                    <div class="flex justify-between py-2">
                        <dt class="text-slate-500 dark:text-slate-400">No. Telepon / WA</dt>
                        <dd class="font-semibold text-slate-800 dark:text-white tabular-nums">{{ $user->phone ?? '-' }}</dd>
                    </div>
                    <div class="flex justify-between pt-2">
                        <dt class="text-slate-500 dark:text-slate-400">Terdaftar Sejak</dt>
                        <dd class="font-semibold text-slate-800 dark:text-white tabular-nums">{{ $user->created_at ? $user->created_at->format('d M Y') : '-' }}</dd>
                    </div>
                </dl>
            </section>

            <!-- Permission Summary Surface -->
            <section class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-6">
                <div class="flex items-center justify-between mb-3.5">
                    <h3 class="font-bold text-slate-900 dark:text-white text-sm flex items-center gap-2 mb-0">
                        <i data-lucide="shield-check" class="w-4 h-4 text-[#0284c7]"></i>
                        <span>Hak Akses Terdaftar</span>
                    </h3>
                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 tabular-nums">
                        {{ $user->isSuperAdmin() ? 'Semua Izin' : count($permissions) . ' Izin' }}
                    </span>
                </div>

                @if($user->isSuperAdmin())
                    <div class="p-3 rounded-xl bg-purple-500/10 text-purple-900 dark:text-purple-200 text-xs">
                        <div class="font-bold mb-0.5">Akses SuperAdmin</div>
                        Akun ini memiliki hak akses penuh untuk seluruh modul sistem ERP &amp; CEISA 4.0.
                    </div>
                @else
                    <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] max-h-60 overflow-y-auto pr-1">
                        @forelse($permissions as $perm)
                            <div class="py-2 flex items-center justify-between gap-2 text-xs">
                                <div class="min-w-0">
                                    <div class="font-medium text-slate-800 dark:text-white truncate">{{ $perm->name }}</div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono truncate">{{ $perm->code }}</div>
                                </div>
                                <span class="text-[11px] font-semibold text-[#0284c7] dark:text-[#38BDF8] shrink-0">
                                    {{ $perm->module }}
                                </span>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500 dark:text-slate-400 italic py-2">Belum ada izin khusus yang diberikan.</p>
                        @endforelse
                    </div>
                @endif
            </section>
        </div>

        <!-- Right Column: Edit Forms -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Edit Profile Form -->
            <section class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-6 sm:p-7">
                <h3 class="font-bold text-slate-900 dark:text-white text-base mb-1">Informasi Pribadi</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mb-5">Perbarui nama dan kontak yang dapat dihubungi oleh tim operasional.</p>

                <form action="{{ route('profile.update') }}" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="profile_name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Lengkap</label>
                            <input id="profile_name" type="text" name="name" value="{{ old('name', $user->name) }}" required
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs font-medium focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                        </div>

                        <div>
                            <label for="profile_email" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Alamat Email (Akun)</label>
                            <input id="profile_email" type="email" value="{{ $user->email }}" disabled
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-100 dark:bg-white/5 text-slate-500 dark:text-slate-400 text-xs font-medium cursor-not-allowed">
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 block">Email hanya dapat diubah oleh Administrator Sistem.</span>
                        </div>

                        <div>
                            <label for="profile_phone" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Telepon / WhatsApp</label>
                            <input id="profile_phone" type="text" name="phone" value="{{ old('phone', $user->phone) }}" placeholder="Contoh: 08123456789"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs font-medium focus:ring-2 focus:ring-[#0284c7] focus:outline-none tabular-nums">
                        </div>

                        <div>
                            <label for="profile_job_title" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Jabatan Pekerjaan</label>
                            <input id="profile_job_title" type="text" name="job_title" value="{{ old('job_title', $user->job_title) }}"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs font-medium focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                        </div>
                    </div>

                    <div class="pt-2 flex justify-end">
                        <button type="submit" class="btn-apple-filled">
                            Simpan Perubahan Profil
                        </button>
                    </div>
                </form>
            </section>

            <!-- Change Password Form -->
            <section class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-6 sm:p-7">
                <h3 class="font-bold text-slate-900 dark:text-white text-base mb-1">Keamanan &amp; Ubah Kata Sandi</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mb-5">Gunakan kata sandi yang kuat dan jangan bagikan ke pihak lain.</p>

                <form action="{{ route('profile.password') }}" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="current_password" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Kata Sandi Saat Ini</label>
                        <input id="current_password" type="password" name="current_password" required placeholder="Masukkan kata sandi lama Anda"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs font-medium focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="new_password" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Kata Sandi Baru</label>
                            <input id="new_password" type="password" name="password" required placeholder="Minimal 6 karakter"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs font-medium focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                        </div>

                        <div>
                            <label for="new_password_confirmation" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Ulangi Kata Sandi Baru</label>
                            <input id="new_password_confirmation" type="password" name="password_confirmation" required placeholder="Ketik ulang kata sandi baru"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs font-medium focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                        </div>
                    </div>

                    <div class="pt-2 flex justify-end">
                        <button type="submit" class="btn-apple-filled">
                            Perbarui Kata Sandi
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>
@endsection
