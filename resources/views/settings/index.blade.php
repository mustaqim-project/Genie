@extends('layouts.app')

@section('title', 'System Settings & User Management')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="{ activeTab: @js((string) request('tab', 'users')), showAddUserModal: false, showAddSocialModal: false }">
    <!-- Header -->
    <x-module-header
        title="Pengaturan Sistem &amp; Pengguna"
        subtitle="Manajemen pengguna, matriks hak akses RBAC, konfigurasi modul bisnis, WABA, serta integrasi CEISA 4.0."
        badge="RBAC Core: Aktif"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'Pengaturan', 'url' => route('dashboard')],
            ['label' => 'Pengaturan Sistem'],
        ]"
    >
        <x-slot name="actions">
            @canany(['setting.user.manage', 'setting.manage'])
                <button type="button" @click="showAddUserModal = true" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] cursor-pointer">
                    <i data-lucide="user-plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    <span>Tambah Pengguna</span>
                </button>
            @endcanany
            <x-action-menu label="Lainnya" size="md" :width="235">
                <a href="{{ route('settings.roles.index') }}" class="action-menu-item">
                    <i data-lucide="shield" class="w-3.5 h-3.5 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                    <span>Roles &amp; Permissions (RBAC)</span>
                </a>
                <a href="{{ route('settings.templates.index') }}" class="action-menu-item">
                    <i data-lucide="file-text" class="w-3.5 h-3.5 text-emerald-600 shrink-0" aria-hidden="true"></i>
                    <span>Template Dokumen &amp; Email</span>
                </a>
                <a href="{{ route('settings.mcp') }}" class="action-menu-item">
                    <i data-lucide="plug-2" class="w-3.5 h-3.5 text-purple-600 shrink-0" aria-hidden="true"></i>
                    <span>MCP &amp; Asisten AI</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    @if ($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-200 text-xs space-y-1">
            <div class="font-bold">Gagal menyimpan perubahan pengaturan:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Navigation Tabs -->
    <div class="bg-black/[0.04] dark:bg-white/[0.06] p-1.5 rounded-2xl flex items-center gap-1 overflow-x-auto text-xs font-medium">
        <button type="button" @click="activeTab = 'users'" :class="activeTab === 'users' ? 'bg-white dark:bg-[#1C1C1E] text-[#0284c7] dark:text-[#38bdf8] font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'" class="min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="users" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
            <span>Manajemen Pengguna ({{ $users->total() }})</span>
        </button>

        <button type="button" @click="activeTab = 'matrix'" :class="activeTab === 'matrix' ? 'bg-white dark:bg-[#1C1C1E] text-[#0284c7] dark:text-[#38bdf8] font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'" class="min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="shield-check" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
            <span>Matriks Hak Akses (12 Peran)</span>
        </button>

        <button type="button" @click="activeTab = 'waba'" :class="activeTab === 'waba' ? 'bg-white dark:bg-[#1C1C1E] text-emerald-700 dark:text-emerald-400 font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'" class="min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="message-circle" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true"></i>
            <span>WhatsApp WABA</span>
        </button>

        <button type="button" @click="activeTab = 'social'" :class="activeTab === 'social' ? 'bg-white dark:bg-[#1C1C1E] text-[#0284c7] dark:text-[#38bdf8] font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'" class="min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="share-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
            <span>Media Sosial</span>
        </button>

        <button type="button" @click="activeTab = 'gateway'" :class="activeTab === 'gateway' ? 'bg-white dark:bg-[#1C1C1E] text-[#0284c7] dark:text-[#38bdf8] font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'" class="min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="server-cog" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
            <span>Gateway CEISA 4.0</span>
        </button>

        <button type="button" @click="activeTab = 'security'" :class="activeTab === 'security' ? 'bg-white dark:bg-[#1C1C1E] text-amber-700 dark:text-amber-400 font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'" class="min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="clock" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true"></i>
            <span>Kebijakan Sesi</span>
        </button>

        <button type="button" @click="activeTab = 'parameters'" :class="activeTab === 'parameters' ? 'bg-white dark:bg-[#1C1C1E] text-[#0284c7] dark:text-[#38bdf8] font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'" class="min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="sliders" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
            <span>Parameter Sistem</span>
        </button>

        <button type="button" @click="activeTab = 'mom_config'" :class="activeTab === 'mom_config' ? 'bg-white dark:bg-[#1C1C1E] text-emerald-700 dark:text-emerald-400 font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'" class="min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="archive" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true"></i>
            <span>Standar Operasional &amp; Retensi 10 Tahun</span>
        </button>

        <button type="button" @click="activeTab = 'feature_modules'" :class="activeTab === 'feature_modules' ? 'bg-white dark:bg-[#1C1C1E] text-indigo-700 dark:text-indigo-400 font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'" class="min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl transition-colors whitespace-nowrap flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="layout-grid" class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true"></i>
            <span>Pengaturan Modul &amp; Fitur</span>
        </button>
    </div>

    <!-- TAB 1: MANAJEMEN PENGGUNA -->
    <div x-show="activeTab === 'users'" class="space-y-4">
        <!-- Summary Strip -->
        <div class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-[#1C1C1E] px-4 py-3 rounded-2xl border border-black/[0.06] dark:border-white/[0.08]">
            <div class="flex items-center space-x-3 text-xs text-slate-600 dark:text-slate-300 tabular-nums">
                <span>Total: <strong class="text-slate-900 dark:text-white">{{ $users->total() }} Pengguna</strong></span>
                <span class="text-slate-300 dark:text-slate-600">/</span>
                <span class="text-emerald-700 dark:text-emerald-400 font-semibold">{{ $users->where('is_active', true)->count() }} Aktif</span>
            </div>
            <span class="text-[11px] text-slate-500 dark:text-slate-400">Ubah peran langsung atau kelola status dari menu aksi</span>
        </div>

        <!-- Users Table -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="table-responsive">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="py-3.5 px-4">Pengguna</th>
                            <th class="py-3.5 px-4">Jabatan &amp; Departemen</th>
                            <th class="py-3.5 px-4">Kontak / WA</th>
                            <th class="py-3.5 px-4">Peran (RBAC)</th>
                            <th class="py-3.5 px-4 text-center">Status</th>
                            <th class="py-3.5 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @foreach($users as $u)
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.02] transition-colors {{ !$u->is_active ? 'bg-slate-50/50 dark:bg-white/[0.01] opacity-75' : '' }}">
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center space-x-3">
                                        <div class="w-8 h-8 rounded-xl bg-slate-800 dark:bg-white/15 text-white font-bold text-xs flex items-center justify-center shrink-0">
                                            {{ substr($u->name, 0, 1) }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-slate-900 dark:text-white flex items-center space-x-1.5">
                                                <span>{{ $u->name }}</span>
                                                @if($u->id === auth()->id())
                                                    <span class="px-1.5 py-0.5 rounded text-[11px] font-bold bg-sky-100 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300">Anda</span>
                                                @endif
                                            </div>
                                            <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">{{ $u->email }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-medium text-slate-800 dark:text-slate-200">{{ $u->job_title ?? '-' }}</div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $u->department ?? '-' }}</div>
                                </td>
                                <td class="py-3.5 px-4 font-mono text-slate-600 dark:text-slate-300">
                                    {{ $u->phone ?? '-' }}
                                </td>
                                <td class="py-3.5 px-4">
                                    @canany(['setting.role.manage', 'setting.manage'])
                                        <form action="{{ route('setting.user-role', $u->id) }}" method="POST" class="flex items-center space-x-1.5">
                                            @csrf
                                            <select name="role_id" aria-label="Pilih peran untuk {{ $u->name }}" onchange="this.form.submit()" class="px-2.5 py-1.5 text-xs rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-semibold font-mono text-slate-700 dark:text-slate-200 focus:ring-1 focus:ring-[#0284c7]">
                                                @foreach($roles as $r)
                                                    <option value="{{ $r->id }}" {{ $u->hasRole($r->code) ? 'selected' : '' }}>
                                                        [{{ $r->code }}] {{ $r->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @else
                                        <div class="flex flex-wrap gap-1">
                                            @foreach($u->roles as $ur)
                                                <span class="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-white/10 font-mono text-[11px] font-semibold text-slate-700 dark:text-slate-200">[{{ $ur->code }}] {{ $ur->name }}</span>
                                            @endforeach
                                        </div>
                                    @endcanany
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    @if($u->is_active)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60">
                                            Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800/60">
                                            Nonaktif
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    @php
                                        $canQuickLogin = app()->environment(['local', 'testing']) && \Illuminate\Support\Facades\Route::has('quick-login') && $u->roles->isNotEmpty() && $u->is_active;
                                        $canManageUsers = auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['setting.user.manage', 'setting.manage']);
                                    @endphp
                                    @if($canQuickLogin || ($canManageUsers && $u->id !== auth()->id()))
                                        <x-action-menu size="sm" :width="195" title="Opsi Pengguna">
                                            @if($canQuickLogin)
                                                <a href="{{ route('quick-login', $u->roles->first()->code) }}" class="action-menu-item">
                                                    <i data-lucide="log-in" class="w-3.5 h-3.5 text-sky-600 shrink-0" aria-hidden="true"></i>
                                                    <span>Simulasi Login</span>
                                                </a>
                                            @endif
                                            @if($canManageUsers && $u->id !== auth()->id())
                                                <form action="{{ route('setting.users.toggle-status', $u->id) }}" method="POST">
                                                    @csrf
                                                    <button type="submit" class="action-menu-item">
                                                        <i data-lucide="{{ $u->is_active ? 'user-x' : 'user-check' }}" class="w-3.5 h-3.5 {{ $u->is_active ? 'text-amber-600' : 'text-emerald-600' }} shrink-0" aria-hidden="true"></i>
                                                        <span>{{ $u->is_active ? 'Nonaktifkan Akun' : 'Aktifkan Akun' }}</span>
                                                    </button>
                                                </form>
                                                <div class="action-menu-divider"></div>
                                                <form action="{{ route('setting.users.destroy', $u->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Apakah Anda yakin ingin menghapus pengguna {{ $u->name }}?', { isDanger: true, confirmText: 'Ya, Hapus' });">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="action-menu-item-danger">
                                                        <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                                        <span>Hapus Pengguna</span>
                                                    </button>
                                                </form>
                                            @endif
                                        </x-action-menu>
                                    @else
                                        <span class="text-[11px] text-slate-400 dark:text-slate-500">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.08] bg-slate-50/50 dark:bg-white/[0.02]">
                {{ $users->links() }}
            </div>
        </div>
    </div>

    <!-- TAB 2: MATRIKS HAK AKSES PER PERAN -->
    <div x-show="activeTab === 'matrix'" class="space-y-6">
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Matriks Hak Akses Dinamis (12 Peran Resmi)</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Atur izin per modul untuk masing-masing peran. Perubahan langsung tersimpan ke basis data RBAC.</p>
                </div>
            </div>

            <!-- Role Accordions / Tabs (Single Reactive Matrix to Prevent 12x DOM Duplication) -->
            @php
                $rolesMatrix = $roles->map(function ($r) {
                    return [
                        'id' => $r->id,
                        'code' => $r->code,
                        'name' => $r->name,
                        'description' => $r->description,
                        'action' => route('setting.roles.permissions', $r->id),
                        'is_superadmin' => in_array($r->code, ['R-ADM', 'R-OWN'], true),
                        'permIds' => $r->permissions->pluck('id')->values()->all(),
                    ];
                })->values()->all();
            @endphp
            <div class="space-y-4" x-data="{
                selectedRole: 'R-DOC',
                roles: {{ \Illuminate\Support\Js::from($rolesMatrix) }},
                get currentRole() {
                    return this.roles.find(r => r.code === this.selectedRole) || this.roles[0] || { id: '', code: '', name: '', description: '', action: '', is_superadmin: false, permIds: [] };
                },
                togglePerm(id) {
                    const r = this.currentRole;
                    const idx = r.permIds.indexOf(id);
                    if (idx >= 0) r.permIds.splice(idx, 1);
                    else r.permIds.push(id);
                }
            }">
                <!-- Role Selector Badges -->
                <div class="flex flex-wrap gap-2 pb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
                    @foreach($roles as $role)
                        <button type="button" @click="selectedRole = '{{ $role->code }}'" :class="selectedRole === '{{ $role->code }}' ? 'bg-slate-900 dark:bg-[#0284c7] text-white border-transparent' : 'bg-slate-50 dark:bg-white/[0.05] text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-white/10 hover:bg-slate-100 dark:hover:bg-white/10'" class="px-3 py-1.5 rounded-xl text-xs font-bold font-mono transition-colors cursor-pointer">
                            [{{ $role->code }}] {{ $role->name }}
                        </button>
                    @endforeach
                </div>

                <!-- Single Reactive Form Driven by Selected Role -->
                <div class="pt-2">
                    <div class="p-4 rounded-2xl bg-sky-50/70 dark:bg-sky-950/30 border border-sky-200/70 dark:border-sky-800/50 mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <div class="font-bold text-sm text-sky-950 dark:text-sky-100">Peran: [<span x-text="currentRole.code"></span>] <span x-text="currentRole.name"></span></div>
                            <div class="text-xs text-sky-800 dark:text-sky-300 mt-0.5" x-text="currentRole.description"></div>
                        </div>
                        <div class="text-xs font-mono font-bold text-sky-900 dark:text-sky-200 tabular-nums">
                            <span x-text="currentRole.permIds.length"></span> Izin Aktif Saat Ini
                        </div>
                    </div>

                    <div x-show="currentRole.is_superadmin" x-cloak class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/50 text-amber-800 dark:text-amber-300 text-xs mb-6">
                        <strong>Catatan SuperAdmin:</strong> Peran <span x-text="currentRole.name"></span> secara otomatis memiliki akses penuh ke seluruh modul sesuai kebijakan otorisasi dan standar keamanan sistem.
                    </div>

                    <form :action="currentRole.action" method="POST">
                        @csrf
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            @foreach($permissions as $moduleName => $perms)
                                <div class="p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] bg-slate-50/50 dark:bg-white/[0.02]">
                                    <div class="font-bold text-xs text-slate-900 dark:text-white border-b border-black/[0.06] dark:border-white/[0.08] pb-2 mb-3 flex items-center justify-between">
                                        <span>{{ $moduleName }}</span>
                                        <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">{{ count($perms) }} izin</span>
                                    </div>
                                    <div class="space-y-2">
                                        @foreach($perms as $perm)
                                            <label class="flex items-start space-x-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer hover:text-slate-900 dark:hover:text-white">
                                                <input type="checkbox" name="permissions[]" value="{{ $perm->id }}"
                                                    :checked="currentRole.permIds.includes({{ \Illuminate\Support\Js::from($perm->id) }})"
                                                    @change="togglePerm({{ \Illuminate\Support\Js::from($perm->id) }})"
                                                    class="mt-0.5 rounded border-slate-300 text-[#0284c7] focus:ring-[#0284c7]">
                                                <div>
                                                    <div class="font-semibold">{{ $perm->name }}</div>
                                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">{{ $perm->code }}</div>
                                                </div>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        @canany(['setting.role.manage', 'setting.manage'])
                            <div class="mt-6 pt-4 border-t border-black/[0.06] dark:border-white/[0.08] flex justify-end">
                                <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] px-5 text-xs cursor-pointer">
                                    Simpan Perubahan Matriks Izin [<span x-text="currentRole.code"></span>]
                                </button>
                            </div>
                        @endcanany
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: GATEWAY & AUDIT LOGS -->
    <div x-show="activeTab === 'gateway'" class="space-y-6">
        <!-- Tarik & Sinkronisasi Data CEISA 4.0 ke Sistem Genie -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08]">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-5 pb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Tarik &amp; Sinkronkan Data dari CEISA 4.0 ke Sistem Genie</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Tarik status terbaru, respon DJBC (SPPB/NPE/Billing), dan data PIB/PEB berdasarkan Nomor Aju ke database Genie, atau sinkronkan seluruh dokumen aktif sekaligus.</p>
                </div>
                @canany(['setting.system.configure', 'ceisa.config', 'setting.manage'])
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <form action="{{ route('config.sync-all-active') }}" method="POST">
                            @csrf
                            <button type="submit" class="btn-apple-gray min-h-[44px] sm:min-h-[38px] text-xs flex items-center space-x-1.5 cursor-pointer">
                                <i data-lucide="refresh-cw" class="w-4 h-4 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                                <span>Tarik Dokumen Aktif</span>
                            </button>
                        </form>
                        <form action="{{ route('config.sync-all') }}" method="POST">
                            @csrf
                            <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] text-xs flex items-center space-x-1.5 cursor-pointer">
                                <i data-lucide="cloud-download" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                                <span>Tarik Semua (Dokumen + Kurs + HS Code)</span>
                            </button>
                        </form>
                    </div>
                @endcanany
            </div>

            @canany(['setting.system.configure', 'ceisa.config', 'setting.manage'])
                <form action="{{ route('config.sync-document') }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                @csrf
                <div class="md:col-span-6">
                    <label for="setting_sync_nomor_aju" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Nomor Aju (26 Digit) <span class="text-red-500">*</span></label>
                    <input type="text" id="setting_sync_nomor_aju" name="nomor_aju" required maxlength="30" placeholder="Contoh: 00002001055520261112000001"
                           class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 focus:ring-2 focus:ring-[#0284c7]/20 focus:border-[#0284c7] text-sm font-mono bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div class="md:col-span-3 flex items-center pb-2.5">
                    <label class="inline-flex items-center space-x-2 cursor-pointer">
                        <input type="checkbox" name="auto_create_shipment" value="1" checked class="w-4 h-4 text-[#0284c7] rounded border-slate-300 focus:ring-[#0284c7]">
                        <span class="text-xs font-medium text-slate-700 dark:text-slate-300">Buat/tautkan Shipment otomatis</span>
                    </label>
                </div>
                <div class="md:col-span-3">
                    <button type="submit" class="w-full btn-apple-filled min-h-[44px] sm:min-h-[38px] text-xs cursor-pointer">
                        Tarik Data CEISA Sekarang
                    </button>
                </div>
            </form>
            @endcanany
        </div>

        <!-- Gateway Configuration Form (Saved to Database, Independent from .env) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08]">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 pb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <div class="flex items-center space-x-2">
                        <span class="w-2.5 h-2.5 rounded-full {{ ($config['api']['mock_mode'] ?? true) ? 'bg-amber-500' : 'bg-emerald-500' }}"></span>
                        <h2 class="text-base font-bold text-slate-900 dark:text-white">Konfigurasi Gateway CEISA 4.0 &amp; Profil Entitas DJBC</h2>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Seluruh pengaturan tersimpan aman di basis data (<code class="font-mono text-slate-700 dark:text-slate-200 bg-slate-100 dark:bg-white/10 px-1 py-0.5 rounded">system_settings</code>) tanpa bergantung pada file <code class="font-mono text-slate-700 dark:text-slate-200 bg-slate-100 dark:bg-white/10 px-1 py-0.5 rounded">.env</code>. Anda dapat mengganti ke Live Production kapan saja.</p>
                </div>
                @canany(['setting.system.configure', 'ceisa.config', 'setting.manage'])
                    <div class="flex items-center space-x-2 shrink-0">
                        <form action="{{ route('config.test-auth') }}" method="POST">
                            @csrf
                            <button type="submit" class="btn-apple-gray min-h-[44px] sm:min-h-[38px] text-xs flex items-center space-x-1.5 cursor-pointer">
                                <i data-lucide="zap" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true"></i>
                                <span>Uji Koneksi Token OAuth CEISA</span>
                            </button>
                        </form>
                    </div>
                @endcanany
            </div>

            <form action="{{ route('setting.ceisa.update') }}" method="POST" class="space-y-6">
                @csrf

                <!-- 1. Pemilihan Mode Lingkungan (Segmented Switcher) -->
                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08]" x-data="{ currentMode: @js(in_array(old('ceisa_mode'), ['sandbox', 'production'], true) ? old('ceisa_mode') : (($config['api']['mock_mode'] ?? true) ? 'sandbox' : 'production')) }">
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 tracking-normal mb-2">Mode Lingkungan Gateway CEISA 4.0</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                        <label class="p-3.5 rounded-xl border-2 transition-colors flex items-start space-x-3 cursor-pointer"
                               :class="currentMode === 'sandbox' ? 'border-amber-500 bg-white dark:bg-[#1C1C1E]' : 'border-slate-200 dark:border-white/10 bg-slate-100/60 dark:bg-white/[0.02] opacity-75 hover:opacity-100'">
                            <input type="radio" name="ceisa_mode" value="sandbox" x-model="currentMode" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                            <div>
                                <span class="font-bold text-amber-700 dark:text-amber-400 flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500 inline-block shrink-0"></span>
                                    <span>Mode Sandbox / Simulator DJBC</span>
                                </span>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed block mt-0.5">
                                    Simulasi lokal terstandar format DJBC. Dokumen PIB/PEB diuji tanpa memotong kuota atau mengirim data transaksi sungguhan ke Bea Cukai.
                                </span>
                            </div>
                        </label>

                        <label class="p-3.5 rounded-xl border-2 transition-colors flex items-start space-x-3 cursor-pointer"
                               :class="currentMode === 'production' ? 'border-emerald-500 bg-white dark:bg-[#1C1C1E]' : 'border-slate-200 dark:border-white/10 bg-slate-100/60 dark:bg-white/[0.02] opacity-75 hover:opacity-100'">
                            <input type="radio" name="ceisa_mode" value="production" x-model="currentMode" class="mt-0.5 text-emerald-600 focus:ring-emerald-500">
                            <div>
                                <span class="font-bold text-emerald-700 dark:text-emerald-400 flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 inline-block shrink-0"></span>
                                    <span>Mode Live Production (Gateway DJBC Asli)</span>
                                </span>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed block mt-0.5">
                                    Koneksi langsung ke server Open API Bea Cukai. Menggunakan API Key resmi dan menerbitkan respon sah (Billing MPN, SPPB, NPE).
                                </span>
                            </div>
                        </label>
                    </div>

                    <!-- Proteksi Read-Only / Tarik Data Saja -->
                    <label class="mt-3 p-3.5 rounded-xl border border-sky-200 dark:border-sky-800/50 bg-sky-50/70 dark:bg-sky-950/30 flex items-start space-x-3 cursor-pointer">
                        <input type="checkbox" name="ceisa_read_only" value="1"
                               {{ old('ceisa_read_only', ($settings['ceisa_read_only'] ?? config('ceisa.api.read_only', true))) ? 'checked' : '' }}
                               class="mt-0.5 w-4 h-4 text-[#0284c7] rounded border-slate-300 focus:ring-[#0284c7]">
                        <div class="text-xs">
                            <span class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                                <i data-lucide="lock" class="w-3.5 h-3.5 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                                <span>Mode Tarik Data Saja (Read-Only - Jangan Kirim Data ke CEISA)</span>
                            </span>
                            <span class="text-[11px] text-slate-600 dark:text-slate-300 block mt-0.5">
                                Jika aktif, Genie memblokir seluruh pengiriman/submit dokumen (<code class="font-mono bg-white dark:bg-[#1C1C1E] px-1 rounded">POST /document</code>) ke server CEISA dan hanya mengizinkan penarikan data (<code class="font-mono bg-white dark:bg-[#1C1C1E] px-1 rounded">GET /status</code>, <code class="font-mono bg-white dark:bg-[#1C1C1E] px-1 rounded">/kurs</code>, <code class="font-mono bg-white dark:bg-[#1C1C1E] px-1 rounded">/tarif-hs</code>).
                            </span>
                        </div>
                    </label>
                </div>

                <!-- 2. Kredensial Gateway Host to Host (H2H) -->
                <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.08] space-y-4">
                    <div class="flex items-center space-x-2 pb-1">
                        <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/60 text-[#0284c7] dark:text-[#38bdf8] flex items-center justify-center text-xs font-bold">1</span>
                        <h3 class="font-bold text-xs text-slate-900 dark:text-white tracking-normal">Kredensial Gateway Host to Host (H2H)</h3>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs font-mono">
                        <div>
                            <label for="gw_ceisa_api_key" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">API Key Header (<code class="text-[#0284c7] dark:text-[#38bdf8]">beacukai-api-key</code>)</label>
                            <input id="gw_ceisa_api_key" type="password" name="ceisa_api_key"
                                   value="" autocomplete="new-password"
                                   placeholder="{{ !empty($secretStatus['ceisa_api_key']) ? '•••••••• (Sudah tersimpan - kosongkan jika tidak diubah)' : 'Masukkan API Key CEISA 4.0' }}"
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-bold text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="gw_ceisa_app_id" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">Application ID *</label>
                            <input id="gw_ceisa_app_id" type="text" name="ceisa_application_id" 
                                   value="{{ old('ceisa_application_id', $settings['ceisa_application_id'] ?? config('ceisa.api.application_id')) }}" 
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-bold text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label for="gw_ceisa_wa" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor WhatsApp Notifikasi DJBC</label>
                            <input id="gw_ceisa_wa" type="text" name="ceisa_whatsapp_no" 
                                   value="{{ old('ceisa_whatsapp_no', $settings['ceisa_whatsapp_no'] ?? config('ceisa.api.whatsapp_no')) }}" 
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs font-mono pt-2">
                        <div>
                            <label for="gw_ceisa_user" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">Username Akun API DJBC *</label>
                            <input id="gw_ceisa_user" type="text" name="ceisa_username" 
                                   value="{{ old('ceisa_username', $settings['ceisa_username'] ?? config('ceisa.api.username')) }}" 
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label for="gw_ceisa_pass" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">Password Akun API DJBC</label>
                            <input id="gw_ceisa_pass" type="password" name="ceisa_password"
                                   value="" autocomplete="new-password"
                                   placeholder="{{ !empty($secretStatus['ceisa_password']) ? '•••••••• (Sudah tersimpan - kosongkan jika tidak diubah)' : 'Masukkan password akun DJBC' }}"
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs font-mono pt-2 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <div>
                            <label for="gw_ceisa_base_url" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">Base URL Gateway DJBC *</label>
                            <input id="gw_ceisa_base_url" type="url" name="ceisa_base_url" 
                                   value="{{ old('ceisa_base_url', $settings['ceisa_base_url'] ?? config('ceisa.api.base_url')) }}" 
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label for="gw_ceisa_auth_url" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">Auth URL Login (OAuth) *</label>
                            <input id="gw_ceisa_auth_url" type="url" name="ceisa_auth_url" 
                                   value="{{ old('ceisa_auth_url', $settings['ceisa_auth_url'] ?? config('ceisa.api.auth_url')) }}" 
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label for="gw_ceisa_refresh_url" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">Refresh Token URL</label>
                            <input id="gw_ceisa_refresh_url" type="url" name="ceisa_refresh_token_url" 
                                   value="{{ old('ceisa_refresh_token_url', $settings['ceisa_refresh_token_url'] ?? config('ceisa.api.refresh_token_url')) }}" 
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                        </div>
                    </div>
                </div>

                <!-- 3. Profil Entitas Perusahaan Terdaftar DJBC -->
                <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.08] space-y-4">
                    <div class="flex items-center space-x-2 pb-1">
                        <span class="w-6 h-6 rounded-lg bg-indigo-100 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 flex items-center justify-center text-xs font-bold">2</span>
                        <h3 class="font-bold text-xs text-slate-900 dark:text-white tracking-normal">Profil Entitas Perusahaan Terdaftar DJBC</h3>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs font-mono">
                        <div>
                            <label for="gw_company_name" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Perusahaan (Sesuai NIB) *</label>
                            <input id="gw_company_name" type="text" name="company_name" 
                                   value="{{ old('company_name', $settings['company_name'] ?? config('ceisa.company.name')) }}" 
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-bold text-slate-900 dark:text-white font-sans focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label for="gw_company_nib" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">NIB (Nomor Induk Berusaha) *</label>
                            <input id="gw_company_nib" type="text" name="company_nib" 
                                   value="{{ old('company_nib', $settings['company_nib'] ?? config('ceisa.company.nib')) }}" 
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label for="gw_company_npwp" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">NPWP 15/16 Digit *</label>
                            <input id="gw_company_npwp" type="text" name="company_npwp" 
                                   value="{{ old('company_npwp', $settings['company_npwp'] ?? config('ceisa.company.npwp')) }}" 
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs font-mono pt-2">
                        <div>
                            <label for="gw_company_kantor" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">Kantor Pabean Default *</label>
                            <select id="gw_company_kantor" name="company_kode_kantor" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-sans font-semibold text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                                @foreach($kantorList as $code => $name)
                                    <option value="{{ $code }}" {{ (old('company_kode_kantor', $settings['company_kode_kantor'] ?? config('ceisa.company.default_kode_kantor')) === $code) ? 'selected' : '' }}>
                                        {{ $code }} - {{ $name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="gw_company_id_perusahaan" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">ID Unik Perusahaan (6 Digit Nomor Aju) *</label>
                            <input id="gw_company_id_perusahaan" type="text" name="company_id_perusahaan" 
                                   value="{{ old('company_id_perusahaan', $settings['company_id_perusahaan'] ?? config('ceisa.company.id_perusahaan')) }}" 
                                   maxlength="6"
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label for="gw_company_address" class="block font-sans font-semibold text-slate-700 dark:text-slate-300 mb-1">Alamat Kantor / Domisili *</label>
                            <input id="gw_company_address" type="text" name="company_address" 
                                   value="{{ old('company_address', $settings['company_address'] ?? config('ceisa.company.address')) }}" 
                                   class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-sans text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                    </div>
                </div>

                <!-- 4. Parameter Server & Webhook DJBC -->
                <div class="p-5 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] bg-slate-50/70 dark:bg-white/[0.02] space-y-4">
                    <div class="flex items-center space-x-2 border-b border-black/[0.06] dark:border-white/[0.08] pb-2">
                        <span class="w-6 h-6 rounded-lg bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 flex items-center justify-center text-xs font-bold">3</span>
                        <h3 class="font-bold text-xs text-slate-900 dark:text-white tracking-normal">Integrasi Server &amp; Webhook DJBC</h3>
                    </div>

                    @php
                        $hasWebhookSecret = !empty($secretStatus['ceisa_webhook_secret']);
                        $callbackBaseUrl = url('/api/v1/ceisa/webhook');
                        $callbackDisplayUrl = $hasWebhookSecret ? $callbackBaseUrl . '?token=<WEBHOOK_SECRET>' : $callbackBaseUrl;
                    @endphp

                    <div>
                        <label for="ceisa_webhook_secret" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Token Keamanan Callback Webhook (Opsional)</label>
                        <input type="password" id="ceisa_webhook_secret" name="ceisa_webhook_secret"
                               value="" autocomplete="new-password"
                               placeholder="{{ $hasWebhookSecret ? '•••••••• (Sudah tersimpan - kosongkan jika tidak diubah)' : 'Isi secret key baru agar endpoint hanya menerima request valid' }}"
                               class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 focus:ring-2 focus:ring-[#0284c7]/20 focus:border-[#0284c7] text-sm font-mono bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Jika diisi, sistem CEISA harus mengirimkan token ini via header <code class="font-mono bg-slate-100 dark:bg-white/10 px-1 rounded">X-CEISA-Webhook-Secret</code>, header <code class="font-mono bg-slate-100 dark:bg-white/10 px-1 rounded">X-Webhook-Token</code>, atau query parameter <code class="font-mono bg-slate-100 dark:bg-white/10 px-1 rounded">?token=...</code>.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] text-xs font-mono">
                        <div class="p-3.5">
                            <span class="text-slate-500 dark:text-slate-400 block font-sans text-[11px] mb-1 font-semibold">IP Public Server (Untuk Form Whitelist DJBC):</span>
                            <span class="font-bold text-slate-900 dark:text-white text-sm block">{{ config('ceisa.whitelist_ip') ?: (request()->server('SERVER_ADDR') ?: 'Konfigurasikan CEISA_WHITELIST_IP di server') }}</span>
                            <p class="text-[11px] font-sans text-slate-500 dark:text-slate-400 mt-1">Masukkan IP statis VPS/server produksi Anda ke kolom whitelist portal DJBC.</p>
                        </div>

                        <div class="p-3.5" x-data="{ copied: false }">
                            <span class="text-slate-500 dark:text-slate-400 block font-sans text-[11px] mb-1 font-semibold">Webhook URL Callback DJBC (Real-Time, POST JSON):</span>
                            <div class="flex items-center space-x-2">
                                <span class="font-bold text-[#0284c7] dark:text-[#38bdf8] text-xs truncate select-all">{{ $callbackDisplayUrl }}</span>
                                <button type="button" @click="navigator.clipboard.writeText('{{ $callbackBaseUrl }}'); copied = true; setTimeout(() => copied = false, 2000)" 
                                        class="px-2 py-1 rounded bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 text-slate-700 dark:text-slate-200 text-[11px] font-bold font-sans cursor-pointer shrink-0">
                                    <span x-text="copied ? '✓ Tersalin' : 'Salin Base URL'">Salin Base URL</span>
                                </button>
                            </div>
                            <p class="text-[11px] font-sans text-slate-500 dark:text-slate-400 mt-1">Gunakan URL callback ini pada portal CEISA 4.0 untuk menerima notifikasi status/SPPB/NPE otomatis{{ $hasWebhookSecret ? ' (sertakan header/token rahasia).' : '.' }}</p>
                        </div>
                    </div>
                </div>

                <!-- Submit Button -->
                @canany(['setting.system.configure', 'ceisa.config', 'setting.manage'])
                    <div class="flex items-center justify-end space-x-3 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] px-6 text-xs flex items-center space-x-2 cursor-pointer">
                            <i data-lucide="check" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                            <span>Simpan Seluruh Pengaturan ke Database</span>
                        </button>
                    </div>
                @endcanany
            </form>
        </div>

        <!-- Audit Logs Table -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
                <h2 class="font-bold text-xs text-slate-800 dark:text-white tracking-normal">
                    Log Audit Interaksi Gateway CEISA Terbaru
                </h2>
                <span class="text-xs text-slate-500 dark:text-slate-400">10 Log Terakhir</span>
            </div>
            <div class="table-responsive">
                <table class="w-full text-left text-xs font-mono">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="py-3 px-4">Waktu</th>
                            <th class="py-3 px-4">Endpoint</th>
                            <th class="py-3 px-4">Method</th>
                            <th class="py-3 px-4">Status HTTP</th>
                            <th class="py-3 px-4">Durasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($logs as $log)
                            <tr class="hover:bg-slate-50/50 dark:hover:bg-white/[0.02]">
                                <td class="py-3 px-4 text-slate-500 dark:text-slate-400 tabular-nums">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                                <td class="py-3 px-4 text-slate-800 dark:text-slate-200">{{ $log->endpoint }}</td>
                                <td class="py-3 px-4 font-bold text-slate-600 dark:text-slate-300">{{ $log->method }}</td>
                                <td class="py-3 px-4">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold tabular-nums {{ $log->response_status >= 200 && $log->response_status < 300 ? 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300' : 'bg-rose-100 dark:bg-rose-950/50 text-rose-800 dark:text-rose-300' }}">
                                        {{ $log->response_status }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-slate-500 dark:text-slate-400 tabular-nums">{{ $log->execution_time_ms ?? 120 }} ms</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-slate-500 dark:text-slate-400 italic font-sans">Belum ada riwayat log audit API.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 4: WHATSAPP WABA GATEWAY -->
    <div x-show="activeTab === 'waba'" class="space-y-6" x-cloak>
        <!-- Status Card Meta Cloud API -->
        <div class="bg-[#1C1C1E] border border-white/10 rounded-2xl p-5 sm:p-6 text-white relative overflow-hidden">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6 relative z-10">
                <div class="flex items-start sm:items-center space-x-4">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500/15 border border-emerald-400/25 flex items-center justify-center text-emerald-400 shrink-0">
                        <i data-lucide="message-circle" class="w-7 h-7" aria-hidden="true"></i>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 mr-1.5"></span>
                                Meta Official Cloud API v20.0
                            </span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-blue-500/20 text-blue-300 border border-blue-400/30">
                                Single-System Forwarder ERP
                            </span>
                        </div>
                        <h2 class="text-xl font-bold mt-1.5 flex items-center space-x-2">
                            <span>{{ $waSetting->verified_name ?? 'PT AGUNG TRANS LOGISTICS' }}</span>
                            <i data-lucide="badge-check" class="w-5 h-5 text-emerald-400 shrink-0" aria-hidden="true"></i>
                        </h2>
                        <p class="text-xs text-slate-300 font-mono mt-0.5">
                            Nomor Resmi: {{ $waSetting->display_phone_number ?? '+62 812-9000-8888' }} <span class="text-white/40 mx-1">/</span> WABA ID: {{ $waSetting->waba_id ?? '104928374829103' }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <div class="bg-white/10 px-3.5 py-2 rounded-2xl border border-white/10 text-right">
                        <div class="text-[11px] text-slate-300 tracking-normal font-semibold">Tier Pengiriman</div>
                        <div class="text-xs font-bold text-white font-mono">{{ $waSetting->messaging_limit_tier ?? 'TIER_10K' }} (10.000/hari)</div>
                    </div>
                    <div class="bg-white/10 px-3.5 py-2 rounded-2xl border border-white/10 text-right">
                        <div class="text-[11px] text-slate-300 tracking-normal font-semibold">Quality Rating</div>
                        <div class="text-xs font-bold text-emerald-400 flex items-center justify-end space-x-1">
                            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                            <span>{{ $waSetting->quality_rating ?? 'GREEN (Sangat Baik)' }}</span>
                        </div>
                    </div>
                    <a href="{{ route('whatsapp.index') }}" class="min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl bg-white text-slate-900 font-bold text-xs hover:bg-slate-100 transition-colors flex items-center space-x-1.5">
                        <span>Buka WhatsApp Cockpit</span>
                        <i data-lucide="arrow-right" class="w-4 h-4" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- Form Konfigurasi Kredensial Meta & Trigger Otomasi -->
        <form action="{{ route('setting.whatsapp.update') }}" method="POST" class="space-y-6">
            @csrf
            
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6">
                <div class="flex items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/[0.08] mb-6">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Kredensial Meta Business &amp; WhatsApp Cloud API</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Konfigurasi API token sistem permanen dari Meta Developer Console.</p>
                    </div>
                    <span class="text-[11px] font-mono text-slate-500 dark:text-slate-300 bg-slate-100 dark:bg-white/10 px-2.5 py-1 rounded-lg">Graph API v20.0</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label for="wa_verified_name" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Nama Bisnis Terverifikasi (Verified Name)</label>
                        <input id="wa_verified_name" type="text" name="verified_name" value="{{ old('verified_name', $waSetting->verified_name) }}" required
                            class="w-full min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Nama resmi bercentang hijau yang muncul di layar WhatsApp klien.</p>
                    </div>

                    <div>
                        <label for="wa_display_phone" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Nomor Telepon Pengirim (Display Number)</label>
                        <input id="wa_display_phone" type="text" name="display_phone_number" value="{{ old('display_phone_number', $waSetting->display_phone_number) }}" required
                            class="w-full min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Format internasional dengan kode negara (contoh: +62 812-9000-8888).</p>
                    </div>

                    <div>
                        <label for="wa_waba_id" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">WhatsApp Business Account ID (WABA ID)</label>
                        <input id="wa_waba_id" type="text" name="waba_id" value="{{ old('waba_id', $waSetting->waba_id) }}" required
                            class="w-full min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">ID akun WABA di Meta Business Suite Manager.</p>
                    </div>

                    <div>
                        <label for="wa_phone_number_id" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Phone Number ID (Meta Graph API)</label>
                        <input id="wa_phone_number_id" type="text" name="phone_number_id" value="{{ old('phone_number_id', $waSetting->phone_number_id) }}" required
                            class="w-full min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Identifier unik nomor pengirim di dashboard Developer Meta.</p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="wa_access_token" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Permanent System User Access Token</label>
                        <input id="wa_access_token" type="password" name="access_token" value="" autocomplete="new-password"
                            placeholder="{{ !empty($secretStatus['wa_access_token']) ? '•••••••• (Token tersimpan aman - kosongkan jika tidak ingin mengubah)' : 'EAABw...' }}"
                            class="w-full min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Kosongkan jika tidak ingin mengubah access token permanen Meta yang sudah tersimpan aman.</p>
                    </div>

                    <div>
                        <label for="wa_webhook_url" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Webhook Callback URL</label>
                        <input id="wa_webhook_url" type="text" readonly value="{{ url('/api/v1/webhook/whatsapp') }}"
                            class="w-full min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-white/[0.04] text-xs font-mono text-slate-700 dark:text-slate-300 focus:outline-none select-all">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Salin URL ini ke konfigurasi Webhook Meta Cloud API untuk menerima status pesan masuk &amp; centang biru.</p>
                    </div>

                    <div>
                        <label for="wa_verify_token" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Webhook Verify Token</label>
                        <input id="wa_verify_token" type="password" name="webhook_verify_token" value="" autocomplete="new-password"
                            placeholder="{{ !empty($secretStatus['wa_webhook_verify_token']) ? '•••••••• (Verify token tersimpan - kosongkan jika tidak diubah)' : 'Masukkan token rahasia verify webhook' }}"
                            class="w-full min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Token rahasia verifikasi webhook antara server GENIE dan Meta. Kosongkan jika tidak ingin mengubah.</p>
                    </div>
                </div>
            </div>

            <!-- Trigger Otomasi Notifikasi Kargo & Logistik -->
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-4 border-b border-black/[0.06] dark:border-white/[0.08] mb-5">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Trigger Otomasi Notifikasi Kargo &amp; Kepabeanan</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Sistem akan secara otomatis mengirimkan pesan resmi WhatsApp WABA ke klien saat event logistik berikut tercapai.</p>
                    </div>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-xs font-bold">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 mr-1.5"></span>
                        Event Listener Active
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <label class="flex items-start space-x-3.5 p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors cursor-pointer {{ $waSetting->auto_send_sppb ? 'bg-emerald-50/30 dark:bg-emerald-950/20 border-emerald-200 dark:border-emerald-800/50' : '' }}">
                        <input type="checkbox" name="auto_send_sppb" value="1" {{ $waSetting->auto_send_sppb ? 'checked' : '' }}
                            class="mt-1 w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500">
                        <div>
                            <div class="font-bold text-xs text-slate-900 dark:text-white">Kirim Otomatis SPPB (Jalur Hijau Bea Cukai)</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                                Notifikasi instan ke importir saat respon CEISA 4.0 menerbitkan Surat Persetujuan Pengeluaran Barang beserta nomor pendaftaran pabean.
                            </div>
                        </div>
                    </label>

                    <label class="flex items-start space-x-3.5 p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors cursor-pointer {{ $waSetting->auto_send_npe ? 'bg-emerald-50/30 dark:bg-emerald-950/20 border-emerald-200 dark:border-emerald-800/50' : '' }}">
                        <input type="checkbox" name="auto_send_npe" value="1" {{ $waSetting->auto_send_npe ? 'checked' : '' }}
                            class="mt-1 w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500">
                        <div>
                            <div class="font-bold text-xs text-slate-900 dark:text-white">Kirim Otomatis NPE (Nota Pelayanan Ekspor)</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                                Notifikasi instan ke eksportir begitu dokumen NPE terbit untuk kepastian pemuatan kontainer (stuffing) ke kapal/pesawat.
                            </div>
                        </div>
                    </label>

                    <label class="flex items-start space-x-3.5 p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors cursor-pointer {{ $waSetting->auto_send_do ? 'bg-emerald-50/30 dark:bg-emerald-950/20 border-emerald-200 dark:border-emerald-800/50' : '' }}">
                        <input type="checkbox" name="auto_send_do" value="1" {{ $waSetting->auto_send_do ? 'checked' : '' }}
                            class="mt-1 w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500">
                        <div>
                            <div class="font-bold text-xs text-slate-900 dark:text-white">Kirim Otomatis Delivery Order (DO) Release</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                                Notifikasi ke pihak consignee &amp; armada trucking bahwa Delivery Order pelayaran telah ditebus dan kontainer siap ditarik dari depo/TPS.
                            </div>
                        </div>
                    </label>

                    <label class="flex items-start space-x-3.5 p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors cursor-pointer {{ $waSetting->auto_send_billing ? 'bg-emerald-50/30 dark:bg-emerald-950/20 border-emerald-200 dark:border-emerald-800/50' : '' }}">
                        <input type="checkbox" name="auto_send_billing" value="1" {{ $waSetting->auto_send_billing ? 'checked' : '' }}
                            class="mt-1 w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500">
                        <div>
                            <div class="font-bold text-xs text-slate-900 dark:text-white">Kirim Otomatis Invoice Billing &amp; Kwitansi</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                                Kirim ringkasan invoice, link pembayaran/rekening resmi, dan dokumen tagihan saat invoice pengiriman disahkan bagian finance.
                            </div>
                        </div>
                    </label>
                </div>

                <div class="pt-5 mt-5 border-t border-black/[0.06] dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Template pesan resmi yang dikirimkan mengacu pada template yang disetujui Meta di menu WhatsApp WABA.</p>
                    @canany(['setting.system.configure', 'setting.manage'])
                        <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] px-5 text-xs flex items-center space-x-2 cursor-pointer shrink-0">
                            <i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>
                            <span>Simpan Konfigurasi WhatsApp WABA</span>
                        </button>
                    @endcanany
                </div>
            </div>
        </form>
    </div>

    <!-- TAB 5: KONEKSI MEDIA SOSIAL RESMI -->
    <div x-show="activeTab === 'social'" class="space-y-6" x-cloak>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-[#1C1C1E] p-5 sm:p-6 rounded-2xl border border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white">Koneksi Akun Media Sosial Resmi Perusahaan</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Kelola saluran media sosial resmi PT Agung Trans Solusindo untuk publikasi konten kargo dan integrasi pesan masuk.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <a href="{{ route('social-media.index') }}" class="btn-apple-gray min-h-[44px] sm:min-h-[38px] text-xs flex items-center space-x-1.5">
                    <span>Buka Komposer &amp; Feed</span>
                    <i data-lucide="arrow-right" class="w-4 h-4" aria-hidden="true"></i>
                </a>
                @canany(['setting.system.configure', 'setting.manage'])
                    <button type="button" @click="showAddSocialModal = true" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] text-xs flex items-center space-x-1.5 cursor-pointer">
                        <i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i>
                        <span>Hubungkan Saluran Baru</span>
                    </button>
                @endcanany
            </div>
        </div>

        <!-- Grid Saluran Terhubung -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            @forelse($socialAccounts as $acc)
                @php
                    $isLinked = $acc->status === 'active';
                    $platformColors = [
                        'linkedin' => ['bg' => 'bg-sky-50 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800/50'],
                        'instagram' => ['bg' => 'bg-pink-50 dark:bg-pink-950/50 text-pink-700 dark:text-pink-300 border-pink-200 dark:border-pink-800/50'],
                        'facebook' => ['bg' => 'bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-300 border-blue-200 dark:border-blue-800/50'],
                        'tiktok' => ['bg' => 'bg-slate-900 text-white border-slate-800'],
                        'youtube' => ['bg' => 'bg-red-50 dark:bg-red-950/50 text-red-700 dark:text-red-300 border-red-200 dark:border-red-800/50'],
                    ];
                    $theme = $platformColors[$acc->platform] ?? ['bg' => 'bg-slate-50 dark:bg-white/10 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-white/10'];
                @endphp
                <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 flex flex-col justify-between hover:border-[#0284c7]/30 transition-colors">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-xl text-[11px] font-bold tracking-normal border {{ $theme['bg'] }}">
                                {{ $acc->platform }}
                            </span>
                            @if($isLinked)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1.5"></span>
                                    Terhubung
                                </span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">
                                    Terputus
                                </span>
                            @endif
                        </div>

                        <div class="font-bold text-slate-900 dark:text-white text-sm truncate">{{ $acc->account_name }}</div>
                        <div class="text-xs text-slate-500 dark:text-slate-400 font-mono mt-0.5">@<span>{{ $acc->username }}</span></div>

                        <div class="grid grid-cols-2 gap-2 mt-4 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                            <div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">Pengikut / Audiens</div>
                                <div class="text-xs font-bold text-slate-800 dark:text-white font-mono tabular-nums">{{ number_format($acc->followers_count) }}</div>
                            </div>
                            <div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">Sinkronisasi</div>
                                <div class="text-[11px] font-bold text-slate-700 dark:text-slate-200">{{ $acc->updated_at ? $acc->updated_at->diffForHumans() : 'Hari ini' }}</div>
                            </div>
                        </div>
                    </div>

                    @canany(['setting.system.configure', 'setting.manage'])
                    <div class="pt-4 mt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        @if($isLinked)
                            <form action="{{ route('setting.social.disconnect', $acc->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Apakah Anda yakin ingin memutuskan integrasi akun ini?');">
                                @csrf
                                <button type="submit" class="w-full min-h-[44px] sm:min-h-[36px] py-2 rounded-xl border border-rose-200 dark:border-rose-800/50 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/30 font-bold text-xs transition-colors cursor-pointer">
                                    Putuskan Koneksi
                                </button>
                            </form>
                        @else
                            <button type="button" @click="showAddSocialModal = true" class="w-full btn-apple-gray min-h-[44px] sm:min-h-[36px] font-bold text-xs cursor-pointer">
                                Hubungkan Kembali
                            </button>
                        @endif
                    </div>
                    @endcanany
                </div>
            @empty
                <div class="col-span-4 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-8 text-center">
                    <p class="text-xs text-slate-500 dark:text-slate-400 italic">Belum ada akun media sosial yang terhubung.</p>
                </div>
            @endforelse
        </div>

        <!-- Panduan API Meta & LinkedIn -->
        <div class="bg-sky-50/70 dark:bg-sky-950/25 rounded-2xl border-l-4 border-[#0284c7] border-y border-r border-black/[0.06] dark:border-white/[0.08] p-5">
            <h4 class="text-xs font-bold text-sky-950 dark:text-sky-200 flex items-center space-x-2">
                <i data-lucide="info" class="w-4 h-4 text-[#0284c7] dark:text-[#38bdf8]" aria-hidden="true"></i>
                <span>Panduan Integrasi Multi-Channel Media Sosial</span>
            </h4>
            <p class="text-xs text-sky-900 dark:text-sky-300 mt-1 leading-relaxed">
                Untuk penyiaran posting otomatis ke Instagram Business &amp; Facebook Pages, pastikan Halaman Facebook resmi telah tertaut ke Meta Business Manager yang sama dengan WhatsApp Cloud API. Konten yang diterbitkan dari menu Media Sosial akan otomatis disinkronkan ke feed resmi tanpa memotong kuota pihak ketiga.
            </p>
        </div>
    </div>

    <!-- TAB 6: KEBIJAKAN SESI & KEAMANAN SISTEM (RESET SENIN) -->
    <div x-show="activeTab === 'security'" class="space-y-6" x-cloak>
        <!-- Policy Banner Card -->
        <div class="bg-[#1C1C1E] border border-white/10 rounded-2xl p-5 sm:p-6 text-white relative overflow-hidden">
            <div class="relative z-10">
                <div class="flex items-center space-x-2 text-xs font-mono text-amber-400 font-semibold mb-2">
                    <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                    <span>Kebijakan Keamanan Sesi 7 Hari</span>
                </div>
                <h3 class="text-xl sm:text-2xl font-semibold tracking-tight">
                    Reset Sesi Otomatis 1x Seminggu (Setiap Hari Senin)
                </h3>
                <p class="text-xs sm:text-sm text-slate-300 mt-2 max-w-3xl leading-relaxed">
                    Sesi pengguna diatur bertahan selama <strong>7 hari penuh</strong> agar aktivitas operasional forwarder tidak terputus di tengah hari. Setiap hari Senin pukul 00:00:00 WIB, sistem secara otomatis me-reset seluruh sesi aktif untuk mewajibkan re-autentikasi berkala demi standar audit kepabeanan.
                </p>

                <div class="mt-5 flex flex-wrap items-center gap-3 text-xs font-mono">
                    <div class="px-3.5 py-1.5 rounded-xl bg-white/10 border border-white/10">
                        <span class="text-slate-300">Siklus Aktif:</span>
                        <strong class="text-white ml-1">Senin, {{ now()->startOfWeek(\Carbon\Carbon::MONDAY)->translatedFormat('d F Y') }}</strong>
                    </div>
                    <div class="px-3.5 py-1.5 rounded-xl bg-amber-500/20 border border-amber-500/30 text-amber-300">
                        <span class="text-amber-200">Reset Berikutnya:</span>
                        <strong class="text-white ml-1">Senin, {{ now()->endOfWeek(\Carbon\Carbon::SUNDAY)->addDay()->translatedFormat('d F Y') }} (00:00 WIB)</strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- Session Policy Form (Saved to Database, Independent from .env) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08]">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 pb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Parameter Masa Berlaku &amp; Reset Sesi</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Konfigurasi runtime disimpan langsung ke basis data tanpa mengubah berkas .env.</p>
                </div>
            </div>

            <form action="{{ route('setting.session.update') }}" method="POST" class="space-y-6">
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Opsi Reset Hari Senin -->
                    <div>
                        <label for="sec_monday_reset" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-2">Reset Rutin Mingguan Hari Senin</label>
                        <select id="sec_monday_reset" name="session_weekly_monday_reset" class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none">
                            <option value="1" {{ ($settings['session_weekly_monday_reset'] ?? true) ? 'selected' : '' }}>
                                Aktif (Reset otomatis setiap 1x dalam 7 hari pada hari Senin)
                            </option>
                            <option value="0" {{ !($settings['session_weekly_monday_reset'] ?? true) ? 'selected' : '' }}>
                                Nonaktif (Sesi tidak di-reset mingguan)
                            </option>
                        </select>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1.5 leading-relaxed">
                            Jika aktif, sesi login pengguna akan di-invalidate saat melewati hari Senin, mewajibkan login ulang 1x per minggu.
                        </p>
                    </div>

                    <!-- Masa Berlaku Sesi (Hari) -->
                    <div>
                        <label for="sec_lifetime_days" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-2">Masa Berlaku Idle Sesi Maksimal</label>
                        <div class="relative">
                            <input id="sec_lifetime_days" type="number" step="any" name="session_lifetime_days" min="1" max="30" 
                                value="{{ $settings['session_lifetime_days'] ?? 7 }}" required
                                class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono tabular-nums focus:ring-2 focus:ring-amber-500 focus:outline-none">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs text-slate-500 dark:text-slate-400 pointer-events-none">Hari</span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1.5 leading-relaxed">
                            Default: <strong>7 hari (10.080 menit)</strong>. Sesi tetap terjaga aktif selama hari kerja tanpa terputus mendadak.
                        </p>
                    </div>
                </div>

                @canany(['setting.system.configure', 'setting.manage'])
                    <div class="pt-4 flex items-center justify-end border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] px-5 text-xs cursor-pointer">
                            Simpan Kebijakan Sesi ke Database
                        </button>
                    </div>
                @endcanany
            </form>
        </div>

        <!-- Emergency Force Reset Sessions -->
        @canany(['setting.system.configure', 'setting.manage'])
        <div class="bg-rose-50/70 dark:bg-rose-950/25 rounded-2xl p-5 sm:p-6 border border-rose-200/80 dark:border-rose-900/50 flex flex-col sm:flex-row sm:items-center justify-between gap-6">
            <div>
                <h4 class="text-sm font-bold text-rose-900 dark:text-rose-200 flex items-center gap-2">
                    <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-600 dark:text-rose-400" aria-hidden="true"></i>
                    <span>Tindakan Darurat: Reset Sesi Semua Pengguna</span>
                </h4>
                <p class="text-xs text-rose-800 dark:text-rose-300 mt-1.5 leading-relaxed max-w-2xl">
                    Paksa keluar (logout) seluruh pengguna aktif di seluruh cabang dan perangkat saat ini juga. Gunakan fitur ini jika terjadi investigasi keamanan atau perubahan izin akses masif.
                </p>
            </div>

            <form action="{{ route('setting.session.force-reset') }}" method="POST" onsubmit="return confirmSweetAlert(event, 'PERINGATAN: Seluruh pengguna yang sedang login akan dipaksa logout seketika. Lanjutkan?', { isDanger: true, confirmText: 'Ya, Reset Semua Sesi' });">
                @csrf
                <button type="submit" class="btn-apple-danger min-h-[44px] sm:min-h-[38px] px-4 text-xs whitespace-nowrap cursor-pointer">
                    Force Reset Semua Sesi
                </button>
            </form>
        </div>
        @endcanany
    </div>

    <!-- MODAL TAMBAH PENGGUNA BARU -->
    <div x-show="showAddUserModal" @keydown.escape.window="showAddUserModal = false" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Tambah Akun Pengguna Baru">
        <div @click="showAddUserModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full app-modal-dialog p-5 sm:p-8 shadow-2xl border border-slate-200 dark:border-white/10 max-h-[92vh] overflow-y-auto pb-24 sm:pb-8">
            <div class="flex items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/10 mb-6">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Akun Pengguna Baru</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Daftarkan akun staf dan pilih peran RBAC yang berwenang.</p>
                </div>
                <button type="button" @click="showAddUserModal = false" class="p-2 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Pengguna">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>

            <form action="{{ route('setting.users.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="add_user_name" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Lengkap</label>
                    <input id="add_user_name" type="text" name="name" required placeholder="Contoh: Rian Hidayat"
                        class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="add_user_email" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Email Resmi</label>
                        <input id="add_user_email" type="email" name="email" required placeholder="nama@agungtrans.co.id"
                            class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                    <div>
                        <label for="add_user_phone" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">No. HP / WA</label>
                        <input id="add_user_phone" type="text" name="phone" placeholder="08123456789"
                            class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="add_user_job_title" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Jabatan</label>
                        <input id="add_user_job_title" type="text" name="job_title" placeholder="Contoh: Staff Dokumen"
                            class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                    <div>
                        <label for="add_user_department" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Departemen</label>
                        <input id="add_user_department" type="text" name="department" placeholder="Customs & Documentation"
                            class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                </div>

                <div>
                    <label for="add_user_role_id" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Peran Awal (RBAC)</label>
                    <select id="add_user_role_id" name="role_id" required class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 text-xs font-medium focus:ring-2 focus:ring-[#0284c7] focus:outline-none bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        @foreach($roles as $r)
                            <option value="{{ $r->id }}">[{{ $r->code }}] {{ $r->name }} - {{ $r->description }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="add_user_password" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Kata Sandi Awal</label>
                    <input id="add_user_password" type="password" name="password" required placeholder="Minimal 6 karakter"
                        class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>

                <div class="pt-4 flex items-center justify-end space-x-3 border-t border-black/[0.06] dark:border-white/10">
                    <button type="button" @click="showAddUserModal = false" class="btn-apple-gray min-h-[44px] sm:min-h-[38px] px-4 text-xs cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] px-5 text-xs cursor-pointer">
                        Simpan Pengguna
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL HUBUNGKAN AKUN MEDIA SOSIAL -->
    <div x-show="showAddSocialModal" @keydown.escape.window="showAddSocialModal = false" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Hubungkan Saluran Media Sosial">
        <div @click="showAddSocialModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full app-modal-dialog p-5 sm:p-8 shadow-2xl border border-slate-200 dark:border-white/10 max-h-[92vh] overflow-y-auto pb-24 sm:pb-8">
            <div class="flex items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/10 mb-6">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Hubungkan Saluran Media Sosial</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Tautkan akun resmi perusahaan ke sistem GENIE.</p>
                </div>
                <button type="button" @click="showAddSocialModal = false" class="p-2 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Media Sosial">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>

            <form action="{{ route('setting.social.connect') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="add_social_platform" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Platform Media Sosial</label>
                    <select id="add_social_platform" name="platform" required class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 text-xs font-medium focus:ring-2 focus:ring-[#0284c7] focus:outline-none bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        <option value="linkedin">LinkedIn Company Page</option>
                        <option value="instagram">Instagram Professional / Creator</option>
                        <option value="facebook">Facebook Business Page</option>
                        <option value="tiktok">TikTok for Business</option>
                        <option value="youtube">YouTube Channel</option>
                    </select>
                </div>

                <div>
                    <label for="add_social_name" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Profil / Akun Resmi</label>
                    <input id="add_social_name" type="text" name="account_name" required placeholder="Contoh: PT Agung Trans Solusindo Indonesia"
                        class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>

                <div>
                    <label for="add_social_username" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Username / Handle (@)</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 font-mono text-xs">@</span>
                        <input id="add_social_username" type="text" name="username" required placeholder="agungtrans.id"
                            class="w-full min-h-[44px] sm:min-h-[38px] pl-8 pr-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                </div>

                <div class="pt-4 flex items-center justify-end space-x-3 border-t border-black/[0.06] dark:border-white/10">
                    <button type="button" @click="showAddSocialModal = false" class="btn-apple-gray min-h-[44px] sm:min-h-[38px] px-4 text-xs cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] px-5 text-xs cursor-pointer">
                        Hubungkan Akun
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- TAB 7: PARAMETER SISTEM TERPUSAT -->
    <div x-show="activeTab === 'parameters'" class="space-y-6" x-cloak x-data="{ paramSearch: '', paramGroupFilter: 'ALL' }">
        <div class="bg-[#1C1C1E] border border-white/10 rounded-2xl p-5 sm:p-6 text-white flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="max-w-2xl">
                <div class="inline-flex items-center space-x-2 px-3 py-1 rounded-full bg-sky-500/15 border border-sky-400/30 text-sky-300 text-xs font-semibold mb-3">
                    <span class="w-2 h-2 rounded-full bg-sky-400"></span>
                    <span>Konfigurasi Dinamis Basis Data</span>
                </div>
                <h3 class="text-lg sm:text-xl font-bold tracking-tight text-white mb-2">Parameterisasi Basis Data Terpusat</h3>
                <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                    Seluruh 11 parameter inti <code class="bg-slate-800 px-1.5 py-0.5 rounded text-sky-300 font-mono text-xs">SystemSettingSeeder</code> (simulasi CEISA 4.0, saldo awal akuntansi, ambang demurrage, PPh 21 &amp; PTKP, estimasi biaya, Meta WABA, profil perusahaan, dan template surat DO) serta parameter tambahan tersimpan di <code class="bg-slate-800 px-1.5 py-0.5 rounded text-sky-300 font-mono text-xs">system_settings</code> dan dapat disunting langsung dari form terstruktur atau mode JSON.
                </p>
            </div>
            <div class="flex flex-col sm:flex-row gap-2 w-full lg:w-auto lg:min-w-[340px]">
                <input type="text" x-model="paramSearch" placeholder="Cari key atau nama parameter..." aria-label="Cari parameter sistem" class="w-full px-3.5 py-2.5 rounded-xl bg-white/10 border border-white/15 text-white placeholder-slate-400 text-xs focus:outline-none focus:ring-2 focus:ring-sky-400">
                <select x-model="paramGroupFilter" aria-label="Filter grup parameter" class="px-3 py-2.5 rounded-xl bg-white/10 border border-white/15 text-white text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-sky-400">
                    <option value="ALL" class="text-slate-900">Semua Grup</option>
                    @foreach($parameterGroups->keys() as $grpKey)
                        <option value="{{ $grpKey }}" class="text-slate-900">{{ strtoupper($grpKey) }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="space-y-5">
            @forelse($parameterGroups as $groupName => $groupItems)
                <div x-show="paramGroupFilter === 'ALL' || paramGroupFilter === '{{ $groupName }}'" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6">
                    <div class="flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] pb-3.5 mb-4">
                        <div class="flex items-center space-x-2">
                            <span class="px-2.5 py-1 rounded-lg text-xs font-bold tracking-normal bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800/40">
                                Grup: {{ strtoupper($groupName) }}
                            </span>
                            <span class="text-xs text-slate-500 dark:text-slate-400 tabular-nums">({{ $groupItems->count() }} Parameter)</span>
                        </div>
                    </div>

                    <div class="space-y-4">
                        @foreach($groupItems as $item)
                            @php
                                $paramKey = $item['key'];
                                $isCatalog = !empty($item['is_catalog']);
                                $isLockedBySuperadmin = !empty($item['superadmin_only']) && !auth()->user()?->isSuperAdmin();
                                $paramFieldId = 'param_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $item['group'] . '_' . $paramKey);
                                $val = $item['value'];
                                $jsonEditable = is_array($val)
                                    ? array_filter($val, fn ($v, $k) => !str_starts_with((string) $k, '_has_'), ARRAY_FILTER_USE_BOTH)
                                    : $val;
                                $searchHaystack = strtolower($paramKey . ' ' . $item['title'] . ' ' . $item['description'] . ' ' . $item['group']);
                            @endphp
                            <div
                                x-show="!paramSearch.trim() || {{ \Illuminate\Support\Js::from($searchHaystack) }}.includes(paramSearch.trim().toLowerCase())"
                                x-data="{ mode: '{{ $isCatalog ? 'form' : 'json' }}' }"
                                class="p-4 sm:p-5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] hover:border-sky-400 dark:hover:border-sky-500/40 transition-colors"
                            >
                                <form action="{{ route('setting.parameters.update') }}" method="POST" class="space-y-4">
                                    @csrf
                                    <input type="hidden" name="redirect_tab" value="parameters">
                                    <input type="hidden" name="group" value="{{ $item['group'] }}">
                                    <input type="hidden" name="key" value="{{ $paramKey }}">
                                    <input type="hidden" name="description" value="{{ $item['description'] }}">
                                    <input type="hidden" name="input_mode" :value="mode">

                                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 border-b border-black/[0.06] dark:border-white/[0.06] pb-3">
                                        <div class="space-y-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-xs sm:text-sm font-bold text-slate-900 dark:text-white">{{ $item['title'] }}</span>
                                                <code class="px-2 py-0.5 rounded bg-slate-200/70 dark:bg-white/10 font-mono text-[11px] font-semibold text-slate-700 dark:text-slate-300">{{ $paramKey }}</code>
                                                @if(!empty($item['exists_in_db']))
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800/50">Tersimpan DB</span>
                                                @else
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/50">Default Seeder</span>
                                                @endif
                                                @if(!empty($item['superadmin_only']))
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-800/50">Khusus SuperAdmin</span>
                                                @endif
                                            </div>
                                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $item['description'] ?? 'Tidak ada deskripsi' }}</p>
                                        </div>
                                        <div class="flex items-center gap-2 shrink-0">
                                            @if($isCatalog)
                                                <button type="button" @click="mode = (mode === 'form' ? 'json' : 'form')" class="min-h-[38px] px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200 text-xs font-semibold hover:bg-slate-100 dark:hover:bg-white/10 transition-colors cursor-pointer">
                                                    <span x-text="mode === 'form' ? 'Mode JSON' : 'Mode Form'">Mode JSON</span>
                                                </button>
                                            @endif
                                            @canany(['setting.system.configure', 'setting.manage'])
                                                @if(!$isLockedBySuperadmin)
                                                    <button type="submit" class="btn-apple-filled !min-h-[38px] !px-3.5 !text-xs shrink-0 cursor-pointer">
                                                        Simpan Perubahan
                                                    </button>
                                                @endif
                                            @endcanany
                                        </div>
                                    </div>

                                    @if($isLockedBySuperadmin)
                                        <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/50 text-xs text-amber-800 dark:text-amber-200">
                                            Parameter integrasi &amp; keamanan ini hanya dapat diubah oleh akun <strong>SuperAdmin / Pimpinan</strong>.
                                        </div>
                                    @endif

                                    @if($isCatalog)
                                        <div x-show="mode === 'form'" class="grid grid-cols-1 md:grid-cols-2 gap-3.5 text-xs">
                                            @foreach($item['fields'] as $field)
                                                @php
                                                    $fName = $field['name'];
                                                    $fType = $field['type'] ?? 'text';
                                                    $fId = $paramFieldId . '_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $fName);
                                                    $fVal = is_array($val) ? ($val[$fName] ?? null) : null;
                                                    $colSpanClass = !empty($field['full']) ? 'md:col-span-2' : '';
                                                @endphp
                                                <div class="{{ $colSpanClass }}">
                                                    @if($fType === 'bool')
                                                        <input type="hidden" name="fields[{{ $fName }}]" value="0" :disabled="mode !== 'form'">
                                                        <label for="{{ $fId }}" class="flex items-center gap-2.5 p-2.5 rounded-xl bg-white dark:bg-[#2C2C2E] border border-slate-200 dark:border-white/15 cursor-pointer">
                                                            <input id="{{ $fId }}" type="checkbox" name="fields[{{ $fName }}]" value="1" {{ !empty($fVal) ? 'checked' : '' }} :disabled="mode !== 'form'" class="rounded text-[#0284c7] focus:ring-[#0284c7]">
                                                            <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $field['label'] }}</span>
                                                        </label>
                                                    @elseif($fType === 'pph21_brackets')
                                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1.5">{{ $field['label'] }}</span>
                                                        @php $brackets = is_array($fVal) ? $fVal : []; @endphp
                                                        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                                                            <table class="w-full text-left text-xs">
                                                                <thead class="bg-slate-100/80 dark:bg-white/[0.04] text-slate-600 dark:text-slate-300 text-[11px]">
                                                                    <tr>
                                                                        <th class="px-3 py-2">Lapisan</th>
                                                                        <th class="px-3 py-2">Batas Atas PKP Tahunan (IDR — kosong = Tak Terhingga)</th>
                                                                        <th class="px-3 py-2">Tarif Desimal (mis. 0.05 = 5%)</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody class="divide-y divide-slate-200/70 dark:divide-white/10">
                                                                    @foreach($brackets as $idx => $br)
                                                                        <tr>
                                                                            <td class="px-3 py-2 font-semibold text-slate-700 dark:text-slate-200 whitespace-nowrap">Lapisan {{ $idx + 1 }}</td>
                                                                            <td class="px-3 py-2">
                                                                                <input type="number" step="1" min="0" name="fields[brackets][{{ $idx }}][max]" value="{{ $br['max'] ?? '' }}" placeholder="Tak terhingga (null)" aria-label="Batas atas PKP lapisan {{ $idx + 1 }}" :disabled="mode !== 'form'" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-mono tabular-nums">
                                                                            </td>
                                                                            <td class="px-3 py-2">
                                                                                <input type="number" step="0.001" min="0" max="1" name="fields[brackets][{{ $idx }}][rate]" value="{{ $br['rate'] ?? 0 }}" aria-label="Tarif pajak lapisan {{ $idx + 1 }}" :disabled="mode !== 'form'" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-mono tabular-nums">
                                                                            </td>
                                                                        </tr>
                                                                    @endforeach
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    @elseif($fType === 'textarea' || $fType === 'lines')
                                                        <label for="{{ $fId }}" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">{{ $field['label'] }}</label>
                                                        @php
                                                            $areaText = $fType === 'lines'
                                                                ? implode("\n", is_array($fVal) ? $fVal : [])
                                                                : (string) ($fVal ?? '');
                                                        @endphp
                                                        <textarea id="{{ $fId }}" name="fields[{{ $fName }}]" rows="{{ $fType === 'lines' ? 4 : 3 }}" :disabled="mode !== 'form'" class="w-full text-xs rounded-xl border border-slate-200 dark:border-white/15 focus:border-[#0284c7] focus:ring-2 focus:ring-[#0284c7]/20 focus:outline-none bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white p-2.5">{{ $areaText }}</textarea>
                                                        @if(!empty($field['help']))
                                                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">{{ $field['help'] }}</p>
                                                        @endif
                                                    @elseif($fType === 'int_list')
                                                        <label for="{{ $fId }}" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">{{ $field['label'] }}</label>
                                                        <input id="{{ $fId }}" type="text" name="fields[{{ $fName }}]" value="{{ implode(', ', is_array($fVal) ? $fVal : []) }}" :disabled="mode !== 'form'" class="w-full text-xs font-mono rounded-xl border border-slate-200 dark:border-white/15 focus:border-[#0284c7] focus:ring-2 focus:ring-[#0284c7]/20 focus:outline-none bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white px-3 py-2">
                                                        @if(!empty($field['help']))
                                                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">{{ $field['help'] }}</p>
                                                        @endif
                                                    @elseif($fType === 'secret')
                                                        <label for="{{ $fId }}" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">{{ $field['label'] }}</label>
                                                        <input id="{{ $fId }}" type="password" autocomplete="new-password" name="fields[{{ $fName }}]" value="" placeholder="{{ !empty($val['_has_' . $fName]) ? '•••••••• (Tersimpan — kosongkan jika tidak diubah)' : 'Masukkan token rahasia...' }}" :disabled="mode !== 'form'" class="w-full text-xs font-mono rounded-xl border border-slate-200 dark:border-white/15 focus:border-[#0284c7] focus:ring-2 focus:ring-[#0284c7]/20 focus:outline-none bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white px-3 py-2">
                                                        @if(!empty($field['help']))
                                                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">{{ $field['help'] }}</p>
                                                        @endif
                                                    @elseif($fType === 'int' || $fType === 'float')
                                                        <label for="{{ $fId }}" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">{{ $field['label'] }}</label>
                                                        <input id="{{ $fId }}" type="number" step="{{ $fType === 'float' ? 'any' : '1' }}" name="fields[{{ $fName }}]" value="{{ $fVal ?? 0 }}" :disabled="mode !== 'form'" class="w-full text-xs font-mono tabular-nums rounded-xl border border-slate-200 dark:border-white/15 focus:border-[#0284c7] focus:ring-2 focus:ring-[#0284c7]/20 focus:outline-none bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white px-3 py-2">
                                                        @if(!empty($field['help']))
                                                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">{{ $field['help'] }}</p>
                                                        @endif
                                                    @else
                                                        <label for="{{ $fId }}" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">{{ $field['label'] }}</label>
                                                        <input id="{{ $fId }}" type="{{ $fType === 'url' ? 'url' : 'text' }}" name="fields[{{ $fName }}]" value="{{ (string) ($fVal ?? '') }}" :disabled="mode !== 'form'" class="w-full text-xs rounded-xl border border-slate-200 dark:border-white/15 focus:border-[#0284c7] focus:ring-2 focus:ring-[#0284c7]/20 focus:outline-none bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white px-3 py-2">
                                                        @if(!empty($field['help']))
                                                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">{{ $field['help'] }}</p>
                                                        @endif
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div x-show="mode === 'json'" {{ $isCatalog ? 'x-cloak' : '' }}>
                                        <label for="{{ $paramFieldId }}" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                            Nilai Parameter ({{ !empty($item['is_json']) ? 'JSON Terstruktur' : 'Teks / Angka' }})
                                        </label>
                                        <textarea id="{{ $paramFieldId }}" name="value" rows="{{ !empty($item['is_json']) ? 7 : 2 }}" :disabled="mode !== 'json'" {{ $isCatalog ? 'disabled' : '' }} class="w-full text-xs font-mono rounded-xl border border-slate-200 dark:border-white/15 focus:border-[#0284c7] focus:ring-2 focus:ring-[#0284c7]/20 focus:outline-none bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white p-3">{{ !empty($item['is_json']) ? json_encode($jsonEditable, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : (is_bool($jsonEditable) ? ($jsonEditable ? 'true' : 'false') : (string) $jsonEditable) }}</textarea>
                                        @if(!empty($item['is_json']))
                                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Format JSON terstruktur. Pastikan sintaks JSON valid saat menyimpan.</p>
                                        @endif
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-slate-500 dark:text-slate-400 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] text-xs">
                    Belum ada parameter yang terdaftar di basis data.
                </div>
            @endforelse
        </div>
    </div>

    <!-- TAB 8: KONFIGURASI OPERASIONAL, TEMPLATE SURAT JALAN & RETENSI 10 TAHUN -->
    <div x-show="activeTab === 'mom_config'" class="space-y-6" x-cloak>
        <!-- Banner Standar Operasional -->
        <div class="bg-[#1C1C1E] border border-white/10 rounded-2xl p-5 sm:p-6 text-white flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div class="max-w-2xl">
                <div class="inline-flex items-center space-x-2 px-3 py-1 rounded-full bg-emerald-500/15 border border-emerald-400/30 text-emerald-300 text-xs font-semibold mb-3">
                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    <span>Standar Operasional Ekspor Impor &amp; Kepatuhan Arsip</span>
                </div>
                <h3 class="text-lg sm:text-xl font-bold tracking-tight text-white mb-2">Pusat Konfigurasi Operasional &amp; Retensi Arsip</h3>
                <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                    Kelola format default 4 template Surat Jalan resmi, template korespondensi email per divisi, rekening penampung deposit klien, serta jadwal audit dan masa retensi arsip 10 tahun (UU KUP Pasal 28 &amp; Kepabeanan).
                </p>
            </div>
            <div class="shrink-0">
                <a href="{{ route('settings.templates.index') }}" class="btn-apple-filled !min-h-[44px] inline-flex items-center gap-2 whitespace-nowrap">
                    <i data-lucide="layout-template" class="w-4 h-4"></i>
                    <span>Kelola CRUD Master Template</span>
                </a>
            </div>
        </div>

        <form action="{{ route('setting.mom-config.update') }}" method="POST" class="space-y-6">
            @csrf

            <!-- 1. PENGATURAN MASTER SURAT JALAN -->
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6">
                <div class="flex items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/[0.08] mb-5">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i data-lucide="truck" class="w-5 h-5 text-emerald-600 dark:text-emerald-400"></i>
                            <span>Master Konfigurasi Surat Jalan (4 Template Resmi)</span>
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Penetapan template default pengeluaran kargo dan klausul sah serah terima.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div>
                        <label for="sj_default_template" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Template Surat Jalan Default</label>
                        <select id="sj_default_template" name="surat_jalan_default_template" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 text-xs font-medium text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500 focus:outline-none bg-white dark:bg-[#2C2C2E]">
                            @php $defTpl = \App\Models\SystemSetting::get('surat_jalan_default_template', 'fcl'); @endphp
                            <option value="fcl" {{ $defTpl === 'fcl' ? 'selected' : '' }}>Template 1: Kontainer FCL (Pelabuhan ke Gudang Klien)</option>
                            <option value="lcl" {{ $defTpl === 'lcl' ? 'selected' : '' }}>Template 2: Kargo LCL / Udara (CFS &amp; Air Freight)</option>
                            <option value="inter_factory" {{ $defTpl === 'inter_factory' ? 'selected' : '' }}>Template 3: Antar Pabrik KB (BC 2.7 / BC 4.0)</option>
                            <option value="empty_depo" {{ $defTpl === 'empty_depo' ? 'selected' : '' }}>Template 4: Pengembalian Empty Depo (EIR Return)</option>
                        </select>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Dapat dipilih dan disesuaikan per shipment saat proses cetak.</p>
                    </div>

                    <div>
                        <label for="sj_signee_name" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Nama Penanggung Jawab Logistik (Signee)</label>
                        <input id="sj_signee_name" type="text" name="surat_jalan_signee_name"
                               value="{{ \App\Models\SystemSetting::get('surat_jalan_signee_name', 'Bambang Wijaya (Manager Ops Lapangan)') }}"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Nama dan jabatan yang tercantum di lembar tanda tangan pengirim.</p>
                    </div>

                    <div>
                        <label for="sj_emergency_phone" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">No. Kontak Hotline / Dispatch Driver</label>
                        <input id="sj_emergency_phone" type="text" name="surat_jalan_emergency_phone"
                               value="{{ \App\Models\SystemSetting::get('surat_jalan_emergency_phone', '+62 811-3322-1100 / 031-3558899') }}"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Kontak darurat yang dicetak di bagian catatan bawah surat jalan.</p>
                    </div>

                    <div class="md:col-span-3">
                        <label for="sj_terms" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Klausul Syarat &amp; Ketentuan Pengiriman Kargo</label>
                        <textarea id="sj_terms" name="surat_jalan_terms" rows="2" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">{{ \App\Models\SystemSetting::get('surat_jalan_terms', '1. Segel kontainer/koli wajib dalam keadaan utuh saat serah terima. 2. Penerima wajib membubuhkan stempel resmi, tanda tangan, nama jelas & jam terima barang pada lembar putih. 3. Klaim kerusakan/kekurangan kargo harus dicatat langsung di lembar surat jalan sebelum truk meninggalkan lokasi.') }}</textarea>
                    </div>
                </div>
            </div>

            <!-- 2. PENGATURAN AKUN EMAIL RESMI & SMTP PER DIVISI (TERSINKRON DENGAN EMAIL CENTER) -->
            @php
                $momAccountsList = collect($emailAccounts ?? [])->map(function ($acc) {
                    $code = strtolower((string) $acc->code);
                    return [
                        'code' => $code,
                        'title' => $acc->name,
                        'subtitle' => 'Permission: ' . ($acc->required_permission ?: 'setting.view'),
                        'from_address' => $acc->email_address,
                        'from_name' => $acc->display_name,
                        'reply_to' => $acc->reply_to ?: $acc->email_address,
                        'subject' => \App\Models\SystemSetting::get("email_{$code}_subject", \App\Services\DivisionMailService::getDivisionConfig($code)['default_subject'] ?? ''),
                        'is_custom_smtp' => (bool) $acc->is_custom_smtp,
                        'smtp_host' => $acc->smtp_host ?? '',
                        'smtp_port' => (int) ($acc->smtp_port ?: 587),
                        'smtp_encryption' => $acc->smtp_encryption ?: 'tls',
                        'smtp_username' => $acc->smtp_username ?? '',
                        'has_password' => !empty($acc->smtp_password),
                        'is_active' => (bool) $acc->is_active,
                        'is_imap_enabled' => (bool) $acc->is_imap_enabled,
                        'connection_status' => (string) ($acc->connection_status ?? 'UNCONFIGURED'),
                    ];
                })->values();

                if (!$momAccountsList->contains('code', 'marketing')) {
                    $mktCfg = \App\Services\DivisionMailService::getDivisionConfig('marketing');
                    $momAccountsList->push([
                        'code' => 'marketing',
                        'title' => 'Marketing & Sales',
                        'subtitle' => 'Penawaran Harga (Quotation) & Sales Inquiries',
                        'from_address' => $mktCfg['from_address'],
                        'from_name' => $mktCfg['from_name'],
                        'reply_to' => $mktCfg['reply_to'],
                        'subject' => $mktCfg['default_subject'] ?? '',
                        'is_custom_smtp' => (bool) ($mktCfg['is_custom_smtp'] ?? false),
                        'smtp_host' => $mktCfg['smtp_host'] ?? '',
                        'smtp_port' => (int) ($mktCfg['smtp_port'] ?: 587),
                        'smtp_encryption' => $mktCfg['smtp_encryption'] ?: 'tls',
                        'smtp_username' => $mktCfg['smtp_username'] ?? '',
                        'has_password' => !empty($mktCfg['smtp_password']),
                        'is_active' => true,
                        'is_imap_enabled' => false,
                        'connection_status' => !empty($mktCfg['smtp_host']) ? 'CONFIGURED' : 'UNCONFIGURED',
                    ]);
                }
            @endphp
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6 space-y-6">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100 dark:border-white/10">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i data-lucide="mail-check" class="w-5 h-5 text-sky-600 dark:text-sky-400"></i>
                            <span>Akun Email Resmi &amp; Server SMTP Dedicated Per Divisi</span>
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Tersinkron langsung dua arah dengan <strong>Email Center &rarr; Konfigurasi Akun</strong>. Perubahan di salah satu halaman otomatis memperbarui sumber data yang sama.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 font-mono">
                            {{ $momAccountsList->count() }} Akun Email Tersinkron
                        </span>
                        <a href="{{ route('email-center.accounts') }}" class="btn-apple-gray !h-8 !px-3 !text-xs inline-flex items-center gap-1.5">
                            <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                            <span>Kelola SMTP &amp; IMAP di Email Center</span>
                        </a>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-x-8 gap-y-6">
                    @foreach($momAccountsList as $accIdx => $accCard)
                        @php
                            $cCode = $accCard['code'];
                        @endphp
                        <div class="pt-5 border-t border-black/[0.06] dark:border-white/[0.08] space-y-3.5"
                             x-data="{
                                showSmtp: {{ $accCard['is_custom_smtp'] ? 'true' : 'false' }},
                                showPass: false,
                                isTesting: false,
                                testMsg: '',
                                testSuccess: false,
                                testRecipient: @js($accCard['from_address']),
                                host: @js($accCard['smtp_host']),
                                port: {{ (int) $accCard['smtp_port'] }},
                                enc: @js($accCard['smtp_encryption']),
                                user: @js($accCard['smtp_username']),
                                pass: '',
                                fromEmail: @js($accCard['from_address']),
                                fromName: @js($accCard['from_name']),
                                testConn() {
                                    this.isTesting = true;
                                    this.testMsg = '';
                                    const payload = {
                                        division: @js($cCode),
                                        test_email: this.testRecipient,
                                        is_custom_smtp: this.showSmtp,
                                        smtp_host: this.host,
                                        smtp_port: this.port,
                                        smtp_encryption: this.enc,
                                        smtp_username: this.user,
                                        from_address: this.fromEmail,
                                        from_name: this.fromName
                                    };
                                    if (this.pass && this.pass.trim() !== '') {
                                        payload.smtp_password = this.pass;
                                    }
                                    fetch('{{ route('setting.test-smtp') }}', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                        },
                                        body: JSON.stringify(payload)
                                    })
                                    .then(res => res.json())
                                    .then(data => {
                                        this.isTesting = false;
                                        this.testSuccess = Boolean(data.success);
                                        this.testMsg = data.message || '';
                                    })
                                    .catch(err => {
                                        this.isTesting = false;
                                        this.testSuccess = false;
                                        this.testMsg = 'Gagal menghubungi endpoint: ' + err.message;
                                    });
                                }
                             }">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-8 h-8 rounded-xl bg-sky-500/15 text-sky-700 dark:text-sky-300 flex items-center justify-center shrink-0">
                                        <i data-lucide="mail" class="w-4 h-4"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <h4 class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $accIdx + 1 }}. {{ $accCard['title'] }}</h4>
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $accCard['subtitle'] }}</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold font-mono bg-slate-100 dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-300">
                                        {{ strtoupper($cCode) }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $accCard['is_active'] ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $accCard['is_active'] ? 'AKTIF' : 'NONAKTIF' }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $accCard['is_imap_enabled'] ? 'bg-blue-500/15 text-blue-700 dark:text-blue-300' : 'bg-slate-200/70 dark:bg-white/10 text-slate-500 dark:text-slate-400' }}">
                                        IMAP {{ $accCard['is_imap_enabled'] ? 'ON' : 'OFF' }}
                                    </span>
                                </div>
                            </div>

                            <div class="space-y-2.5 text-xs">
                                <div>
                                    <label for="div_from_address_{{ $loop->index }}" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Pengirim Resmi (From Address)</label>
                                    <input id="div_from_address_{{ $loop->index }}" type="email" name="email_accounts[{{ $cCode }}][from_address]" x-model="fromEmail"
                                           value="{{ $accCard['from_address'] }}"
                                           placeholder="{{ $cCode }}@agungtranssolusindo.com"
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <div>
                                        <label for="div_from_name_{{ $loop->index }}" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Pengirim (From Name)</label>
                                        <input id="div_from_name_{{ $loop->index }}" type="text" name="email_accounts[{{ $cCode }}][from_name]" x-model="fromName"
                                               value="{{ $accCard['from_name'] }}"
                                               class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                    </div>
                                    <div>
                                        <label for="div_reply_to_{{ $loop->index }}" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Reply-To Address</label>
                                        <input id="div_reply_to_{{ $loop->index }}" type="email" name="email_accounts[{{ $cCode }}][reply_to]"
                                               value="{{ $accCard['reply_to'] }}"
                                               class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                    </div>
                                </div>
                                <div>
                                    <label for="div_subject_{{ $loop->index }}" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Template Subjek Email</label>
                                    <input id="div_subject_{{ $loop->index }}" type="text" name="email_accounts[{{ $cCode }}][subject]"
                                           value="{{ $accCard['subject'] }}"
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                </div>

                                <!-- Dedicated SMTP Server -->
                                <div class="pt-3 border-t border-black/[0.05] dark:border-white/[0.08]">
                                    <div class="flex items-center justify-between">
                                        <label class="flex items-center gap-2 cursor-pointer select-none">
                                            <input type="checkbox" name="email_accounts[{{ $cCode }}][smtp_custom]" value="1" x-model="showSmtp" class="w-4 h-4 rounded text-[#0284c7] focus:ring-[#0284c7] border-slate-300">
                                            <span class="font-bold text-slate-800 dark:text-slate-200 text-[11px]">Dedicated SMTP Server ({{ strtoupper($cCode) }})</span>
                                        </label>
                                        <span class="text-[11px] font-semibold" :class="showSmtp ? 'text-[#0284c7] dark:text-sky-400' : 'text-slate-400'" x-text="showSmtp ? 'Dedicated SMTP Aktif' : 'Default .env'"></span>
                                    </div>

                                    <div x-show="showSmtp" x-transition class="mt-3 pt-2.5 pl-3.5 border-l-2 border-[#0284c7]/30 space-y-2.5">
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                            <div class="sm:col-span-2">
                                                <label for="div_smtp_host_{{ $loop->index }}" class="block font-semibold text-slate-700 dark:text-slate-300 text-[11px] mb-1">SMTP Host</label>
                                                <input id="div_smtp_host_{{ $loop->index }}" type="text" name="email_accounts[{{ $cCode }}][smtp_host]" x-model="host"
                                                       placeholder="smtp.domain.co.id"
                                                       class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-[11px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                            </div>
                                            <div>
                                                <label for="div_smtp_port_{{ $loop->index }}" class="block font-semibold text-slate-700 dark:text-slate-300 text-[11px] mb-1">Port &amp; Enkripsi</label>
                                                <div class="flex gap-1.5">
                                                    <input id="div_smtp_port_{{ $loop->index }}" type="number" step="any" name="email_accounts[{{ $cCode }}][smtp_port]" x-model="port"
                                                           placeholder="587"
                                                           class="w-16 px-2 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-[11px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                                    <select name="email_accounts[{{ $cCode }}][smtp_encryption]" x-model="enc" aria-label="Enkripsi SMTP {{ strtoupper($cCode) }}" class="flex-1 px-1.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-[11px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                                        <option value="tls">TLS</option>
                                                        <option value="ssl">SSL</option>
                                                        <option value="none">None</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            <div>
                                                <label for="div_smtp_username_{{ $loop->index }}" class="block font-semibold text-slate-700 dark:text-slate-300 text-[11px] mb-1">SMTP Username / Email Akun</label>
                                                <input id="div_smtp_username_{{ $loop->index }}" type="text" name="email_accounts[{{ $cCode }}][smtp_username]" x-model="user"
                                                       placeholder="{{ $accCard['from_address'] }}"
                                                       class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-[11px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                            </div>
                                            <div>
                                                <label for="div_smtp_password_{{ $loop->index }}" class="block font-semibold text-slate-700 dark:text-slate-300 text-[11px] mb-1">SMTP Password / App Password</label>
                                                <div class="relative">
                                                    <input id="div_smtp_password_{{ $loop->index }}" :type="showPass ? 'text' : 'password'" name="email_accounts[{{ $cCode }}][smtp_password]" x-model="pass"
                                                           value="" autocomplete="new-password"
                                                           placeholder="{{ $accCard['has_password'] ? 'Tersimpan terenkripsi (kosongkan jika tidak diubah)' : 'Kata sandi / App Password SMTP' }}"
                                                           class="w-full px-2.5 py-1.5 pr-12 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-[11px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                                                    <button type="button" @click="showPass = !showPass" aria-label="Tampilkan atau sembunyikan password SMTP" class="absolute inset-y-0 right-0 pr-2 flex items-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                                                        <span class="text-[11px] font-mono" x-text="showPass ? 'Hide' : 'Show'"></span>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Bar Uji Coba Real-Time -->
                                        <div class="pt-2 border-t border-black/[0.05] dark:border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                            <div class="flex items-center gap-1.5 flex-1">
                                                <label for="div_test_recipient_{{ $loop->index }}" class="text-[11px] text-slate-500 dark:text-slate-400 shrink-0">Tes Kirim Ke:</label>
                                                <input id="div_test_recipient_{{ $loop->index }}" type="email" x-model="testRecipient" placeholder="Email tujuan uji coba" class="flex-1 max-w-xs px-2 py-1 rounded border border-slate-200 dark:border-white/15 font-mono text-[11px] bg-white dark:bg-[#2C2C2E] dark:text-white focus:outline-none">
                                            </div>
                                            @canany(['setting.system.configure', 'setting.manage'])
                                                <button type="button" @click="testConn()" :disabled="isTesting" aria-label="Tes koneksi SMTP" class="btn-apple-filled !h-7 !px-3 !text-[11px] shrink-0">
                                                    <span x-show="isTesting" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                                                    <i data-lucide="send" class="w-3 h-3" x-show="!isTesting" aria-hidden="true"></i>
                                                    <span x-text="isTesting ? 'Menguji...' : 'Tes Koneksi SMTP'"></span>
                                                </button>
                                            @endcanany
                                        </div>
                                        <div x-show="testMsg" x-transition class="p-2.5 rounded-lg text-[11px] leading-relaxed" :class="testSuccess ? 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/40' : 'bg-rose-50 dark:bg-rose-950/30 text-rose-800 dark:text-rose-300 border border-rose-200 dark:border-rose-800/40'">
                                            <p class="font-bold" x-text="testSuccess ? '✓ Koneksi SMTP Sukses' : '✗ Gagal Terhubung ke SMTP'"></p>
                                            <p class="text-[11px] mt-0.5" x-text="testMsg"></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <!-- Rekening Bank Resmi Finance -->
                    <div class="lg:col-span-2 pt-5 border-t border-black/[0.06] dark:border-white/[0.08] space-y-2">
                        <label for="div_email_finance_bank_info" class="block text-xs font-bold text-slate-800 dark:text-white">Rekening Bank Resmi Finance (Tercantum pada Email Penagihan &amp; Faktur Klien)</label>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Informasi rekening ini akan secara otomatis disisipkan ke dalam email penagihan resmi yang dikirimkan kepada klien.</p>
                        <textarea id="div_email_finance_bank_info" name="email_finance_bank_info" rows="2" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white text-xs focus:ring-2 focus:ring-sky-500 focus:outline-none">{{ \App\Models\SystemSetting::get('email_finance_bank_info', "Bank Central Asia (BCA): 288-8805-333\nBank Mandiri: 118-00156-94481\nAtas Nama: PT AGUNG TRANS SOLUSINDO") }}</textarea>
                    </div>
                </div>
            </div>

            <!-- 3. RETENSI ARSIP 10 TAHUN & JADWAL BACKUP -->
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6">
                <div class="flex items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/[0.08] mb-5">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i data-lucide="archive" class="w-5 h-5 text-purple-600 dark:text-purple-400"></i>
                            <span>Backup Otomatis Harian &amp; Retensi 10 Tahun</span>
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Kepatuhan regulasi penyimpanan arsip perpajakan (UU KUP No. 28/2007) dan dokumen pabean.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div>
                        <label for="backup_retention_years" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Masa Retensi Arsip Dokumen</label>
                        <div class="relative">
                            <input id="backup_retention_years" type="number" step="any" name="backup_retention_years" min="1" max="30"
                                   value="{{ \App\Models\SystemSetting::get('backup_retention_years', 10) }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-purple-500 focus:outline-none">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs text-slate-500 dark:text-slate-400 pointer-events-none">Tahun</span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Standar wajib: <strong>10 Tahun</strong> (Surat Jalan, Invoice, Dokumen Pabean).</p>
                    </div>

                    <div>
                        <label for="backup_schedule_time" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Waktu Eksekusi Backup Harian Otomatis</label>
                        <input id="backup_schedule_time" type="text" name="backup_schedule_time"
                               value="{{ \App\Models\SystemSetting::get('backup_schedule_time', '01:00 WIB') }}"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-purple-500 focus:outline-none">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Dijalankan otomatis oleh background scheduler.</p>
                    </div>

                    <div>
                        <span class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Status Manifest Retensi Aktif</span>
                        <div class="p-2.5 rounded-xl bg-purple-50/60 dark:bg-purple-950/30 border border-purple-200 dark:border-purple-800/40 text-purple-800 dark:text-purple-300 text-xs font-mono">
                            Retensi s/d: <strong>{{ date('d F Y', strtotime('+10 years')) }}</strong>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">storage/app/backups/archive_10yr/</p>
                    </div>
                </div>
            </div>

            <!-- 4. PENGATURAN DEPOSIT KLIEN -->
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6">
                <div class="flex items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/[0.08] mb-5">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i data-lucide="wallet" class="w-5 h-5 text-amber-600 dark:text-amber-400"></i>
                            <span>Rekening Penampung Deposit Klien</span>
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Penetapan rekening khusus escrow / dana talangan pabean yang disetorkan klien.</p>
                    </div>
                </div>

                <div>
                    <label for="deposit_rekening_tujuan" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">Keterangan Rekening Penampung Deposit</label>
                    <input id="deposit_rekening_tujuan" type="text" name="deposit_rekening_tujuan"
                           value="{{ \App\Models\SystemSetting::get('deposit_rekening_tujuan', 'BCA a/n Agung Trans Solusindo: 288-8805-333 | Mandiri a/n Agung Trans Solusindo: 118-00156-94481') }}"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none">
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Rekening ini otomatis disarankan saat staf menginput bukti setoran deposit baru dari klien.</p>
                </div>
            </div>

            <!-- Tombol Simpan -->
            @canany(['setting.system.configure', 'setting.manage'])
                <div class="flex items-center justify-end gap-3 pt-2">
                    <button type="submit" class="btn-apple-filled !min-h-[44px] flex items-center gap-2">
                        <i data-lucide="save" class="w-4 h-4"></i>
                        <span>Simpan Konfigurasi Operasional</span>
                    </button>
                </div>
            @endcanany
        </form>

        <!-- Eksekusi Snapshot Manual Backup 10 Tahun (Emergency / On-Demand Action) -->
        <div class="bg-purple-50/60 dark:bg-purple-950/20 rounded-2xl p-5 sm:p-6 border border-purple-200/80 dark:border-purple-800/40 flex flex-col sm:flex-row sm:items-center justify-between gap-6">
            <div>
                <h4 class="text-sm font-bold text-purple-900 dark:text-purple-200 flex items-center gap-2">
                    <i data-lucide="database-backup" class="w-4 h-4 text-purple-600 dark:text-purple-400"></i>
                    <span>Tindakan Langsung: Jalankan Snapshot Backup Database Sekarang</span>
                </h4>
                <p class="text-xs text-purple-800 dark:text-purple-300 mt-1.5 leading-relaxed max-w-2xl">
                    Ambil snapshot basis data dan perbarui berkas indeks manifest retensi 10 tahun seketika tanpa menunggu jadwal tengah malam.
                </p>
            </div>

            @canany(['setting.system.configure', 'setting.manage'])
                <form action="{{ route('setting.backup-now') }}" method="POST" data-confirm="Mulai proses backup database dan pengindeksan dokumen 10 tahun sekarang?">
                    @csrf
                    <button type="submit" class="min-h-[44px] px-5 py-2.5 rounded-xl bg-purple-700 hover:bg-purple-800 text-white font-bold text-xs transition-colors active:scale-95 whitespace-nowrap cursor-pointer flex items-center gap-1.5">
                        <i data-lucide="play" class="w-3.5 h-3.5"></i>
                        <span>Backup Database Sekarang</span>
                    </button>
                </form>
            @endcanany
        </div>
    </div>

    <!-- TAB: PENGATURAN TERPUSAT SELURUH MODUL & FITUR -->
    <div x-show="activeTab === 'feature_modules'" x-cloak class="space-y-6">
        <!-- Quick Links ke Konsol Spesialis -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
                <a href="{{ route('settings.roles.index') }}" class="p-4 hover:bg-slate-50 dark:hover:bg-white/[0.04] transition-colors">
                    <div class="text-xs font-bold text-slate-900 dark:text-white">Master Peran RBAC</div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Kelola peran &amp; izin granular</div>
                </a>
                <a href="{{ route('settings.templates.index') }}" class="p-4 hover:bg-slate-50 dark:hover:bg-white/[0.04] transition-colors">
                    <div class="text-xs font-bold text-slate-900 dark:text-white">Template Dokumen</div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Invoice, Quotation, Surat Jalan</div>
                </a>
                <a href="{{ route('config.index') }}" class="p-4 hover:bg-slate-50 dark:hover:bg-white/[0.04] transition-colors">
                    <div class="text-xs font-bold text-slate-900 dark:text-white">Gateway CEISA 4.0</div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Kredensial DJBC, BTKI &amp; Sinkron</div>
                </a>
                <a href="{{ route('settings.mcp') }}" class="p-4 hover:bg-slate-50 dark:hover:bg-white/[0.04] transition-colors">
                    <div class="text-xs font-bold text-slate-900 dark:text-white">MCP &amp; Asisten AI</div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Token integrasi AI &amp; HS Code</div>
                </a>
            </div>
        </div>

        <form action="{{ route('setting.features.update') }}" method="POST" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6 space-y-6 text-xs">
            @csrf
            <div class="border-b border-black/[0.06] dark:border-white/[0.08] pb-4">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Pusat Pengaturan Modul Bisnis Enterprise</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Seluruh parameter operasional Core Bisnis, Salesman Tracking, HRM, Finance/Accounting, dan CRM dikendalikan dari satu tempat.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <!-- Core Bisnis & Ekstraksi -->
                <div class="p-4 rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] space-y-3">
                    <h4 class="font-bold text-slate-900 dark:text-white">1. Core Bisnis &amp; Ekstraksi Dokumen</h4>
                    <label class="flex items-center gap-2 cursor-pointer text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="core_auto_dedup_items" value="1" {{ $featureSettings['core_auto_dedup_items'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Deduplikasi otomatis item kargo lintas dokumen (Invoice/PL/COO)</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="core_block_duplicate_bl" value="1" {{ $featureSettings['core_block_duplicate_bl'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Deteksi &amp; peringatkan B/L duplikat antar proyek</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="core_ai_extraction_enabled" value="1" {{ $featureSettings['core_ai_extraction_enabled'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Izinkan ekstraksi AI Hybrid pada dokumen scan</span>
                    </label>
                    <div>
                        <label class="flex items-center gap-2 cursor-pointer mb-2 text-slate-700 dark:text-slate-300">
                            <input type="checkbox" name="document_require_review_approval" value="1" {{ $featureSettings['document_require_review_approval'] ? 'checked' : '' }} class="rounded text-sky-600">
                            <span>Wajibkan Approval Draft PIB/PEB (Customer atau SPV/Manager) sebelum penagihan/billing</span>
                        </label>
                        <label for="core_default_free_time_days" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Default Free Time Kontainer (Hari)</label>
                        <input id="core_default_free_time_days" type="number" step="any" name="core_default_free_time_days" value="{{ $featureSettings['core_default_free_time_days'] }}" min="0" max="60" class="w-32 px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                    </div>
                </div>

                <!-- Salesman Tracking & Absensi Lapangan -->
                <div class="p-4 rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] space-y-3">
                    <h4 class="font-bold text-slate-900 dark:text-white">2. Salesman Tracking &amp; Absensi Lapangan</h4>
                    <label class="flex items-center gap-2 cursor-pointer text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="hrm_allow_field_attendance" value="1" {{ $featureSettings['hrm_allow_field_attendance'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Izinkan absensi mode lapangan untuk tim SALES/FIELD/TRAFFIC/DO</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="hrm_block_mock_gps" value="1" {{ $featureSettings['hrm_block_mock_gps'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Tandai tidak valid jika terdeteksi Mock GPS</span>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="sales_geofence_radius_m" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Radius Geofence Klien (m)</label>
                            <input id="sales_geofence_radius_m" type="number" step="any" name="sales_geofence_radius_m" value="{{ $featureSettings['sales_geofence_radius_m'] }}" min="50" max="5000" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div>
                            <label for="sales_ping_interval_sec" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Interval Ping GPS (detik)</label>
                            <input id="sales_ping_interval_sec" type="number" step="any" name="sales_ping_interval_sec" value="{{ $featureSettings['sales_ping_interval_sec'] }}" min="10" max="600" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                    </div>
                </div>

                <!-- HRM & Payroll -->
                <div class="p-4 rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] space-y-3">
                    <h4 class="font-bold text-slate-900 dark:text-white">3. HRM &amp; Penggajian</h4>
                    <label class="flex items-center gap-2 cursor-pointer text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="hrm_payroll_auto_journal" value="1" {{ $featureSettings['hrm_payroll_auto_journal'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Posting jurnal payroll otomatis ke Buku Besar</span>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="hrm_grace_period_minutes" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Dispensasi Keterlambatan (Menit)</label>
                            <input id="hrm_grace_period_minutes" type="number" step="any" name="hrm_grace_period_minutes" value="{{ $featureSettings['hrm_grace_period_minutes'] }}" min="0" max="120" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div>
                            <label for="hrm_late_fine_per_10m_idr" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Denda Telat / 10 Menit (Rp)</label>
                            <input id="hrm_late_fine_per_10m_idr" type="number" name="hrm_late_fine_per_10m_idr" value="{{ $featureSettings['hrm_late_fine_per_10m_idr'] }}" min="0" step="any" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div>
                            <label for="hrm_cutoff_day" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Tanggal Cut-Off Absensi</label>
                            <input id="hrm_cutoff_day" type="number" step="any" name="hrm_cutoff_day" value="{{ $featureSettings['hrm_cutoff_day'] }}" min="1" max="28" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div>
                            <label for="hrm_saturday_end_time" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Jam Pulang WFO Sabtu</label>
                            <input id="hrm_saturday_end_time" type="text" name="hrm_saturday_end_time" value="{{ $featureSettings['hrm_saturday_end_time'] }}" placeholder="12:00" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                        </div>
                        <div>
                            <label for="hrm_saturday_incentive_idr" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Insentif WFO Sabtu (Rp)</label>
                            <input id="hrm_saturday_incentive_idr" type="number" name="hrm_saturday_incentive_idr" value="{{ $featureSettings['hrm_saturday_incentive_idr'] }}" min="0" step="any" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div>
                            <label for="hrm_overtime_hourly_idr" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Lembur/Jam &amp; Uang Makan (&gt;2j)</label>
                            <div class="flex gap-1.5">
                                <input id="hrm_overtime_hourly_idr" type="number" name="hrm_overtime_hourly_idr" value="{{ $featureSettings['hrm_overtime_hourly_idr'] }}" min="0" step="any" class="w-1/2 px-2 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums" title="Insentif Lembur / Jam" aria-label="Insentif Lembur per Jam">
                                <input type="number" name="hrm_overtime_meal_idr" value="{{ $featureSettings['hrm_overtime_meal_idr'] }}" min="0" step="any" class="w-1/2 px-2 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums" title="Uang Makan Lembur >2 jam" aria-label="Uang Makan Lembur lebih dari 2 jam">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Finance, Accounting & CRM -->
                <div class="p-4 rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] space-y-3">
                    <h4 class="font-bold text-slate-900 dark:text-white">4. Finance, Pajak (PPN/PPh), Accounting &amp; CRM</h4>
                    <label class="flex items-center gap-2 cursor-pointer text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="finance_auto_lock_closed_period" value="1" {{ $featureSettings['finance_auto_lock_closed_period'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Kunci jurnal otomatis setelah tutup buku periode</span>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="finance_default_payment_terms_days" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">TOP Invoice Default (Hari)</label>
                            <input id="finance_default_payment_terms_days" type="number" step="any" name="finance_default_payment_terms_days" value="{{ $featureSettings['finance_default_payment_terms_days'] }}" min="0" max="180" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div>
                            <label for="finance_ppn_rate_pct" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Tarif PPN Umum (%)</label>
                            <input id="finance_ppn_rate_pct" type="number" step="any" name="finance_ppn_rate_pct" value="{{ $featureSettings['finance_ppn_rate_pct'] }}" min="0" max="25" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div>
                            <label for="finance_ppn_jasa_rate_pct" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Tarif PPN Jasa Forwarding (%)</label>
                            <input id="finance_ppn_jasa_rate_pct" type="number" step="any" name="finance_ppn_jasa_rate_pct" value="{{ $featureSettings['finance_ppn_jasa_rate_pct'] }}" min="0" max="25" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div>
                            <label for="finance_pph23_rate_pct" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Tarif PPh 23 Jasa (%)</label>
                            <input id="finance_pph23_rate_pct" type="number" step="any" name="finance_pph23_rate_pct" value="{{ $featureSettings['finance_pph23_rate_pct'] }}" min="0" max="25" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div>
                            <label for="finance_pph_final_rate_pct" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Tarif PPh Final / Alternatif (%)</label>
                            <input id="finance_pph_final_rate_pct" type="number" step="any" name="finance_pph_final_rate_pct" value="{{ $featureSettings['finance_pph_final_rate_pct'] }}" min="0" max="25" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div>
                            <label for="crm_surat_kuasa_min_days" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Min. Surat Kuasa PPJK (Hari)</label>
                            <input id="crm_surat_kuasa_min_days" type="number" step="any" name="crm_surat_kuasa_min_days" value="{{ $featureSettings['crm_surat_kuasa_min_days'] }}" min="0" max="365" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                        <div class="col-span-2">
                            <label for="crm_max_discount_without_approval_pct" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Maks. Diskon Tanpa Approval (%)</label>
                            <input id="crm_max_discount_without_approval_pct" type="number" step="any" name="crm_max_discount_without_approval_pct" value="{{ $featureSettings['crm_max_discount_without_approval_pct'] }}" min="0" max="100" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums">
                        </div>
                    </div>
                </div>

                <!-- Integrasi Google Calendar OAuth -->
                <div class="p-4 rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] space-y-3 md:col-span-2">
                    <h4 class="font-bold text-slate-900 dark:text-white">5. Integrasi Google Calendar (OAuth 2.0)</h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label for="google_calendar_client_id" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Google OAuth Client ID</label>
                            <input id="google_calendar_client_id" type="text" name="google_calendar_client_id" value="{{ $featureSettings['google_calendar_client_id'] }}" placeholder="xxx.apps.googleusercontent.com" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                        </div>
                        <div>
                            <label for="google_calendar_client_secret" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Google OAuth Client Secret</label>
                            <input id="google_calendar_client_secret" type="password" name="google_calendar_client_secret" value="" autocomplete="new-password" placeholder="{{ !empty($secretStatus['google_calendar_client_secret']) ? '•••••••• (Tersimpan - kosongkan jika tetap)' : 'GOCSPX-...' }}" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Redirect URI: <code class="bg-slate-200/70 dark:bg-white/10 px-1.5 py-0.5 rounded text-slate-800 dark:text-slate-200">{{ route('calendar.google.callback') }}</code></p>
                </div>

                <!-- Integrasi Radar Live Pelayaran (AIS) & Penerbangan (ADS-B / Flight Status) -->
                <div class="p-4 rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] space-y-3 md:col-span-2">
                    <h4 class="font-bold text-slate-900 dark:text-white">6. Live Radar Tracking Pelayaran (AIS) &amp; Penerbangan (ADS-B / Flight API)</h4>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Pelayaran laut menggunakan <code class="bg-slate-200/70 dark:bg-white/10 px-1 rounded">ais.openwaters.io</code> (Open API gratis tanpa kunci untuk bendera kapal, posisi &amp; ETA) dan penerbangan menggunakan <code class="bg-slate-200/70 dark:bg-white/10 px-1 rounded">api.adsb.lol</code> &amp; <code class="bg-slate-200/70 dark:bg-white/10 px-1 rounded">OpenSky Network</code> tanpa kunci.</p>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label for="radar_ais_provider" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Provider Marine AIS</label>
                            <select id="radar_ais_provider" name="radar_ais_provider" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                                <option value="openwaters" {{ $featureSettings['radar_ais_provider'] === 'openwaters' ? 'selected' : '' }}>Open Waters AIS (GRATIS - Tanpa API Key)</option>
                                <option value="aisstream" {{ $featureSettings['radar_ais_provider'] === 'aisstream' ? 'selected' : '' }}>AISStream.io (Legacy WebSocket)</option>
                                <option value="datalastic" {{ $featureSettings['radar_ais_provider'] === 'datalastic' ? 'selected' : '' }}>Datalastic Maritime API</option>
                                <option value="vesselfinder" {{ $featureSettings['radar_ais_provider'] === 'vesselfinder' ? 'selected' : '' }}>VesselFinder API</option>
                                <option value="myshiptracking" {{ $featureSettings['radar_ais_provider'] === 'myshiptracking' ? 'selected' : '' }}>MyShipTracking API</option>
                                <option value="custom" {{ $featureSettings['radar_ais_provider'] === 'custom' ? 'selected' : '' }}>Custom AIS REST Endpoint</option>
                            </select>
                        </div>
                        <div>
                            <label for="radar_ais_api_url" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Endpoint URL Marine AIS</label>
                            <input id="radar_ais_api_url" type="url" name="radar_ais_api_url" value="{{ $featureSettings['radar_ais_api_url'] }}" placeholder="https://ais.openwaters.io (Gratis Tanpa Key)" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                        </div>
                        <div>
                            <label for="radar_ais_api_key" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Marine AIS API Key / Token</label>
                            <input id="radar_ais_api_key" type="password" name="radar_ais_api_key" value="" autocomplete="new-password" placeholder="{{ !empty($secretStatus['radar_ais_api_key']) ? '•••••••• (Tersimpan - kosongkan jika tetap)' : 'API Key Provider AIS' }}" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                        </div>
                        <div>
                            <label for="radar_flight_api_url" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Flight Status API URL (Opsional)</label>
                            <input id="radar_flight_api_url" type="url" name="radar_flight_api_url" value="{{ $featureSettings['radar_flight_api_url'] }}" placeholder="https://api.aviationstack.com/v1/flights" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                        </div>
                        <div>
                            <label for="radar_flight_api_key" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Flight Status API Key (Opsional)</label>
                            <input id="radar_flight_api_key" type="password" name="radar_flight_api_key" value="" autocomplete="new-password" placeholder="{{ !empty($secretStatus['radar_flight_api_key']) ? '•••••••• (Tersimpan - kosongkan jika tetap)' : 'AviationStack / AirLabs Key' }}" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                        </div>
                        <div>
                            <label for="radar_opensky_username" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">OpenSky Username / Password (Opsional)</label>
                            <div class="grid grid-cols-2 gap-1.5">
                                <input id="radar_opensky_username" type="text" name="radar_opensky_username" value="{{ $featureSettings['radar_opensky_username'] }}" placeholder="User" aria-label="OpenSky Username" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                                <input type="password" name="radar_opensky_password" value="" autocomplete="new-password" placeholder="{{ !empty($secretStatus['radar_opensky_password']) ? '••••••••' : 'Pass' }}" aria-label="OpenSky Password" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @canany(['setting.system.configure', 'setting.manage'])
                <div class="flex justify-end pt-2">
                    <button type="submit" class="btn-apple-filled !min-h-[44px]">
                        Simpan Pengaturan Seluruh Fitur
                    </button>
                </div>
            @endcanany
        </form>
    </div>
</div>
@endsection
