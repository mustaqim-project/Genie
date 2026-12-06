@extends('layouts.app')

@section('title', 'Setting & Manajemen RBAC Pengguna')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="{ activeTab: '{{ request('tab', 'users') }}', showAddUserModal: false, showAddSocialModal: false, resetPasswordModal: false, selectedUserId: null, selectedUserName: '' }">
    <!-- Header -->
    <x-module-header
        title="Pusat Kendali Pengguna & Hak Akses (RBAC)"
        subtitle="Manajemen otorisasi 12 peran resmi, kendali akun, matriks perizinan, dan konfigurasi integrasi CEISA 4.0."
        badge="RBAC Core: ACTIVE"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Setting & Hak Akses'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('settings.roles.index') }}" class="btn-apple-gray">
                <i data-lucide="shield" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                <span>Kelola Peran &amp; Izin</span>
            </a>
            <button type="button" @click="showAddUserModal = true" class="btn-apple-filled cursor-pointer">
                <i data-lucide="user-plus" class="w-4 h-4 shrink-0"></i>
                <span>Tambah Pengguna</span>
            </button>
        </x-slot>
    </x-module-header>

    <!-- Navigation Tabs -->
    <div class="flex items-center space-x-2 border-b border-slate-200 mb-8 overflow-x-auto">
        <button type="button" @click="activeTab = 'users'" :class="activeTab === 'users' ? 'border-brand-600 text-brand-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-700'" class="px-4 py-3 border-b-2 text-xs transition-colors whitespace-nowrap flex items-center space-x-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
            </svg>
            <span>Manajemen Pengguna ({{ $users->total() }})</span>
        </button>

        <button type="button" @click="activeTab = 'matrix'" :class="activeTab === 'matrix' ? 'border-brand-600 text-brand-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-700'" class="px-4 py-3 border-b-2 text-xs transition-colors whitespace-nowrap flex items-center space-x-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
            </svg>
            <span>Matriks Hak Akses (12 Peran)</span>
        </button>

        <button type="button" @click="activeTab = 'waba'" :class="activeTab === 'waba' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-700'" class="px-4 py-3 border-b-2 text-xs transition-colors whitespace-nowrap flex items-center space-x-2">
            <svg class="w-4 h-4 text-emerald-600" fill="currentColor" viewBox="0 0 24 24">
                <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.97.53 1.951.815 2.796.815 3.183 0 5.767-2.586 5.768-5.766 0-3.18-2.585-5.766-5.768-5.766zm3.376 8.21c-.14.394-.71.724-1.015.768-.29.043-.664.068-2.148-.546-1.898-.786-3.119-2.73-3.214-2.857-.095-.127-.771-1.026-.771-1.955 0-.928.487-1.385.66-1.574.173-.189.378-.236.504-.236.126 0 .252.001.362.006.116.006.27-.044.423.323.158.378.539 1.314.587 1.408.047.095.079.205.016.331-.063.126-.095.205-.189.315-.094.11-.198.246-.283.33-.095.095-.194.198-.083.388.11.19.49 8.08 1.05 1.306.721.643 1.33.842 1.519.936.19.095.3.079.41-.047.11-.126.473-.551.6-.74.126-.19.252-.158.425-.095.174.063 1.103.52 1.292.615.19.095.316.142.363.22.047.079.047.457-.094.851z"/>
            </svg>
            <span>WhatsApp WABA (Cloud API)</span>
        </button>

        <button type="button" @click="activeTab = 'social'" :class="activeTab === 'social' ? 'border-brand-600 text-brand-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-700'" class="px-4 py-3 border-b-2 text-xs transition-colors whitespace-nowrap flex items-center space-x-2">
            <svg class="w-4 h-4 text-brand-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z" />
            </svg>
            <span>Media Sosial Resmi</span>
        </button>

        <button type="button" @click="activeTab = 'gateway'" :class="activeTab === 'gateway' ? 'border-brand-600 text-brand-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-700'" class="px-4 py-3 border-b-2 text-xs transition-colors whitespace-nowrap flex items-center space-x-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            <span>Gateway CEISA 4.0 & Audit Log</span>
        </button>

        <button type="button" @click="activeTab = 'security'" :class="activeTab === 'security' ? 'border-amber-600 text-amber-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-700'" class="px-4 py-3 border-b-2 text-xs transition-colors whitespace-nowrap flex items-center space-x-2">
            <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span>Kebijakan Sesi (Reset Senin)</span>
        </button>

        <button type="button" @click="activeTab = 'parameters'" :class="activeTab === 'parameters' ? 'border-sky-600 text-sky-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-700'" class="px-4 py-3 border-b-2 text-xs transition-colors whitespace-nowrap flex items-center space-x-2">
            <svg class="w-4 h-4 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            <span>Parameter Sistem (Zero Hardcoding)</span>
        </button>

        <button type="button" @click="activeTab = 'mom_config'" :class="activeTab === 'mom_config' ? 'border-emerald-600 text-emerald-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-700'" class="px-4 py-3 border-b-2 text-xs transition-colors whitespace-nowrap flex items-center space-x-2">
            <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
            <span>Konfigurasi MoM ERP &amp; Retensi 10 Tahun</span>
        </button>

        <button type="button" @click="activeTab = 'feature_modules'" :class="activeTab === 'feature_modules' ? 'border-indigo-600 text-indigo-700 font-bold' : 'border-transparent text-slate-500 hover:text-slate-700'" class="px-4 py-3 border-b-2 text-xs transition-colors whitespace-nowrap flex items-center space-x-2">
            <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
            </svg>
            <span>Pengaturan Modul &amp; Fitur</span>
        </button>
    </div>

    <!-- TAB 1: MANAJEMEN PENGGUNA -->
    <div x-show="activeTab === 'users'" class="space-y-6">
        <!-- Actions & Summary -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm">
            <div class="flex items-center space-x-3 text-xs text-slate-500">
                <span>Total: <strong class="text-slate-800">{{ $users->total() }} Pengguna</strong></span>
                <span class="text-slate-300">/</span>
                <span class="text-emerald-700 font-semibold">{{ $users->where('is_active', true)->count() }} Aktif</span>
            </div>
            <div>
                <button type="button" @click="showAddUserModal = true" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs flex items-center space-x-1.5 transition-all active:scale-95 cursor-pointer">
                    <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                    </svg>
                    <span>Tambah Pengguna Baru</span>
                </button>
            </div>
        </div>

        <!-- Users Table -->
        <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-100">
                        <tr>
                            <th class="py-3.5 px-4">Pengguna</th>
                            <th class="py-3.5 px-4">Jabatan & Departemen</th>
                            <th class="py-3.5 px-4">Kontak / WA</th>
                            <th class="py-3.5 px-4">Peran (RBAC)</th>
                            <th class="py-3.5 px-4 text-center">Status</th>
                            <th class="py-3.5 px-4 text-right">Aksi Manajemen</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($users as $u)
                            <tr class="hover:bg-slate-50/60 transition-colors {{ !$u->is_active ? 'bg-slate-50/50 opacity-70' : '' }}">
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center space-x-3">
                                        <div class="w-8 h-8 rounded-xl bg-slate-800 text-white font-bold text-xs flex items-center justify-center flex-shrink-0">
                                            {{ substr($u->name, 0, 1) }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-slate-900 flex items-center space-x-1.5">
                                                <span>{{ $u->name }}</span>
                                                @if($u->id === auth()->id())
                                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-blue-100 text-blue-700">Anda</span>
                                                @endif
                                            </div>
                                            <div class="text-[11px] text-slate-400 font-mono">{{ $u->email }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-medium text-slate-800">{{ $u->job_title ?? '-' }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $u->department ?? '-' }}</div>
                                </td>
                                <td class="py-3.5 px-4 font-mono text-slate-600">
                                    {{ $u->phone ?? '-' }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <form action="{{ route('setting.user-role', $u->id) }}" method="POST" class="flex items-center space-x-1.5">
                                        @csrf
                                        <select name="role_id" onchange="this.form.submit()" class="px-2 py-1 text-xs rounded-lg border border-slate-200 bg-white font-semibold font-mono text-slate-700 focus:ring-1 focus:ring-brand-500">
                                            @foreach($roles as $r)
                                                <option value="{{ $r->id }}" {{ $u->hasRole($r->code) ? 'selected' : '' }}>
                                                    [{{ $r->code }}] {{ $r->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </form>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    @if($u->is_active)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                            Nonaktif
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <div class="flex items-center justify-end space-x-2">
                                        <!-- Quick Login Link for Simulation (Local/Testing Only) -->
                                        @if(app()->environment(['local', 'testing']) && \Illuminate\Support\Facades\Route::has('quick-login') && $u->roles->isNotEmpty() && $u->is_active)
                                            <a href="{{ route('quick-login', $u->roles->first()->code) }}" title="Login sebagai user ini" class="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" />
                                                </svg>
                                            </a>
                                        @endif

                                        <!-- Toggle Status -->
                                        @if($u->id !== auth()->id())
                                            <form action="{{ route('setting.users.toggle-status', $u->id) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit" title="{{ $u->is_active ? 'Nonaktifkan Akun' : 'Aktifkan Akun' }}" class="p-1.5 rounded-lg border {{ $u->is_active ? 'border-amber-200 text-amber-700 hover:bg-amber-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }} transition-colors">
                                                    @if($u->is_active)
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                                                        </svg>
                                                    @else
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                        </svg>
                                                    @endif
                                                </button>
                                            </form>

                                            <!-- Delete User -->
                                            <form action="{{ route('setting.users.destroy', $u->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Apakah Anda yakin ingin menghapus pengguna {{ $u->name }}?');" class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" title="Hapus Pengguna" class="p-1.5 rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50 transition-colors">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                    </svg>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-100 bg-slate-50/50">
                {{ $users->links() }}
            </div>
        </div>
    </div>

    <!-- TAB 2: MATRIKS HAK AKSES PER PERAN -->
    <div x-show="activeTab === 'matrix'" class="space-y-6">
        <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Matriks Hak Akses Dinamis (12 Peran Resmi)</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Atur izin per modul untuk masing-masing peran. Perubahan langsung tersimpan ke basis data RBAC.</p>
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
                <div class="flex flex-wrap gap-2 pb-4 border-b border-slate-100">
                    @foreach($roles as $role)
                        <button type="button" @click="selectedRole = '{{ $role->code }}'" :class="selectedRole === '{{ $role->code }}' ? 'bg-slate-900 text-white shadow-xs' : 'bg-slate-50 text-slate-700 border border-slate-200 hover:bg-slate-100'" class="px-3 py-1.5 rounded-xl text-xs font-bold font-mono transition-all active:scale-95 cursor-pointer">
                            [{{ $role->code }}] {{ $role->name }}
                        </button>
                    @endforeach
                </div>

                <!-- Single Reactive Form Driven by Selected Role -->
                <div class="pt-2">
                    <div class="p-4 rounded-2xl bg-brand-50/50 border border-brand-100 mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <div class="font-bold text-sm text-brand-900">Peran: [<span x-text="currentRole.code"></span>] <span x-text="currentRole.name"></span></div>
                            <div class="text-xs text-brand-700 mt-0.5" x-text="currentRole.description"></div>
                        </div>
                        <div class="text-xs font-mono font-bold text-brand-800">
                            <span x-text="currentRole.permIds.length"></span> Izin Aktif Saat Ini
                        </div>
                    </div>

                    <div x-show="currentRole.is_superadmin" x-cloak class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-800 text-xs mb-6">
                        <strong>Catatan SuperAdmin:</strong> Peran <span x-text="currentRole.name"></span> secara otomatis memiliki bypass penuh ke semua modul sistem sesuai arsitektur Laravel Gate &amp; Klausul PKS.
                    </div>

                    <form :action="currentRole.action" method="POST">
                        @csrf
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                            @foreach($permissions as $moduleName => $perms)
                                <div class="p-4 rounded-2xl border border-slate-200 bg-white shadow-sm">
                                    <div class="font-bold text-xs text-slate-900 border-b border-slate-100 pb-2 mb-3 flex items-center justify-between">
                                        <span>{{ $moduleName }}</span>
                                        <span class="text-[10px] text-slate-400 font-mono">{{ count($perms) }} izin</span>
                                    </div>
                                    <div class="space-y-2">
                                        @foreach($perms as $perm)
                                            <label class="flex items-start space-x-2 text-xs text-slate-700 cursor-pointer hover:text-slate-900">
                                                <input type="checkbox" name="permissions[]" value="{{ $perm->id }}"
                                                    :checked="currentRole.permIds.includes({{ \Illuminate\Support\Js::from($perm->id) }})"
                                                    @change="togglePerm({{ \Illuminate\Support\Js::from($perm->id) }})"
                                                    class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                                <div>
                                                    <div class="font-semibold">{{ $perm->name }}</div>
                                                    <div class="text-[10px] text-slate-400 font-mono">{{ $perm->code }}</div>
                                                </div>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="mt-8 pt-4 border-t border-slate-100 flex justify-end">
                            <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs transition-all active:scale-95 cursor-pointer">
                                Simpan Perubahan Matriks Izin [<span x-text="currentRole.code"></span>]
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: GATEWAY & AUDIT LOGS -->
    <div x-show="activeTab === 'gateway'" class="space-y-6">
        <!-- Tarik & Sinkronisasi Data CEISA 4.0 ke Sistem Genie -->
        <div class="bg-white rounded-3xl p-6 sm:p-8 border border-slate-200/80 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-5 pb-4 border-b border-slate-100">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Tarik &amp; Sinkronkan Data dari CEISA 4.0 ke Sistem Genie</h2>
                    <p class="text-xs text-slate-500 mt-1">Tarik status terbaru, respon DJBC (SPPB/NPE/Billing), dan data PIB/PEB berdasarkan Nomor Aju ke database Genie, atau sinkronkan seluruh dokumen aktif sekaligus.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <form action="{{ route('config.sync-all-active') }}" method="POST">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-xs transition-all active:scale-95 flex items-center space-x-1.5 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                            <span>Tarik Dokumen Aktif</span>
                        </button>
                    </form>
                    <form action="{{ route('config.sync-all') }}" method="POST">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs transition-all active:scale-95 flex items-center space-x-1.5 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                            <span>Tarik Semua (Dokumen + Kurs + HS Code)</span>
                        </button>
                    </form>
                </div>
            </div>

            <form action="{{ route('config.sync-document') }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                @csrf
                <div class="md:col-span-6">
                    <label for="setting_sync_nomor_aju" class="block text-xs font-bold text-slate-700 mb-1.5">Nomor Aju (26 Digit) <span class="text-red-500">*</span></label>
                    <input type="text" id="setting_sync_nomor_aju" name="nomor_aju" required maxlength="30" placeholder="Contoh: 00002001055520261112000001"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 focus:ring-2 focus:ring-[#0284c7]/20 focus:border-[#0284c7] text-sm font-mono bg-white">
                </div>
                <div class="md:col-span-3 flex items-center pb-2.5">
                    <label class="inline-flex items-center space-x-2 cursor-pointer">
                        <input type="checkbox" name="auto_create_shipment" value="1" checked class="w-4 h-4 text-[#0284c7] rounded border-slate-300 focus:ring-[#0284c7]">
                        <span class="text-xs font-medium text-slate-700">Buat/tautkan Shipment otomatis</span>
                    </label>
                </div>
                <div class="md:col-span-3">
                    <button type="submit" class="w-full px-4 py-2.5 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white font-bold text-xs shadow-xs transition-all active:scale-95 cursor-pointer">
                        Tarik Data CEISA Sekarang
                    </button>
                </div>
            </form>
        </div>

        <!-- Gateway Configuration Form (Saved to Database, Independent from .env) -->
        <div class="bg-white rounded-3xl p-6 sm:p-8 border border-slate-200/80 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 pb-4 border-b border-slate-100">
                <div>
                    <div class="flex items-center space-x-2">
                        <span class="w-2.5 h-2.5 rounded-full {{ ($config['api']['mock_mode'] ?? true) ? 'bg-amber-500 animate-pulse' : 'bg-emerald-500 animate-pulse' }}"></span>
                        <h2 class="text-base font-bold text-slate-900">Konfigurasi Gateway CEISA 4.0 & Profil Entitas DJBC</h2>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">Seluruh pengaturan tersimpan aman di basis data (<code class="font-mono text-slate-700 bg-slate-100 px-1 py-0.5 rounded">system_settings</code>) tanpa bergantung pada file <code class="font-mono text-slate-700 bg-slate-100 px-1 py-0.5 rounded">.env</code>. Anda dapat mengganti ke Live Production kapan saja.</p>
                </div>
                <div class="flex items-center space-x-2">
                    <form action="{{ route('config.test-auth') }}" method="POST">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs transition-all active:scale-95 flex items-center space-x-1.5 cursor-pointer">
                            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                            </svg>
                            <span>Uji Koneksi Token OAuth CEISA</span>
                        </button>
                    </form>
                </div>
            </div>

            <form action="{{ route('setting.ceisa.update') }}" method="POST" class="space-y-6">
                @csrf

                <!-- 1. Pemilihan Mode Lingkungan (Segmented Switcher) -->
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200" x-data="{ currentMode: '{{ old('ceisa_mode', ($config['api']['mock_mode'] ?? true) ? 'sandbox' : 'production') }}' }">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Mode Lingkungan Gateway CEISA 4.0</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                        <label class="p-3.5 rounded-xl border-2 transition-all flex items-start space-x-3 cursor-pointer"
                               :class="currentMode === 'sandbox' ? 'border-amber-500 bg-white shadow-xs' : 'border-slate-200 bg-slate-100/60 opacity-70 hover:opacity-100'">
                            <input type="radio" name="ceisa_mode" value="sandbox" x-model="currentMode" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                            <div>
                                <span class="font-bold text-amber-700 flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500 inline-block shrink-0"></span>
                                    <span>Mode Sandbox / Simulator DJBC</span>
                                </span>
                                <span class="text-[11px] text-slate-500 leading-relaxed block mt-0.5">
                                    Simulasi lokal terstandar format DJBC. Dokumen PIB/PEB diuji tanpa memotong kuota atau mengirim data transaksi sungguhan ke Bea Cukai.
                                </span>
                            </div>
                        </label>

                        <label class="p-3.5 rounded-xl border-2 transition-all flex items-start space-x-3 cursor-pointer"
                               :class="currentMode === 'production' ? 'border-emerald-500 bg-white shadow-xs' : 'border-slate-200 bg-slate-100/60 opacity-70 hover:opacity-100'">
                            <input type="radio" name="ceisa_mode" value="production" x-model="currentMode" class="mt-0.5 text-emerald-600 focus:ring-emerald-500">
                            <div>
                                <span class="font-bold text-emerald-700 flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 inline-block shrink-0"></span>
                                    <span>Mode Live Production (Gateway DJBC Asli)</span>
                                </span>
                                <span class="text-[11px] text-slate-500 leading-relaxed block mt-0.5">
                                    Koneksi langsung ke server Open API Bea Cukai. Menggunakan API Key resmi dan menerbitkan respon sah (Billing MPN, SPPB, NPE).
                                </span>
                            </div>
                        </label>
                    </div>

                    <!-- Proteksi Read-Only / Tarik Data Saja -->
                    <label class="mt-3 p-3.5 rounded-xl border border-sky-200 bg-sky-50/70 flex items-start space-x-3 cursor-pointer">
                        <input type="checkbox" name="ceisa_read_only" value="1"
                               {{ old('ceisa_read_only', ($settings['ceisa_read_only'] ?? config('ceisa.api.read_only', true))) ? 'checked' : '' }}
                               class="mt-0.5 w-4 h-4 text-[#0284c7] rounded border-slate-300 focus:ring-[#0284c7]">
                        <div class="text-xs">
                            <span class="font-bold text-slate-900 flex items-center gap-1.5">
                                <i data-lucide="lock" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                                <span>Mode Tarik Data Saja (Read-Only — Jangan Kirim Data ke CEISA)</span>
                            </span>
                            <span class="text-[11px] text-slate-600 block mt-0.5">
                                Jika aktif, Genie memblokir seluruh pengiriman/submit dokumen (<code class="font-mono bg-white px-1 rounded">POST /document</code>) ke server CEISA dan hanya mengizinkan penarikan data (<code class="font-mono bg-white px-1 rounded">GET /status</code>, <code class="font-mono bg-white px-1 rounded">/kurs</code>, <code class="font-mono bg-white px-1 rounded">/tarif-hs</code>).
                            </span>
                        </div>
                    </label>
                </div>

                <!-- 2. Kredensial Gateway Host to Host (H2H) -->
                <div class="p-5 rounded-2xl border border-slate-200 bg-white space-y-4">
                    <div class="flex items-center space-x-2 border-b border-slate-100 pb-2">
                        <span class="w-6 h-6 rounded-lg bg-sky-100 text-[#0284c7] flex items-center justify-center text-xs font-bold">1</span>
                        <h3 class="font-bold text-xs text-slate-900 uppercase tracking-wider">Kredensial Gateway Host to Host (H2H)</h3>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs font-mono">
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">API Key Header (<code class="text-[#0284c7]">beacukai-api-key</code>) *</label>
                            <input type="text" name="ceisa_api_key" 
                                   value="{{ old('ceisa_api_key', $settings['ceisa_api_key'] ?? config('ceisa.api.api_key')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 font-bold text-slate-800 focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">Application ID *</label>
                            <input type="text" name="ceisa_application_id" 
                                   value="{{ old('ceisa_application_id', $settings['ceisa_application_id'] ?? config('ceisa.api.application_id')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 font-bold text-slate-800 focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">Nomor WhatsApp Notifikasi DJBC</label>
                            <input type="text" name="ceisa_whatsapp_no" 
                                   value="{{ old('ceisa_whatsapp_no', $settings['ceisa_whatsapp_no'] ?? config('ceisa.api.whatsapp_no')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-slate-800 focus:ring-2 focus:ring-[#0284c7]">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs font-mono pt-2">
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">Username Akun API DJBC *</label>
                            <input type="text" name="ceisa_username" 
                                   value="{{ old('ceisa_username', $settings['ceisa_username'] ?? config('ceisa.api.username')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-slate-800 focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">Password Akun API DJBC *</label>
                            <input type="password" name="ceisa_password" 
                                   value="{{ old('ceisa_password', $settings['ceisa_password'] ?? config('ceisa.api.password')) }}" 
                                   placeholder="Masukkan password akun DJBC"
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-slate-800 focus:ring-2 focus:ring-[#0284c7]">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs font-mono pt-2 border-t border-slate-100">
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">Base URL Gateway DJBC *</label>
                            <input type="url" name="ceisa_base_url" 
                                   value="{{ old('ceisa_base_url', $settings['ceisa_base_url'] ?? config('ceisa.api.base_url')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-slate-800 focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">Auth URL Login (OAuth) *</label>
                            <input type="url" name="ceisa_auth_url" 
                                   value="{{ old('ceisa_auth_url', $settings['ceisa_auth_url'] ?? config('ceisa.api.auth_url')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-slate-800 focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">Refresh Token URL</label>
                            <input type="url" name="ceisa_refresh_token_url" 
                                   value="{{ old('ceisa_refresh_token_url', $settings['ceisa_refresh_token_url'] ?? config('ceisa.api.refresh_token_url')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-slate-800 focus:ring-2 focus:ring-[#0284c7]">
                        </div>
                    </div>
                </div>

                <!-- 3. Profil Entitas Perusahaan Terdaftar DJBC -->
                <div class="p-5 rounded-2xl border border-slate-200 bg-white space-y-4">
                    <div class="flex items-center space-x-2 border-b border-slate-100 pb-2">
                        <span class="w-6 h-6 rounded-lg bg-indigo-100 text-indigo-700 flex items-center justify-center text-xs font-bold">2</span>
                        <h3 class="font-bold text-xs text-slate-900 uppercase tracking-wider">Profil Entitas Perusahaan Terdaftar DJBC</h3>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs font-mono">
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">Nama Perusahaan (Sesuai NIB) *</label>
                            <input type="text" name="company_name" 
                                   value="{{ old('company_name', $settings['company_name'] ?? config('ceisa.company.name')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 font-bold text-slate-800 font-sans focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">NIB (Nomor Induk Berusaha) *</label>
                            <input type="text" name="company_nib" 
                                   value="{{ old('company_nib', $settings['company_nib'] ?? config('ceisa.company.nib')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-slate-800 focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">NPWP 15/16 Digit *</label>
                            <input type="text" name="company_npwp" 
                                   value="{{ old('company_npwp', $settings['company_npwp'] ?? config('ceisa.company.npwp')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-slate-800 focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs font-mono pt-2">
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">Kantor Pabean Default *</label>
                            <select name="company_kode_kantor" class="w-full px-3 py-2 rounded-xl border border-slate-300 font-sans font-semibold text-slate-800 focus:ring-2 focus:ring-[#0284c7]">
                                @foreach($kantorList as $code => $name)
                                    <option value="{{ $code }}" {{ (old('company_kode_kantor', $settings['company_kode_kantor'] ?? config('ceisa.company.default_kode_kantor')) === $code) ? 'selected' : '' }}>
                                        {{ $code }} - {{ $name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">ID Unik Perusahaan (6 Digit Nomor Aju) *</label>
                            <input type="text" name="company_id_perusahaan" 
                                   value="{{ old('company_id_perusahaan', $settings['company_id_perusahaan'] ?? config('ceisa.company.id_perusahaan')) }}" 
                                   maxlength="6"
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-slate-800 focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label class="block font-sans font-semibold text-slate-700 mb-1">Alamat Kantor / Domisili *</label>
                            <input type="text" name="company_address" 
                                   value="{{ old('company_address', $settings['company_address'] ?? config('ceisa.company.address')) }}" 
                                   class="w-full px-3 py-2 rounded-xl border border-slate-300 font-sans text-slate-800 focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                    </div>
                </div>

                <!-- 4. Parameter Server & Webhook DJBC -->
                <div class="p-5 rounded-2xl border border-slate-200 bg-slate-50/50 space-y-4">
                    <div class="flex items-center space-x-2 border-b border-slate-200/60 pb-2">
                        <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs font-bold">3</span>
                        <h3 class="font-bold text-xs text-slate-900 uppercase tracking-wider">Integrasi Server & Webhook DJBC</h3>
                    </div>

                    @php
                        $webhookSecret = $settings['ceisa_webhook_secret'] ?? $config['api']['webhook_secret'] ?? '';
                        $callbackBaseUrl = url('/api/v1/ceisa/webhook');
                        $callbackFullUrl = !empty($webhookSecret) ? $callbackBaseUrl . '?token=' . urlencode($webhookSecret) : $callbackBaseUrl;
                    @endphp

                    <div>
                        <label for="ceisa_webhook_secret" class="block text-xs font-bold text-slate-700 mb-1.5">Token Keamanan Callback Webhook (Opsional)</label>
                        <input type="text" id="ceisa_webhook_secret" name="ceisa_webhook_secret"
                               value="{{ old('ceisa_webhook_secret', $webhookSecret) }}"
                               placeholder="Kosongkan jika tanpa token, atau isi secret key agar endpoint hanya menerima request valid"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 focus:ring-2 focus:ring-[#0284c7]/20 focus:border-[#0284c7] text-sm font-mono bg-white">
                        <p class="text-[11px] text-slate-500 mt-1">Jika diisi, sistem CEISA harus mengirimkan token ini via header <code class="font-mono bg-slate-100 px-1 rounded">X-CEISA-Webhook-Secret</code>, header <code class="font-mono bg-slate-100 px-1 rounded">X-Webhook-Token</code>, atau query parameter <code class="font-mono bg-slate-100 px-1 rounded">?token=...</code>.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs font-mono">
                        <div class="p-3.5 rounded-xl bg-white border border-slate-200">
                            <span class="text-slate-400 block font-sans text-[11px] mb-1 font-semibold">IP Public Server (Untuk Form Whitelist DJBC):</span>
                            <span class="font-bold text-slate-900 text-sm block">125.161.95.178</span>
                            <p class="text-[10px] font-sans text-slate-500 mt-1">Masukkan IP ini (atau IP Statis VPS Anda jika sudah di Cloud) ke kolom whitelist portal DJBC.</p>
                        </div>

                        <div class="p-3.5 rounded-xl bg-white border border-slate-200" x-data="{ copied: false }">
                            <span class="text-slate-400 block font-sans text-[11px] mb-1 font-semibold">Webhook URL Callback DJBC (Real-Time, POST JSON):</span>
                            <div class="flex items-center space-x-2">
                                <span class="font-bold text-[#0284c7] text-xs truncate select-all">{{ $callbackFullUrl }}</span>
                                <button type="button" @click="navigator.clipboard.writeText('{{ $callbackFullUrl }}'); copied = true; setTimeout(() => copied = false, 2000)" 
                                        class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-bold font-sans cursor-pointer shrink-0">
                                    <span x-text="copied ? '✓ Tersalin' : 'Salin'">Salin</span>
                                </button>
                            </div>
                            <p class="text-[10px] font-sans text-slate-500 mt-1">Salin URL ini ke kolom <em>Webhook / Callback URL</em> pada portal CEISA 4.0 untuk menerima notifikasi status/SPPB/NPE otomatis.</p>
                        </div>
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="flex items-center justify-end space-x-3 pt-4 border-t border-slate-100">
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs transition-all active:scale-95 flex items-center space-x-2 cursor-pointer">
                        <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        <span>Simpan Seluruh Pengaturan ke Database</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Audit Logs Table -->
        <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="font-bold text-xs text-slate-800 uppercase tracking-wider">
                    Log Audit Interaksi Gateway CEISA Terbaru
                </h2>
                <span class="text-xs text-slate-400">10 Log Terakhir</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs font-mono">
                    <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-100">
                        <tr>
                            <th class="py-3 px-4">Waktu</th>
                            <th class="py-3 px-4">Endpoint</th>
                            <th class="py-3 px-4">Method</th>
                            <th class="py-3 px-4">Status HTTP</th>
                            <th class="py-3 px-4">Durasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($logs as $log)
                            <tr class="hover:bg-slate-50/50">
                                <td class="py-3 px-4 text-slate-500">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                                <td class="py-3 px-4 text-slate-800">{{ $log->endpoint }}</td>
                                <td class="py-3 px-4 font-bold text-slate-600">{{ $log->method }}</td>
                                <td class="py-3 px-4">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $log->response_status >= 200 && $log->response_status < 300 ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                        {{ $log->response_status }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-slate-500">{{ $log->execution_time_ms ?? 120 }} ms</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-slate-400 italic">Belum ada riwayat log audit API.</td>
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
        <div class="bg-gradient-to-r from-emerald-900 via-slate-900 to-slate-900 rounded-3xl p-6 sm:p-8 text-white shadow-xl relative overflow-hidden">
            <div class="absolute -right-12 -bottom-12 w-64 h-64 bg-emerald-500/10 rounded-full blur-3xl pointer-events-none"></div>
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6 relative z-10">
                <div class="flex items-start sm:items-center space-x-4">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500/20 border border-emerald-400/30 flex items-center justify-center text-emerald-400 shadow-inner flex-shrink-0">
                        <svg class="w-8 h-8" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.97.53 1.951.815 2.796.815 3.183 0 5.767-2.586 5.768-5.766 0-3.18-2.585-5.766-5.768-5.766zm3.376 8.21c-.14.394-.71.724-1.015.768-.29.043-.664.068-2.148-.546-1.898-.786-3.119-2.73-3.214-2.857-.095-.127-.771-1.026-.771-1.955 0-.928.487-1.385.66-1.574.173-.189.378-.236.504-.236.126 0 .252.001.362.006.116.006.27-.044.423.323.158.378.539 1.314.587 1.408.047.095.079.205.016.331-.063.126-.095.205-.189.315-.094.11-.198.246-.283.33-.095.095-.194.198-.083.388.11.19.49 8.08 1.05 1.306.721.643 1.33.842 1.519.936.19.095.3.079.41-.047.11-.126.473-.551.6-.74.126-.19.252-.158.425-.095.174.063 1.103.52 1.292.615.19.095.316.142.363.22.047.079.047.457-.094.851z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center space-x-2">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse mr-1.5"></span>
                                Meta Official Cloud API v20.0
                            </span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-500/20 text-blue-300 border border-blue-400/30">
                                Single-System Forwarder ERP
                            </span>
                        </div>
                        <h2 class="text-xl font-bold mt-1.5 flex items-center space-x-2">
                            <span>{{ $waSetting->verified_name ?? 'PT AGUNG TRANS LOGISTICS' }}</span>
                            <svg class="w-5 h-5 text-emerald-400" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M6.267 3.455a3.066 3.066 0 001.745-.723 3.066 3.066 0 013.976 0 3.066 3.066 0 001.745.723 3.066 3.066 0 012.812 2.812c.051.643.304 1.254.723 1.745a3.066 3.066 0 010 3.976 3.066 3.066 0 00-.723 1.745 3.066 3.066 0 01-2.812 2.812 3.066 3.066 0 00-1.745.723 3.066 3.066 0 01-3.976 0 3.066 3.066 0 00-1.745-.723 3.066 3.066 0 01-2.812-2.812 3.066 3.066 0 00-.723-1.745 3.066 3.066 0 010-3.976 3.066 3.066 0 00.723-1.745 3.066 3.066 0 012.812-2.812zm7.44 5.252a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                            </svg>
                        </h2>
                        <p class="text-xs text-slate-300 font-mono mt-0.5">
                            Nomor Resmi: {{ $waSetting->display_phone_number ?? '+62 812-9000-8888' }} <span class="text-white/40 mx-1">/</span> WABA ID: {{ $waSetting->waba_id ?? '104928374829103' }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <div class="bg-white/10 backdrop-blur-md px-3.5 py-2 rounded-2xl border border-white/10 text-right">
                        <div class="text-[10px] text-slate-400 uppercase tracking-wider font-semibold">Tier Pengiriman</div>
                        <div class="text-xs font-bold text-white font-mono">{{ $waSetting->messaging_limit_tier ?? 'TIER_10K' }} (10.000/hari)</div>
                    </div>
                    <div class="bg-white/10 backdrop-blur-md px-3.5 py-2 rounded-2xl border border-white/10 text-right">
                        <div class="text-[10px] text-slate-400 uppercase tracking-wider font-semibold">Quality Rating</div>
                        <div class="text-xs font-bold text-emerald-400 flex items-center justify-end space-x-1">
                            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                            <span>{{ $waSetting->quality_rating ?? 'GREEN (Sangat Baik)' }}</span>
                        </div>
                    </div>
                    <a href="{{ route('whatsapp.index') }}" class="px-4 py-2.5 rounded-xl bg-white text-slate-900 font-bold text-xs hover:bg-slate-100 transition-colors shadow-sm flex items-center space-x-1.5">
                        <span>Buka WhatsApp Cockpit</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                    </a>
                </div>
            </div>
        </div>

        <!-- Form Konfigurasi Kredensial Meta & Trigger Otomasi -->
        <form action="{{ route('setting.whatsapp.update') }}" method="POST" class="space-y-6">
            @csrf
            
            <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-sm">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-6">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Kredensial Meta Business & WhatsApp Cloud API</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Konfigurasi API token sistem permanen dari Meta Developer Console.</p>
                    </div>
                    <span class="text-[11px] font-mono text-slate-400 bg-slate-100 px-2.5 py-1 rounded-lg">Graph API v20.0</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Bisnis Terverifikasi (Verified Name)</label>
                        <input type="text" name="verified_name" value="{{ old('verified_name', $waSetting->verified_name) }}" required
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">Nama resmi bercentang hijau yang muncul di layar WhatsApp klien.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Nomor Telepon Pengirim (Display Number)</label>
                        <input type="text" name="display_phone_number" value="{{ old('display_phone_number', $waSetting->display_phone_number) }}" required
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">Format internasional dengan kode negara (contoh: +62 812-9000-8888).</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">WhatsApp Business Account ID (WABA ID)</label>
                        <input type="text" name="waba_id" value="{{ old('waba_id', $waSetting->waba_id) }}" required
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">ID akun WABA di Meta Business Suite Manager.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Phone Number ID (Meta Graph API)</label>
                        <input type="text" name="phone_number_id" value="{{ old('phone_number_id', $waSetting->phone_number_id) }}" required
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">Identifier unik nomor pengirim di dashboard Developer Meta.</p>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Permanent System User Access Token</label>
                        <input type="password" name="access_token" placeholder="EAABw..." value="{{ $waSetting->access_token ? '••••••••••••••••••••••••••••••••••••••••••••••••' : '' }}"
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">Kosongkan jika tidak ingin mengubah access token permanen Meta yang sudah tersimpan aman.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Webhook Callback URL</label>
                        <div class="flex items-center space-x-2">
                            <input type="text" readonly value="{{ url('/api/v1/webhook/whatsapp') }}"
                                class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-mono text-slate-600 focus:outline-none select-all">
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1">Salin URL ini ke konfigurasi Webhook Meta Cloud API untuk menerima status pesan masuk & centang biru.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Webhook Verify Token</label>
                        <input type="text" name="webhook_verify_token" value="{{ old('webhook_verify_token', $waSetting->webhook_verify_token ?? 'agungtrans_waba_secret_2026') }}" required
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">Token rahasia verifikasi webhook antara server GENIE dan Meta.</p>
                    </div>
                </div>
            </div>

            <!-- Trigger Otomasi Notifikasi Kargo & Logistik -->
            <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-sm">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-6">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Trigger Otomasi Notifikasi Kargo & Kepabeanan</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Sistem akan secara otomatis mengirimkan pesan resmi WhatsApp WABA ke klien saat event logistik berikut tercapai.</p>
                    </div>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-xl bg-emerald-50 text-emerald-700 text-xs font-bold">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 mr-1.5"></span>
                        Event Listener Active
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <label class="flex items-start space-x-3.5 p-4 rounded-2xl border border-slate-200/80 hover:bg-slate-50/70 transition-colors cursor-pointer {{ $waSetting->auto_send_sppb ? 'bg-emerald-50/30 border-emerald-200' : '' }}">
                        <input type="checkbox" name="auto_send_sppb" value="1" {{ $waSetting->auto_send_sppb ? 'checked' : '' }}
                            class="mt-1 w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500">
                        <div>
                            <div class="font-bold text-xs text-slate-900">Kirim Otomatis SPPB (Jalur Hijau Bea Cukai)</div>
                            <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">
                                Notifikasi instan ke importir saat respon CEISA 4.0 menerbitkan Surat Persetujuan Pengeluaran Barang beserta nomor pendaftaran pabean.
                            </div>
                        </div>
                    </label>

                    <label class="flex items-start space-x-3.5 p-4 rounded-2xl border border-slate-200/80 hover:bg-slate-50/70 transition-colors cursor-pointer {{ $waSetting->auto_send_npe ? 'bg-emerald-50/30 border-emerald-200' : '' }}">
                        <input type="checkbox" name="auto_send_npe" value="1" {{ $waSetting->auto_send_npe ? 'checked' : '' }}
                            class="mt-1 w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500">
                        <div>
                            <div class="font-bold text-xs text-slate-900">Kirim Otomatis NPE (Nota Pelayanan Ekspor)</div>
                            <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">
                                Notifikasi instan ke eksportir begitu dokumen NPE terbit untuk kepastian pemuatan kontainer (stuffing) ke kapal/pesawat.
                            </div>
                        </div>
                    </label>

                    <label class="flex items-start space-x-3.5 p-4 rounded-2xl border border-slate-200/80 hover:bg-slate-50/70 transition-colors cursor-pointer {{ $waSetting->auto_send_do ? 'bg-emerald-50/30 border-emerald-200' : '' }}">
                        <input type="checkbox" name="auto_send_do" value="1" {{ $waSetting->auto_send_do ? 'checked' : '' }}
                            class="mt-1 w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500">
                        <div>
                            <div class="font-bold text-xs text-slate-900">Kirim Otomatis Delivery Order (DO) Release</div>
                            <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">
                                Notifikasi ke pihak consignee & armada trucking bahwa Delivery Order pelayaran telah ditebus dan kontainer siap ditarik dari depo/TPS.
                            </div>
                        </div>
                    </label>

                    <label class="flex items-start space-x-3.5 p-4 rounded-2xl border border-slate-200/80 hover:bg-slate-50/70 transition-colors cursor-pointer {{ $waSetting->auto_send_billing ? 'bg-emerald-50/30 border-emerald-200' : '' }}">
                        <input type="checkbox" name="auto_send_billing" value="1" {{ $waSetting->auto_send_billing ? 'checked' : '' }}
                            class="mt-1 w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500">
                        <div>
                            <div class="font-bold text-xs text-slate-900">Kirim Otomatis Invoice Billing & Kwitansi</div>
                            <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">
                                Kirim ringkasan invoice, link pembayaran/rekening resmi, dan dokumen tagihan saat invoice pengiriman disahkan bagian finance.
                            </div>
                        </div>
                    </label>
                </div>

                <div class="pt-6 mt-6 border-t border-slate-100 flex items-center justify-between">
                    <p class="text-xs text-slate-400">Template pesan resmi yang dikirimkan mengacu pada template yang disetujui Meta di menu WhatsApp WABA.</p>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs transition-all active:scale-95 flex items-center space-x-2 cursor-pointer">
                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span>Simpan Konfigurasi WhatsApp WABA</span>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- TAB 5: KONEKSI MEDIA SOSIAL RESMI -->
    <div x-show="activeTab === 'social'" class="space-y-6" x-cloak>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm">
            <div>
                <h2 class="text-base font-bold text-slate-900">Koneksi Akun Media Sosial Resmi Perusahaan</h2>
                <p class="text-xs text-slate-500 mt-0.5">Kelola saluran media sosial resmi PT Agung Trans Logistics untuk publikasi konten kargo dan integrasi pesan masuk.</p>
            </div>
            <div class="flex items-center space-x-3">
                <a href="{{ route('social-media.index') }}" class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-700 font-bold text-xs hover:bg-slate-50 transition-colors flex items-center space-x-1.5">
                    <span>Buka Komposer & Feed</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                </a>
                <button type="button" @click="showAddSocialModal = true" class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs transition-all active:scale-95 flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                    </svg>
                    <span>Hubungkan Saluran Baru</span>
                </button>
            </div>
        </div>

        <!-- Grid Saluran Terhubung -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            @forelse($socialAccounts as $acc)
                @php
                    $isLinked = $acc->status === 'active';
                    $platformColors = [
                        'linkedin' => ['bg' => 'bg-sky-50 text-sky-700 border-sky-200', 'badge' => 'bg-sky-600'],
                        'instagram' => ['bg' => 'bg-pink-50 text-pink-700 border-pink-200', 'badge' => 'bg-gradient-to-r from-purple-500 to-pink-500'],
                        'facebook' => ['bg' => 'bg-blue-50 text-blue-700 border-blue-200', 'badge' => 'bg-blue-600'],
                        'tiktok' => ['bg' => 'bg-slate-900 text-white border-slate-800', 'badge' => 'bg-slate-800'],
                        'youtube' => ['bg' => 'bg-red-50 text-red-700 border-red-200', 'badge' => 'bg-red-600'],
                    ];
                    $theme = $platformColors[$acc->platform] ?? ['bg' => 'bg-slate-50 text-slate-700 border-slate-200', 'badge' => 'bg-slate-600'];
                @endphp
                <div class="bg-white rounded-3xl border border-slate-200/80 p-5 shadow-sm flex flex-col justify-between hover:border-slate-300 transition-all">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-xl text-[10px] font-bold uppercase tracking-wider {{ $acc->platform === 'tiktok' ? 'bg-slate-900 text-white' : $theme['bg'] }}">
                                {{ $acc->platform }}
                            </span>
                            @if($isLinked)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1.5 animate-pulse"></span>
                                    Terhubung
                                </span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">
                                    Terputus
                                </span>
                            @endif
                        </div>

                        <div class="font-bold text-slate-900 text-sm truncate">{{ $acc->account_name }}</div>
                        <div class="text-xs text-slate-400 font-mono mt-0.5">@<span>{{ $acc->username }}</span></div>

                        <div class="grid grid-cols-2 gap-2 mt-4 pt-4 border-t border-slate-100">
                            <div>
                                <div class="text-[10px] text-slate-400">Pengikut / Audiens</div>
                                <div class="text-xs font-bold text-slate-800 font-mono">{{ number_format($acc->followers_count) }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] text-slate-400">Sinkronisasi</div>
                                <div class="text-[11px] font-bold text-slate-700">{{ $acc->updated_at ? $acc->updated_at->diffForHumans() : 'Hari ini' }}</div>
                            </div>
                        </div>
                    </div>

                    <div class="pt-4 mt-4 border-t border-slate-100">
                        @if($isLinked)
                            <form action="{{ route('setting.social.disconnect', $acc->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Apakah Anda yakin ingin memutuskan integrasi akun ini?');">
                                @csrf
                                <button type="submit" class="w-full py-2 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 font-bold text-xs transition-colors">
                                    Putuskan Koneksi
                                </button>
                            </form>
                        @else
                            <button type="button" @click="showAddSocialModal = true" class="w-full py-2 rounded-xl bg-slate-100 text-slate-700 hover:bg-slate-200 font-bold text-xs transition-colors">
                                Hubungkan Kembali
                            </button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-4 bg-white rounded-3xl border border-slate-200/80 p-8 text-center">
                    <p class="text-xs text-slate-400 italic">Belum ada akun media sosial yang terhubung.</p>
                </div>
            @endforelse
        </div>

        <!-- Panduan API Meta & LinkedIn -->
        <div class="bg-blue-50/60 rounded-3xl border border-blue-200/70 p-6">
            <h4 class="text-xs font-bold text-blue-900 flex items-center space-x-2">
                <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Panduan Integrasi Multi-Channel Media Sosial</span>
            </h4>
            <p class="text-xs text-blue-800 mt-1 leading-relaxed">
                Untuk penyiaran posting otomatis ke Instagram Business & Facebook Pages, pastikan Halaman Facebook resmi telah tertaut ke Meta Business Manager yang sama dengan WhatsApp Cloud API. Konten yang diterbitkan dari menu Media Sosial akan otomatis disinkronkan ke feed resmi tanpa memotong kuota pihak ketiga.
            </p>
        </div>
    </div>

    <!-- TAB 6: KEBIJAKAN SESI & KEAMANAN SISTEM (RESET SENIN) -->
    <div x-show="activeTab === 'security'" class="space-y-6" x-cloak>
        <!-- Policy Banner Card -->
        <div class="bg-gradient-to-r from-slate-900 via-slate-800 to-slate-900 rounded-3xl p-6 sm:p-8 text-white shadow-xl relative overflow-hidden">
            <div class="relative z-10">
                <div class="flex items-center space-x-2 text-xs font-mono text-amber-400 font-bold mb-2 uppercase tracking-wider">
                    <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
                    <span>Kebijakan Keamanan Sesi 7 Hari</span>
                </div>
                <h3 class="text-xl sm:text-2xl font-extrabold tracking-tight">
                    Reset Sesi Otomatis 1x Seminggu (Setiap Hari Senin)
                </h3>
                <p class="text-xs sm:text-sm text-slate-300 mt-2 max-w-3xl leading-relaxed">
                    Sesi pengguna diatur bertahan selama <strong>7 hari penuh</strong> agar aktivitas operasional forwarder tidak terputus di tengah hari. Setiap hari Senin pukul 00:00:00 WIB, sistem secara otomatis me-reset seluruh sesi aktif untuk mewajibkan re-autentikasi berkala demi standar audit kepabeanan.
                </p>

                <div class="mt-6 flex flex-wrap items-center gap-3 text-xs font-mono">
                    <div class="px-3.5 py-1.5 rounded-xl bg-white/10 backdrop-blur-md border border-white/10">
                        <span class="text-slate-400">Siklus Aktif:</span>
                        <strong class="text-white ml-1">Senin, {{ now()->startOfWeek(\Carbon\Carbon::MONDAY)->translatedFormat('d F Y') }}</strong>
                    </div>
                    <div class="px-3.5 py-1.5 rounded-xl bg-amber-500/20 backdrop-blur-md border border-amber-500/30 text-amber-300">
                        <span class="text-amber-200">Reset Berikutnya:</span>
                        <strong class="text-white ml-1">Senin, {{ now()->endOfWeek(\Carbon\Carbon::SUNDAY)->addDay()->translatedFormat('d F Y') }} (00:00 WIB)</strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- Session Policy Form (Saved to Database, Independent from .env) -->
        <div class="bg-white rounded-3xl p-6 sm:p-8 border border-slate-200/80 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 pb-4 border-b border-slate-100">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Parameter Masa Berlaku & Reset Sesi</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Konfigurasi runtime disimpan langsung ke basis data tanpa mengubah berkas .env.</p>
                </div>
            </div>

            <form action="{{ route('setting.session.update') }}" method="POST" class="space-y-6">
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Opsi Reset Hari Senin -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-2">Reset Rutin Mingguan Hari Senin</label>
                        <select name="session_weekly_monday_reset" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none">
                            <option value="1" {{ ($settings['session_weekly_monday_reset'] ?? true) ? 'selected' : '' }}>
                                Aktif (Reset otomatis setiap 1x dalam 7 hari pada hari Senin)
                            </option>
                            <option value="0" {{ !($settings['session_weekly_monday_reset'] ?? true) ? 'selected' : '' }}>
                                Nonaktif (Sesi tidak di-reset mingguan)
                            </option>
                        </select>
                        <p class="text-[11px] text-slate-400 mt-1.5 leading-relaxed">
                            Jika aktif, sesi login pengguna akan di-invalidate saat melewati hari Senin, mewajibkan login ulang 1x per minggu.
                        </p>
                    </div>

                    <!-- Masa Berlaku Sesi (Hari) -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-2">Masa Berlaku Idle Sesi Maksimal</label>
                        <div class="relative">
                            <input type="number" name="session_lifetime_days" min="1" max="30" 
                                value="{{ $settings['session_lifetime_days'] ?? 7 }}" required
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-amber-500 focus:outline-none">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs text-slate-400 pointer-events-none">Hari</span>
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1.5 leading-relaxed">
                            Default: <strong>7 hari (10.080 menit)</strong>. Sesi tetap terjaga aktif selama hari kerja tanpa terputus mendadak.
                        </p>
                    </div>
                </div>

                <div class="pt-4 flex items-center justify-end border-t border-slate-100">
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs transition-all active:scale-95 cursor-pointer">
                        Simpan Kebijakan Sesi ke Database
                    </button>
                </div>
            </form>
        </div>

        <!-- Emergency Force Reset Sessions -->
        <div class="bg-rose-50/60 rounded-3xl p-6 sm:p-8 border border-rose-200/80 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-6">
            <div>
                <h4 class="text-sm font-bold text-rose-900 flex items-center gap-2">
                    <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>Tindakan Darurat: Reset Sesi Semua Pengguna</span>
                </h4>
                <p class="text-xs text-rose-800 mt-1.5 leading-relaxed max-w-2xl">
                    Paksa keluar (logout) seluruh pengguna aktif di seluruh cabang dan perangkat saat ini juga. Gunakan fitur ini jika terjadi investigasi keamanan atau perubahan izin akses masif.
                </p>
            </div>

            <form action="{{ route('setting.session.force-reset') }}" method="POST" onsubmit="return confirmSweetAlert(event, 'PERINGATAN: Seluruh pengguna yang sedang login akan dipaksa logout seketika. Lanjutkan?', { isDanger: true, confirmText: 'Ya, Reset Semua Sesi' });">
                @csrf
                <button type="submit" class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow-xs transition-all active:scale-95 whitespace-nowrap cursor-pointer">
                    Force Reset Semua Sesi
                </button>
            </form>
        </div>
    </div>

    <!-- MODAL TAMBAH PENGGUNA BARU -->
    <div x-show="showAddUserModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true">
        <div @click="showAddUserModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-3xl p-5 sm:p-8 shadow-2xl border border-slate-200 dark:border-white/10 max-h-[92vh] overflow-y-auto pb-24 sm:pb-8">
            <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-white/10 mb-6">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Akun Pengguna Baru</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Daftarkan akun staf dan pilih peran RBAC yang berwenang.</p>
                </div>
                <button type="button" @click="showAddUserModal = false" class="p-2 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Pengguna">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form action="{{ route('setting.users.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Lengkap</label>
                    <input type="text" name="name" required placeholder="Contoh: Rian Hidayat"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Email Resmi</label>
                        <input type="email" name="email" required placeholder="nama@agungtrans.co.id"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">No. HP / WA</label>
                        <input type="text" name="phone" placeholder="08123456789"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Jabatan</label>
                        <input type="text" name="job_title" placeholder="Contoh: Staff Dokumen"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Departemen</label>
                        <input type="text" name="department" placeholder="Customs & Documentation"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Peran Awal (RBAC)</label>
                    <select name="role_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 text-xs font-medium focus:ring-2 focus:ring-brand-500 focus:outline-none bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        @foreach($roles as $r)
                            <option value="{{ $r->id }}">[{{ $r->code }}] {{ $r->name }} - {{ $r->description }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Kata Sandi Awal</label>
                    <input type="password" name="password" required placeholder="Minimal 6 karakter"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>

                <div class="pt-4 flex items-center justify-end space-x-3 border-t border-slate-100 dark:border-white/10">
                    <button type="button" @click="showAddUserModal = false" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 text-slate-600 dark:text-slate-300 font-bold text-xs hover:bg-slate-50 dark:hover:bg-white/10 transition-colors cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white font-bold text-xs shadow-xs transition-all active:scale-95 cursor-pointer">
                        Simpan Pengguna
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL HUBUNGKAN AKUN MEDIA SOSIAL -->
    <div x-show="showAddSocialModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true">
        <div @click="showAddSocialModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-3xl p-5 sm:p-8 shadow-2xl border border-slate-200 dark:border-white/10 max-h-[92vh] overflow-y-auto pb-24 sm:pb-8">
            <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-white/10 mb-6">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Hubungkan Saluran Media Sosial</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Tautkan akun resmi perusahaan ke sistem GENIE.</p>
                </div>
                <button type="button" @click="showAddSocialModal = false" class="p-2 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Media Sosial">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form action="{{ route('setting.social.connect') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Platform Media Sosial</label>
                    <select name="platform" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 text-xs font-medium focus:ring-2 focus:ring-brand-500 focus:outline-none bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        <option value="linkedin">LinkedIn Company Page</option>
                        <option value="instagram">Instagram Professional / Creator</option>
                        <option value="facebook">Facebook Business Page</option>
                        <option value="tiktok">TikTok for Business</option>
                        <option value="youtube">YouTube Channel</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Profil / Akun Resmi</label>
                    <input type="text" name="account_name" required placeholder="Contoh: PT Agung Trans Logistics Indonesia"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Username / Handle (@)</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400 font-mono text-xs">@</span>
                        <input type="text" name="username" required placeholder="agungtrans.id"
                            class="w-full pl-8 pr-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    </div>
                </div>

                <div class="pt-4 flex items-center justify-end space-x-3 border-t border-slate-100 dark:border-white/10">
                    <button type="button" @click="showAddSocialModal = false" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 text-slate-600 dark:text-slate-300 font-bold text-xs hover:bg-slate-50 dark:hover:bg-white/5 transition-colors cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-slate-900 dark:bg-[#0A84FF] hover:bg-slate-800 dark:hover:bg-[#0071E3] text-white font-bold text-xs shadow-xs transition-all active:scale-95 cursor-pointer">
                        Hubungkan Akun
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- TAB 7: PARAMETER SISTEM TERPUSAT (ZERO HARDCODING) -->
    <div x-show="activeTab === 'parameters'" class="space-y-6" x-cloak>
        <div class="bg-gradient-to-r from-slate-900 via-sky-950 to-slate-900 rounded-3xl p-6 sm:p-8 text-white shadow-xl relative overflow-hidden">
            <div class="relative z-10 max-w-2xl">
                <div class="inline-flex items-center space-x-2 px-3 py-1 rounded-full bg-sky-500/20 border border-sky-400/30 text-sky-300 text-xs font-semibold mb-3">
                    <span class="w-2 h-2 rounded-full bg-sky-400 animate-pulse"></span>
                    <span>Arsitektur Bebas Hardcode (Zero Hardcoding Compliance)</span>
                </div>
                <h3 class="text-xl sm:text-2xl font-bold tracking-tight text-white mb-2">Parameterisasi Basis Data Terpusat</h3>
                <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                    Seluruh nilai mock gateway CEISA 4.0, ambang batas demurrage, neraca saldo akuntansi, lapisan pajak PPh 21 Pasal 17, dan identitas perusahaan tersimpan terpusat di tabel <code class="bg-slate-800 px-1.5 py-0.5 rounded text-sky-300 font-mono text-xs">system_settings</code>. Nilai dapat disunting secara real-time tanpa menyentuh kode program.
                </p>
            </div>
        </div>

        @php
            $rawSettings = \App\Models\SystemSetting::all()->groupBy('group');
        @endphp

        <div class="space-y-6">
            @forelse($rawSettings as $groupName => $groupItems)
                <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-sm">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-4 mb-4">
                        <div class="flex items-center space-x-2">
                            <span class="px-2.5 py-1 rounded-lg text-xs font-bold uppercase tracking-wider bg-sky-50 text-sky-700 border border-sky-200">
                                Grup: {{ strtoupper($groupName) }}
                            </span>
                            <span class="text-xs text-slate-400">({{ $groupItems->count() }} Parameter)</span>
                        </div>
                    </div>

                    <div class="space-y-4">
                        @foreach($groupItems as $item)
                            @php
                                $decoded = json_decode($item->value, true);
                                $isJson = json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || is_object($decoded));
                            @endphp
                            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/70 hover:border-sky-300 transition-colors">
                                <form action="{{ route('setting.parameters.update') }}" method="POST" class="space-y-3">
                                    @csrf
                                    <input type="hidden" name="group" value="{{ $item->group }}">
                                    <input type="hidden" name="key" value="{{ $item->key }}">

                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                        <div>
                                            <span class="font-mono text-xs font-bold text-slate-800">{{ $item->key }}</span>
                                            <p class="text-xs text-slate-500 mt-0.5">{{ $item->description ?? 'Tidak ada deskripsi' }}</p>
                                        </div>
                                        <button type="submit" class="self-start sm:self-auto px-3 py-1.5 rounded-lg text-xs font-bold text-white bg-sky-600 hover:bg-sky-700 transition-colors shadow-xs">
                                            Simpan Perubahan
                                        </button>
                                    </div>

                                    <div>
                                        <textarea name="value" rows="{{ $isJson ? 6 : 2 }}" class="w-full text-xs font-mono rounded-xl border-slate-300 focus:border-sky-500 focus:ring-sky-500 bg-white p-3 shadow-inner">{{ $isJson ? json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $item->value }}</textarea>
                                        @if($isJson)
                                            <p class="text-[10px] text-slate-400 mt-1">Format JSON terstruktur. Pastikan sintaks JSON valid saat menyimpan.</p>
                                        @endif
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-slate-400 bg-white rounded-3xl border border-slate-200 text-xs">
                    Belum ada parameter yang terdaftar di basis data.
                </div>
            @endforelse
        </div>
    </div>

    <!-- TAB 8: KONFIGURASI MOM ERP, TEMPLATE SURAT JALAN & RETENSI 10 TAHUN -->
    <div x-show="activeTab === 'mom_config'" class="space-y-6" x-cloak>
        <!-- Hero Banner MoM Compliance -->
        <div class="bg-gradient-to-r from-emerald-950 via-slate-900 to-slate-900 rounded-3xl p-6 sm:p-8 text-white shadow-xl relative overflow-hidden flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div class="relative z-10 max-w-2xl">
                <div class="inline-flex items-center space-x-2 px-3 py-1 rounded-full bg-emerald-500/20 border border-emerald-400/30 text-emerald-300 text-xs font-semibold mb-3">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span>Minutes of Meeting (MoM) ERP Import Export Standards</span>
                </div>
                <h3 class="text-xl sm:text-2xl font-bold tracking-tight text-white mb-2">Pusat Konfigurasi Operasional &amp; Master Data MoM</h3>
                <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                    Kelola format default 4 template Surat Jalan resmi, template korespondensi email per divisi, rekening penampung deposit klien, serta jadwal audit dan masa retensi arsip 10 tahun (UU KUP Pasal 28 &amp; Kepabeanan).
                </p>
            </div>
            <div class="relative z-10 shrink-0">
                <a href="{{ route('settings.templates.index') }}" class="px-5 py-3 rounded-2xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs shadow-lg inline-flex items-center gap-2 transition-all active:scale-95">
                    <i data-lucide="layout-template" class="w-4 h-4"></i>
                    <span>Kelola CRUD Master Template</span>
                </a>
            </div>
        </div>

        <form action="{{ route('setting.mom-config.update') }}" method="POST" class="space-y-6">
            @csrf

            <!-- 1. PENGATURAN MASTER SURAT JALAN -->
            <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-sm">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-6">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                            <i data-lucide="truck" class="w-5 h-5 text-emerald-600"></i>
                            <span>Master Konfigurasi Surat Jalan (4 Template Resmi)</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Penetapan template default pengeluaran kargo dan klausul sah serah terima.</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-50 text-emerald-700 font-mono">
                        MoM Poin 1 &amp; 2
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Template Surat Jalan Default</label>
                        <select name="surat_jalan_default_template" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-medium focus:ring-2 focus:ring-emerald-500 focus:outline-none bg-white">
                            @php $defTpl = \App\Models\SystemSetting::get('surat_jalan_default_template', 'fcl'); @endphp
                            <option value="fcl" {{ $defTpl === 'fcl' ? 'selected' : '' }}>Template 1: Kontainer FCL (Pelabuhan ke Gudang Klien)</option>
                            <option value="lcl" {{ $defTpl === 'lcl' ? 'selected' : '' }}>Template 2: Kargo LCL / Udara (CFS &amp; Air Freight)</option>
                            <option value="inter_factory" {{ $defTpl === 'inter_factory' ? 'selected' : '' }}>Template 3: Antar Pabrik KB (BC 2.7 / BC 4.0)</option>
                            <option value="empty_depo" {{ $defTpl === 'empty_depo' ? 'selected' : '' }}>Template 4: Pengembalian Empty Depo (EIR Return)</option>
                        </select>
                        <p class="text-[11px] text-slate-400 mt-1">Dapat dipilih dan disesuaikan per shipment saat proses cetak.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Penanggung Jawab Logistik (Signee)</label>
                        <input type="text" name="surat_jalan_signee_name" 
                               value="{{ \App\Models\SystemSetting::get('surat_jalan_signee_name', 'Bambang Wijaya (Manager Ops Lapangan)') }}"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">Nama dan jabatan yang tercantum di lembar tanda tangan pengirim.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">No. Kontak Hotline / Dispatch Driver</label>
                        <input type="text" name="surat_jalan_emergency_phone" 
                               value="{{ \App\Models\SystemSetting::get('surat_jalan_emergency_phone', '+62 811-3322-1100 / 031-3558899') }}"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">Kontak darurat yang dicetak di bagian catatan bawah surat jalan.</p>
                    </div>

                    <div class="md:col-span-3">
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Klausul Syarat &amp; Ketentuan Pengiriman Kargo</label>
                        <textarea name="surat_jalan_terms" rows="2" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">{{ \App\Models\SystemSetting::get('surat_jalan_terms', '1. Segel kontainer/koli wajib dalam keadaan utuh saat serah terima. 2. Penerima wajib membubuhkan stempel resmi, tanda tangan, nama jelas & jam terima barang pada lembar putih. 3. Klaim kerusakan/kekurangan kargo harus dicatat langsung di lembar surat jalan sebelum truk meninggalkan lokasi.') }}</textarea>
                    </div>
                </div>
            </div>

            <!-- 2. PENGATURAN TEMPLATE & EMAIL RESMI 4 DIVISI (MoM Poin 7) -->
            <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-sm space-y-6">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                            <i data-lucide="mail-check" class="w-5 h-5 text-sky-600"></i>
                            <span>4 Akun Email Resmi &amp; 4 Server SMTP Dedicated Per Divisi</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Setiap divisi operasional memiliki identitas pengirim resmi (*From Address*, *From Name*, *Reply-To*) dan koneksi server SMTP mandiri untuk mengisolasi penawaran, penagihan, dokumen, dan dispatch armada.</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-sky-50 text-sky-700 font-mono">
                        MoM Poin 7 &bull; 4 Divisi Terisolasi
                    </span>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Kartu 1: Divisi Marketing -->
                    <div class="p-5 rounded-2xl bg-amber-50/40 border border-amber-200/80 space-y-3.5" x-data="{ 
                        showSmtp: {{ \App\Models\SystemSetting::get('email_marketing_smtp_custom', 1) ? 'true' : 'false' }},
                        showPass: false,
                        isTesting: false,
                        testMsg: '',
                        testSuccess: false,
                        testRecipient: '{{ \App\Models\SystemSetting::get('email_marketing_from_address', 'marketing@agungtrans.co.id') }}',
                        host: '{{ \App\Models\SystemSetting::get('email_marketing_smtp_host', 'smtp.gmail.com') }}',
                        port: {{ \App\Models\SystemSetting::get('email_marketing_smtp_port', 587) }},
                        enc: '{{ \App\Models\SystemSetting::get('email_marketing_smtp_encryption', 'tls') }}',
                        user: '{{ \App\Models\SystemSetting::get('email_marketing_smtp_username', 'marketing@agungtrans.co.id') }}',
                        pass: '{{ \App\Models\SystemSetting::get('email_marketing_smtp_password', '') }}',
                        fromEmail: '{{ \App\Models\SystemSetting::get('email_marketing_from_address', 'marketing@agungtrans.co.id') }}',
                        fromName: '{{ \App\Models\SystemSetting::get('email_marketing_from_name', 'PT Agung Trans - Marketing & Sales') }}',
                        testConn() {
                            this.isTesting = true;
                            this.testMsg = '';
                            fetch('{{ route('setting.test-smtp') }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                },
                                body: JSON.stringify({ 
                                    division: 'marketing',
                                    test_email: this.testRecipient,
                                    smtp_host: this.host,
                                    smtp_port: this.port,
                                    smtp_encryption: this.enc,
                                    smtp_username: this.user,
                                    smtp_password: this.pass,
                                    from_address: this.fromEmail,
                                    from_name: this.fromName
                                })
                            })
                            .then(res => res.json())
                            .then(data => {
                                this.isTesting = false;
                                this.testSuccess = data.success;
                                this.testMsg = data.message;
                            })
                            .catch(err => {
                                this.isTesting = false;
                                this.testSuccess = false;
                                this.testMsg = 'Gagal menghubungi endpoint: ' + err.message;
                            });
                        }
                    }">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-xl bg-amber-500/20 text-amber-700 flex items-center justify-center font-bold text-xs">
                                    <i data-lucide="badge-dollar-sign" class="w-4 h-4"></i>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900">1. Divisi Marketing &amp; Sales</h4>
                                    <p class="text-[11px] text-slate-500">Kirim Penawaran Harga (Quotation) &amp; Sales Inquiries</p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">SMTP 1 &bull; Marketing</span>
                        </div>
                        <div class="space-y-2.5 text-xs">
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Email Pengirim Resmi (From Address)</label>
                                <input type="email" name="email_marketing_from_address" x-model="fromEmail"
                                       value="{{ \App\Models\SystemSetting::get('email_marketing_from_address', 'marketing@agungtrans.co.id') }}" 
                                       placeholder="marketing@agungtrans.co.id" 
                                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-mono text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none">
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Nama Pengirim (From Name)</label>
                                    <input type="text" name="email_marketing_from_name" x-model="fromName"
                                           value="{{ \App\Models\SystemSetting::get('email_marketing_from_name', 'PT Agung Trans - Marketing & Sales') }}" 
                                           placeholder="PT Agung Trans - Marketing & Sales" 
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none">
                                </div>
                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Reply-To Address</label>
                                    <input type="email" name="email_marketing_reply_to" 
                                           value="{{ \App\Models\SystemSetting::get('email_marketing_reply_to', 'marketing@agungtrans.co.id') }}" 
                                           placeholder="marketing@agungtrans.co.id" 
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-mono text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none">
                                </div>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Template Subjek Email</label>
                                <input type="text" name="email_marketing_subject" 
                                       value="{{ \App\Models\SystemSetting::get('email_marketing_subject', 'Penawaran Harga Resmi Ekspor Impor - PT Agung Trans Sinergi') }}" 
                                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none">
                            </div>

                            <!-- Dedicated SMTP Server Divisi Marketing -->
                            <div class="pt-3 border-t border-amber-200/70">
                                <div class="flex items-center justify-between">
                                    <label class="flex items-center gap-2 cursor-pointer select-none">
                                        <input type="checkbox" name="email_marketing_smtp_custom" value="1" x-model="showSmtp" class="w-4 h-4 rounded text-amber-600 focus:ring-amber-500 border-slate-300">
                                        <span class="font-bold text-slate-800 text-[11px]">Dedicated SMTP Server Divisi Marketing</span>
                                    </label>
                                    <span class="text-[10px] font-semibold" :class="showSmtp ? 'text-amber-700' : 'text-slate-400'" x-text="showSmtp ? 'Dedicated SMTP Aktif' : 'Default .env'"></span>
                                </div>

                                <div x-show="showSmtp" x-transition class="mt-3 space-y-2.5 p-3.5 rounded-xl bg-white/95 border border-amber-200/80 shadow-xs">
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                        <div class="sm:col-span-2">
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Host *</label>
                                            <input type="text" name="email_marketing_smtp_host" x-model="host"
                                                   placeholder="smtp.gmail.com / mail.agungtrans.co.id" 
                                                   class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-amber-500 focus:outline-none">
                                        </div>
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">Port &amp; Enkripsi *</label>
                                            <div class="flex gap-1.5">
                                                <input type="number" name="email_marketing_smtp_port" x-model="port"
                                                       placeholder="587" 
                                                       class="w-16 px-2 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-amber-500 focus:outline-none">
                                                <select name="email_marketing_smtp_encryption" x-model="enc" class="flex-1 px-1.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-amber-500 focus:outline-none">
                                                    <option value="tls">TLS</option>
                                                    <option value="ssl">SSL</option>
                                                    <option value="none">None</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Username / Email Akun *</label>
                                            <input type="text" name="email_marketing_smtp_username" x-model="user"
                                                   placeholder="marketing@agungtrans.co.id" 
                                                   class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-amber-500 focus:outline-none">
                                        </div>
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Password / App Password *</label>
                                            <div class="relative">
                                                <input :type="showPass ? 'text' : 'password'" name="email_marketing_smtp_password" x-model="pass"
                                                       placeholder="Kata sandi / App Password" 
                                                       class="w-full px-2.5 py-1.5 pr-8 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-amber-500 focus:outline-none">
                                                <button type="button" @click="showPass = !showPass" class="absolute inset-y-0 right-0 pr-2 flex items-center text-slate-400 hover:text-slate-600">
                                                    <span class="text-[10px] font-mono" x-text="showPass ? 'Hide' : 'Show'"></span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Bar Uji Coba Real-Time -->
                                    <div class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5 flex-1">
                                            <span class="text-[10px] text-slate-500 shrink-0">Tes Kirim Ke:</span>
                                            <input type="email" x-model="testRecipient" placeholder="Email tujuan uji coba" class="flex-1 max-w-xs px-2 py-1 rounded border border-slate-200 font-mono text-[10px] bg-slate-50 focus:bg-white focus:outline-none">
                                        </div>
                                        <button type="button" @click="testConn()" :disabled="isTesting" class="px-3 py-1 rounded-lg bg-amber-600 hover:bg-amber-700 disabled:opacity-50 text-white font-bold text-[11px] inline-flex items-center gap-1.5 transition-all shrink-0">
                                            <span x-show="isTesting" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                                            <i data-lucide="send" class="w-3 h-3" x-show="!isTesting"></i>
                                            <span x-text="isTesting ? 'Menguji...' : 'Tes Koneksi SMTP 1'"></span>
                                        </button>
                                    </div>
                                    <div x-show="testMsg" x-transition class="p-2.5 rounded-lg text-[11px] leading-relaxed" :class="testSuccess ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200'">
                                        <p class="font-bold" x-text="testSuccess ? '✓ Koneksi SMTP Marketing Sukses' : '✗ Gagal Terhubung ke SMTP'"></p>
                                        <p class="text-[10px] mt-0.5" x-text="testMsg"></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Kartu 2: Divisi Finance -->
                    <div class="p-5 rounded-2xl bg-emerald-50/40 border border-emerald-200/80 space-y-3.5" x-data="{ 
                        showSmtp: {{ \App\Models\SystemSetting::get('email_finance_smtp_custom', 1) ? 'true' : 'false' }},
                        showPass: false,
                        isTesting: false,
                        testMsg: '',
                        testSuccess: false,
                        testRecipient: '{{ \App\Models\SystemSetting::get('email_finance_from_address', 'finance@agungtrans.co.id') }}',
                        host: '{{ \App\Models\SystemSetting::get('email_finance_smtp_host', 'smtp.gmail.com') }}',
                        port: {{ \App\Models\SystemSetting::get('email_finance_smtp_port', 587) }},
                        enc: '{{ \App\Models\SystemSetting::get('email_finance_smtp_encryption', 'tls') }}',
                        user: '{{ \App\Models\SystemSetting::get('email_finance_smtp_username', 'finance@agungtrans.co.id') }}',
                        pass: '{{ \App\Models\SystemSetting::get('email_finance_smtp_password', '') }}',
                        fromEmail: '{{ \App\Models\SystemSetting::get('email_finance_from_address', 'finance@agungtrans.co.id') }}',
                        fromName: '{{ \App\Models\SystemSetting::get('email_finance_from_name', 'PT Agung Trans - Finance & Billing') }}',
                        testConn() {
                            this.isTesting = true;
                            this.testMsg = '';
                            fetch('{{ route('setting.test-smtp') }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                },
                                body: JSON.stringify({ 
                                    division: 'finance',
                                    test_email: this.testRecipient,
                                    smtp_host: this.host,
                                    smtp_port: this.port,
                                    smtp_encryption: this.enc,
                                    smtp_username: this.user,
                                    smtp_password: this.pass,
                                    from_address: this.fromEmail,
                                    from_name: this.fromName
                                })
                            })
                            .then(res => res.json())
                            .then(data => {
                                this.isTesting = false;
                                this.testSuccess = data.success;
                                this.testMsg = data.message;
                            })
                            .catch(err => {
                                this.isTesting = false;
                                this.testSuccess = false;
                                this.testMsg = 'Gagal menghubungi endpoint: ' + err.message;
                            });
                        }
                    }">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-xl bg-emerald-500/20 text-emerald-700 flex items-center justify-center font-bold text-xs">
                                    <i data-lucide="receipt" class="w-4 h-4"></i>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900">2. Divisi Finance &amp; Billing</h4>
                                    <p class="text-[11px] text-slate-500">Kirim Tagihan (Invoice Klien), Kwitansi, Deposit</p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">SMTP 2 &bull; Finance</span>
                        </div>
                        <div class="space-y-2.5 text-xs">
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Email Pengirim Resmi (From Address)</label>
                                <input type="email" name="email_finance_from_address" x-model="fromEmail"
                                       value="{{ \App\Models\SystemSetting::get('email_finance_from_address', 'finance@agungtrans.co.id') }}" 
                                       placeholder="finance@agungtrans.co.id" 
                                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-mono text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Nama Pengirim (From Name)</label>
                                    <input type="text" name="email_finance_from_name" x-model="fromName"
                                           value="{{ \App\Models\SystemSetting::get('email_finance_from_name', 'PT Agung Trans - Finance & Billing') }}" 
                                           placeholder="PT Agung Trans - Finance & Billing" 
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                                </div>
                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Reply-To Address</label>
                                    <input type="email" name="email_finance_reply_to" 
                                           value="{{ \App\Models\SystemSetting::get('email_finance_reply_to', 'finance@agungtrans.co.id') }}" 
                                           placeholder="finance@agungtrans.co.id" 
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-mono text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                                </div>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Template Subjek Email</label>
                                <input type="text" name="email_finance_subject" 
                                       value="{{ \App\Models\SystemSetting::get('email_finance_subject', 'Pemberitahuan Tagihan Resmi (Invoice) - PT Agung Trans Sinergi') }}" 
                                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                            </div>

                            <!-- Dedicated SMTP Server Divisi Finance -->
                            <div class="pt-3 border-t border-emerald-200/70">
                                <div class="flex items-center justify-between">
                                    <label class="flex items-center gap-2 cursor-pointer select-none">
                                        <input type="checkbox" name="email_finance_smtp_custom" value="1" x-model="showSmtp" class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300">
                                        <span class="font-bold text-slate-800 text-[11px]">Dedicated SMTP Server Divisi Finance</span>
                                    </label>
                                    <span class="text-[10px] font-semibold" :class="showSmtp ? 'text-emerald-700' : 'text-slate-400'" x-text="showSmtp ? 'Dedicated SMTP Aktif' : 'Default .env'"></span>
                                </div>

                                <div x-show="showSmtp" x-transition class="mt-3 space-y-2.5 p-3.5 rounded-xl bg-white/95 border border-emerald-200/80 shadow-xs">
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                        <div class="sm:col-span-2">
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Host *</label>
                                            <input type="text" name="email_finance_smtp_host" x-model="host"
                                                   placeholder="smtp.gmail.com / mail.agungtrans.co.id" 
                                                   class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                                        </div>
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">Port &amp; Enkripsi *</label>
                                            <div class="flex gap-1.5">
                                                <input type="number" name="email_finance_smtp_port" x-model="port"
                                                       placeholder="587" 
                                                       class="w-16 px-2 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                                                <select name="email_finance_smtp_encryption" x-model="enc" class="flex-1 px-1.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                                                    <option value="tls">TLS</option>
                                                    <option value="ssl">SSL</option>
                                                    <option value="none">None</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Username / Email Akun *</label>
                                            <input type="text" name="email_finance_smtp_username" x-model="user"
                                                   placeholder="finance@agungtrans.co.id" 
                                                   class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                                        </div>
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Password / App Password *</label>
                                            <div class="relative">
                                                <input :type="showPass ? 'text' : 'password'" name="email_finance_smtp_password" x-model="pass"
                                                       placeholder="Kata sandi / App Password" 
                                                       class="w-full px-2.5 py-1.5 pr-8 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                                                <button type="button" @click="showPass = !showPass" class="absolute inset-y-0 right-0 pr-2 flex items-center text-slate-400 hover:text-slate-600">
                                                    <span class="text-[10px] font-mono" x-text="showPass ? 'Hide' : 'Show'"></span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Bar Uji Coba Real-Time -->
                                    <div class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5 flex-1">
                                            <span class="text-[10px] text-slate-500 shrink-0">Tes Kirim Ke:</span>
                                            <input type="email" x-model="testRecipient" placeholder="Email tujuan uji coba" class="flex-1 max-w-xs px-2 py-1 rounded border border-slate-200 font-mono text-[10px] bg-slate-50 focus:bg-white focus:outline-none">
                                        </div>
                                        <button type="button" @click="testConn()" :disabled="isTesting" class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-bold text-[11px] inline-flex items-center gap-1.5 transition-all shrink-0">
                                            <span x-show="isTesting" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                                            <i data-lucide="send" class="w-3 h-3" x-show="!isTesting"></i>
                                            <span x-text="isTesting ? 'Menguji...' : 'Tes Koneksi SMTP 2'"></span>
                                        </button>
                                    </div>
                                    <div x-show="testMsg" x-transition class="p-2.5 rounded-lg text-[11px] leading-relaxed" :class="testSuccess ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200'">
                                        <p class="font-bold" x-text="testSuccess ? '✓ Koneksi SMTP Finance Sukses' : '✗ Gagal Terhubung ke SMTP'"></p>
                                        <p class="text-[10px] mt-0.5" x-text="testMsg"></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Kartu 3: Divisi Dokumen Pabean -->
                    <div class="p-5 rounded-2xl bg-indigo-50/40 border border-indigo-200/80 space-y-3.5" x-data="{ 
                        showSmtp: {{ \App\Models\SystemSetting::get('email_document_smtp_custom', 1) ? 'true' : 'false' }},
                        showPass: false,
                        isTesting: false,
                        testMsg: '',
                        testSuccess: false,
                        testRecipient: '{{ \App\Models\SystemSetting::get('email_document_from_address', 'dokumen@agungtrans.co.id') }}',
                        host: '{{ \App\Models\SystemSetting::get('email_document_smtp_host', 'smtp.gmail.com') }}',
                        port: {{ \App\Models\SystemSetting::get('email_document_smtp_port', 587) }},
                        enc: '{{ \App\Models\SystemSetting::get('email_document_smtp_encryption', 'tls') }}',
                        user: '{{ \App\Models\SystemSetting::get('email_document_smtp_username', 'dokumen@agungtrans.co.id') }}',
                        pass: '{{ \App\Models\SystemSetting::get('email_document_smtp_password', '') }}',
                        fromEmail: '{{ \App\Models\SystemSetting::get('email_document_from_address', 'dokumen@agungtrans.co.id') }}',
                        fromName: '{{ \App\Models\SystemSetting::get('email_document_from_name', 'PT Agung Trans - Dokumen & Kepabeanan') }}',
                        testConn() {
                            this.isTesting = true;
                            this.testMsg = '';
                            fetch('{{ route('setting.test-smtp') }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                },
                                body: JSON.stringify({ 
                                    division: 'document',
                                    test_email: this.testRecipient,
                                    smtp_host: this.host,
                                    smtp_port: this.port,
                                    smtp_encryption: this.enc,
                                    smtp_username: this.user,
                                    smtp_password: this.pass,
                                    from_address: this.fromEmail,
                                    from_name: this.fromName
                                })
                            })
                            .then(res => res.json())
                            .then(data => {
                                this.isTesting = false;
                                this.testSuccess = data.success;
                                this.testMsg = data.message;
                            })
                            .catch(err => {
                                this.isTesting = false;
                                this.testSuccess = false;
                                this.testMsg = 'Gagal menghubungi endpoint: ' + err.message;
                            });
                        }
                    }">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-xl bg-indigo-500/20 text-indigo-700 flex items-center justify-center font-bold text-xs">
                                    <i data-lucide="file-check-2" class="w-4 h-4"></i>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900">3. Divisi Dokumen Kepabeanan</h4>
                                    <p class="text-[11px] text-slate-500">Review &amp; Approval Draft PIB/PEB &amp; Billing Bea Cukai</p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800">SMTP 3 &bull; Dokumen</span>
                        </div>
                        <div class="space-y-2.5 text-xs">
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Email Pengirim Resmi (From Address)</label>
                                <input type="email" name="email_document_from_address" x-model="fromEmail"
                                       value="{{ \App\Models\SystemSetting::get('email_document_from_address', 'dokumen@agungtrans.co.id') }}" 
                                       placeholder="dokumen@agungtrans.co.id" 
                                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-mono text-xs focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Nama Pengirim (From Name)</label>
                                    <input type="text" name="email_document_from_name" x-model="fromName"
                                           value="{{ \App\Models\SystemSetting::get('email_document_from_name', 'PT Agung Trans - Dokumen & Kepabeanan') }}" 
                                           placeholder="PT Agung Trans - Dokumen & Kepabeanan" 
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                </div>
                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Reply-To Address</label>
                                    <input type="email" name="email_document_reply_to" 
                                           value="{{ \App\Models\SystemSetting::get('email_document_reply_to', 'dokumen@agungtrans.co.id') }}" 
                                           placeholder="dokumen@agungtrans.co.id" 
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-mono text-xs focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                </div>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Template Subjek Email</label>
                                <input type="text" name="email_document_subject" 
                                       value="{{ \App\Models\SystemSetting::get('email_document_subject', 'Konfirmasi & Approval Draft Dokumen Pabean (PIB/PEB)') }}" 
                                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                            </div>

                            <!-- Dedicated SMTP Server Divisi Dokumen -->
                            <div class="pt-3 border-t border-indigo-200/70">
                                <div class="flex items-center justify-between">
                                    <label class="flex items-center gap-2 cursor-pointer select-none">
                                        <input type="checkbox" name="email_document_smtp_custom" value="1" x-model="showSmtp" class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 border-slate-300">
                                        <span class="font-bold text-slate-800 text-[11px]">Dedicated SMTP Server Divisi Dokumen</span>
                                    </label>
                                    <span class="text-[10px] font-semibold" :class="showSmtp ? 'text-indigo-700' : 'text-slate-400'" x-text="showSmtp ? 'Dedicated SMTP Aktif' : 'Default .env'"></span>
                                </div>

                                <div x-show="showSmtp" x-transition class="mt-3 space-y-2.5 p-3.5 rounded-xl bg-white/95 border border-indigo-200/80 shadow-xs">
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                        <div class="sm:col-span-2">
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Host *</label>
                                            <input type="text" name="email_document_smtp_host" x-model="host"
                                                   placeholder="smtp.gmail.com / mail.agungtrans.co.id" 
                                                   class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                        </div>
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">Port &amp; Enkripsi *</label>
                                            <div class="flex gap-1.5">
                                                <input type="number" name="email_document_smtp_port" x-model="port"
                                                       placeholder="587" 
                                                       class="w-16 px-2 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                                <select name="email_document_smtp_encryption" x-model="enc" class="flex-1 px-1.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                                    <option value="tls">TLS</option>
                                                    <option value="ssl">SSL</option>
                                                    <option value="none">None</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Username / Email Akun *</label>
                                            <input type="text" name="email_document_smtp_username" x-model="user"
                                                   placeholder="dokumen@agungtrans.co.id" 
                                                   class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                        </div>
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Password / App Password *</label>
                                            <div class="relative">
                                                <input :type="showPass ? 'text' : 'password'" name="email_document_smtp_password" x-model="pass"
                                                       placeholder="Kata sandi / App Password" 
                                                       class="w-full px-2.5 py-1.5 pr-8 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                                <button type="button" @click="showPass = !showPass" class="absolute inset-y-0 right-0 pr-2 flex items-center text-slate-400 hover:text-slate-600">
                                                    <span class="text-[10px] font-mono" x-text="showPass ? 'Hide' : 'Show'"></span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Bar Uji Coba Real-Time -->
                                    <div class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5 flex-1">
                                            <span class="text-[10px] text-slate-500 shrink-0">Tes Kirim Ke:</span>
                                            <input type="email" x-model="testRecipient" placeholder="Email tujuan uji coba" class="flex-1 max-w-xs px-2 py-1 rounded border border-slate-200 font-mono text-[10px] bg-slate-50 focus:bg-white focus:outline-none">
                                        </div>
                                        <button type="button" @click="testConn()" :disabled="isTesting" class="px-3 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white font-bold text-[11px] inline-flex items-center gap-1.5 transition-all shrink-0">
                                            <span x-show="isTesting" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                                            <i data-lucide="send" class="w-3 h-3" x-show="!isTesting"></i>
                                            <span x-text="isTesting ? 'Menguji...' : 'Tes Koneksi SMTP 3'"></span>
                                        </button>
                                    </div>
                                    <div x-show="testMsg" x-transition class="p-2.5 rounded-lg text-[11px] leading-relaxed" :class="testSuccess ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200'">
                                        <p class="font-bold" x-text="testSuccess ? '✓ Koneksi SMTP Dokumen Sukses' : '✗ Gagal Terhubung ke SMTP'"></p>
                                        <p class="text-[10px] mt-0.5" x-text="testMsg"></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Kartu 4: Divisi Traffic & Lapangan -->
                    <div class="p-5 rounded-2xl bg-sky-50/40 border border-sky-200/80 space-y-3.5" x-data="{ 
                        showSmtp: {{ \App\Models\SystemSetting::get('email_traffic_smtp_custom', 1) ? 'true' : 'false' }},
                        showPass: false,
                        isTesting: false,
                        testMsg: '',
                        testSuccess: false,
                        testRecipient: '{{ \App\Models\SystemSetting::get('email_traffic_from_address', 'traffic@agungtrans.co.id') }}',
                        host: '{{ \App\Models\SystemSetting::get('email_traffic_smtp_host', 'smtp.gmail.com') }}',
                        port: {{ \App\Models\SystemSetting::get('email_traffic_smtp_port', 587) }},
                        enc: '{{ \App\Models\SystemSetting::get('email_traffic_smtp_encryption', 'tls') }}',
                        user: '{{ \App\Models\SystemSetting::get('email_traffic_smtp_username', 'traffic@agungtrans.co.id') }}',
                        pass: '{{ \App\Models\SystemSetting::get('email_traffic_smtp_password', '') }}',
                        fromEmail: '{{ \App\Models\SystemSetting::get('email_traffic_from_address', 'traffic@agungtrans.co.id') }}',
                        fromName: '{{ \App\Models\SystemSetting::get('email_traffic_from_name', 'PT Agung Trans - Traffic & Lapangan') }}',
                        testConn() {
                            this.isTesting = true;
                            this.testMsg = '';
                            fetch('{{ route('setting.test-smtp') }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                },
                                body: JSON.stringify({ 
                                    division: 'traffic',
                                    test_email: this.testRecipient,
                                    smtp_host: this.host,
                                    smtp_port: this.port,
                                    smtp_encryption: this.enc,
                                    smtp_username: this.user,
                                    smtp_password: this.pass,
                                    from_address: this.fromEmail,
                                    from_name: this.fromName
                                })
                            })
                            .then(res => res.json())
                            .then(data => {
                                this.isTesting = false;
                                this.testSuccess = data.success;
                                this.testMsg = data.message;
                            })
                            .catch(err => {
                                this.isTesting = false;
                                this.testSuccess = false;
                                this.testMsg = 'Gagal menghubungi endpoint: ' + err.message;
                            });
                        }
                    }">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-xl bg-sky-500/20 text-sky-700 flex items-center justify-center font-bold text-xs">
                                    <i data-lucide="navigation" class="w-4 h-4"></i>
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900">4. Divisi Traffic &amp; Armada Lapangan</h4>
                                    <p class="text-[11px] text-slate-500">Notifikasi Armada, Posisi Kargo, ETA, SPPB, &amp; Dispatch</p>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">SMTP 4 &bull; Traffic</span>
                        </div>
                        <div class="space-y-2.5 text-xs">
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Email Pengirim Resmi (From Address)</label>
                                <input type="email" name="email_traffic_from_address" x-model="fromEmail"
                                       value="{{ \App\Models\SystemSetting::get('email_traffic_from_address', 'traffic@agungtrans.co.id') }}" 
                                       placeholder="traffic@agungtrans.co.id" 
                                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-mono text-xs focus:ring-2 focus:ring-sky-500 focus:outline-none">
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Nama Pengirim (From Name)</label>
                                    <input type="text" name="email_traffic_from_name" x-model="fromName"
                                           value="{{ \App\Models\SystemSetting::get('email_traffic_from_name', 'PT Agung Trans - Traffic & Lapangan') }}" 
                                           placeholder="PT Agung Trans - Traffic & Lapangan" 
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:ring-2 focus:ring-sky-500 focus:outline-none">
                                </div>
                                <div>
                                    <label class="block font-semibold text-slate-700 mb-1">Reply-To Address</label>
                                    <input type="email" name="email_traffic_reply_to" 
                                           value="{{ \App\Models\SystemSetting::get('email_traffic_reply_to', 'traffic@agungtrans.co.id') }}" 
                                           placeholder="traffic@agungtrans.co.id" 
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-mono text-xs focus:ring-2 focus:ring-sky-500 focus:outline-none">
                                </div>
                            </div>
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Template Subjek Email</label>
                                <input type="text" name="email_traffic_subject" 
                                       value="{{ \App\Models\SystemSetting::get('email_traffic_subject', 'Update Status Kargo, Estimasi Kedatangan (ETA) & SPPB') }}" 
                                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:ring-2 focus:ring-sky-500 focus:outline-none">
                            </div>

                            <!-- Dedicated SMTP Server Divisi Traffic -->
                            <div class="pt-3 border-t border-sky-200/70">
                                <div class="flex items-center justify-between">
                                    <label class="flex items-center gap-2 cursor-pointer select-none">
                                        <input type="checkbox" name="email_traffic_smtp_custom" value="1" x-model="showSmtp" class="w-4 h-4 rounded text-sky-600 focus:ring-sky-500 border-slate-300">
                                        <span class="font-bold text-slate-800 text-[11px]">Dedicated SMTP Server Divisi Traffic</span>
                                    </label>
                                    <span class="text-[10px] font-semibold" :class="showSmtp ? 'text-sky-700' : 'text-slate-400'" x-text="showSmtp ? 'Dedicated SMTP Aktif' : 'Default .env'"></span>
                                </div>

                                <div x-show="showSmtp" x-transition class="mt-3 space-y-2.5 p-3.5 rounded-xl bg-white/95 border border-sky-200/80 shadow-xs">
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                        <div class="sm:col-span-2">
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Host *</label>
                                            <input type="text" name="email_traffic_smtp_host" x-model="host"
                                                   placeholder="smtp.gmail.com / mail.agungtrans.co.id" 
                                                   class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-sky-500 focus:outline-none">
                                        </div>
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">Port &amp; Enkripsi *</label>
                                            <div class="flex gap-1.5">
                                                <input type="number" name="email_traffic_smtp_port" x-model="port"
                                                       placeholder="587" 
                                                       class="w-16 px-2 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-sky-500 focus:outline-none">
                                                <select name="email_traffic_smtp_encryption" x-model="enc" class="flex-1 px-1.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-sky-500 focus:outline-none">
                                                    <option value="tls">TLS</option>
                                                    <option value="ssl">SSL</option>
                                                    <option value="none">None</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Username / Email Akun *</label>
                                            <input type="text" name="email_traffic_smtp_username" x-model="user"
                                                   placeholder="traffic@agungtrans.co.id" 
                                                   class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-sky-500 focus:outline-none">
                                        </div>
                                        <div>
                                            <label class="block font-semibold text-slate-700 text-[11px] mb-1">SMTP Password / App Password *</label>
                                            <div class="relative">
                                                <input :type="showPass ? 'text' : 'password'" name="email_traffic_smtp_password" x-model="pass"
                                                       placeholder="Kata sandi / App Password" 
                                                       class="w-full px-2.5 py-1.5 pr-8 rounded-lg border border-slate-200 bg-white font-mono text-[11px] focus:ring-2 focus:ring-sky-500 focus:outline-none">
                                                <button type="button" @click="showPass = !showPass" class="absolute inset-y-0 right-0 pr-2 flex items-center text-slate-400 hover:text-slate-600">
                                                    <span class="text-[10px] font-mono" x-text="showPass ? 'Hide' : 'Show'"></span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Bar Uji Coba Real-Time -->
                                    <div class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5 flex-1">
                                            <span class="text-[10px] text-slate-500 shrink-0">Tes Kirim Ke:</span>
                                            <input type="email" x-model="testRecipient" placeholder="Email tujuan uji coba" class="flex-1 max-w-xs px-2 py-1 rounded border border-slate-200 font-mono text-[10px] bg-slate-50 focus:bg-white focus:outline-none">
                                        </div>
                                        <button type="button" @click="testConn()" :disabled="isTesting" class="px-3 py-1 rounded-lg bg-sky-600 hover:bg-sky-700 disabled:opacity-50 text-white font-bold text-[11px] inline-flex items-center gap-1.5 transition-all shrink-0">
                                            <span x-show="isTesting" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                                            <i data-lucide="send" class="w-3 h-3" x-show="!isTesting"></i>
                                            <span x-text="isTesting ? 'Menguji...' : 'Tes Koneksi SMTP 4'"></span>
                                        </button>
                                    </div>
                                    <div x-show="testMsg" x-transition class="p-2.5 rounded-lg text-[11px] leading-relaxed" :class="testSuccess ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200'">
                                        <p class="font-bold" x-text="testSuccess ? '✓ Koneksi SMTP Traffic Sukses' : '✗ Gagal Terhubung ke SMTP'"></p>
                                        <p class="text-[10px] mt-0.5" x-text="testMsg"></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Rekening Bank Resmi Finance -->
                    <div class="lg:col-span-2 p-5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2">
                        <label class="block text-xs font-bold text-slate-800">Rekening Bank Resmi Finance (Tercantum pada Email Penagihan &amp; Faktur Klien)</label>
                        <p class="text-[11px] text-slate-500">Informasi rekening ini akan secara otomatis disisipkan ke dalam email penagihan resmi yang dikirimkan kepada klien.</p>
                        <textarea name="email_finance_bank_info" rows="2" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs focus:ring-2 focus:ring-sky-500 focus:outline-none">{{ \App\Models\SystemSetting::get('email_finance_bank_info', "Bank Mandiri Cabang Tanjung Perak: 141-00-9876543-2\nBank Central Asia (BCA) KCP Surabaya: 010-8899-771\nAtas Nama: PT GENIE LOGISTIK INDONESIA") }}</textarea>
                    </div>
                </div>
            </div>

            <!-- 3. RETENSI ARSIP 10 TAHUN & JADWAL BACKUP -->
            <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-sm">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-6">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                            <i data-lucide="archive" class="w-5 h-5 text-purple-600"></i>
                            <span>Backup Otomatis Harian &amp; Retensi 10 Tahun</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Kepatuhan regulasi penyimpanan arsip perpajakan (UU KUP No. 28/2007) dan dokumen pabean.</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-purple-50 text-purple-700 font-mono">
                        MoM Poin 11
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Masa Retensi Arsip Dokumen</label>
                        <div class="relative">
                            <input type="number" name="backup_retention_years" min="1" max="30"
                                   value="{{ \App\Models\SystemSetting::get('backup_retention_years', 10) }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-purple-500 focus:outline-none">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs text-slate-400 pointer-events-none">Tahun</span>
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1">Standar wajib: <strong>10 Tahun</strong> (Surat Jalan, Invoice, Dokumen Pabean).</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Waktu Eksekusi Backup Harian Otomatis</label>
                        <input type="text" name="backup_schedule_time" 
                               value="{{ \App\Models\SystemSetting::get('backup_schedule_time', '01:00 WIB') }}"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-purple-500 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">Dijalankan otomatis oleh background scheduler.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Status Manifest Retensi Aktif</label>
                        <div class="p-2.5 rounded-xl bg-purple-50/60 border border-purple-100 text-purple-800 text-xs font-mono">
                            Retensi s/d: <strong>{{ date('d F Y', strtotime('+10 years')) }}</strong>
                        </div>
                        <p class="text-[10px] text-slate-400 mt-1">storage/app/backups/archive_10yr/</p>
                    </div>
                </div>
            </div>

            <!-- 4. PENGATURAN DEPOSIT KLIEN -->
            <div class="bg-white rounded-3xl border border-slate-200/80 p-6 sm:p-8 shadow-sm">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100 mb-6">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                            <i data-lucide="wallet" class="w-5 h-5 text-amber-600"></i>
                            <span>Rekening Penampung Deposit Klien</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Penetapan rekening khusus escrow / dana talangan pabean yang disetorkan klien.</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-amber-50 text-amber-700 font-mono">
                        MoM Poin 5
                    </span>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Keterangan Rekening Penampung Deposit</label>
                    <input type="text" name="deposit_rekening_tujuan" 
                           value="{{ \App\Models\SystemSetting::get('deposit_rekening_tujuan', 'Bank Mandiri Escrow: 141-00-1122334-5 a.n PT GENIE LOGISTIK INDONESIA (ESCROW)') }}"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none">
                    <p class="text-[11px] text-slate-400 mt-1">Rekening ini otomatis disarankan saat staf menginput bukti setoran deposit baru dari klien.</p>
                </div>
            </div>

            <!-- Tombol Simpan -->
            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs transition-all active:scale-95 flex items-center gap-2 cursor-pointer">
                    <i data-lucide="save" class="w-4 h-4 text-emerald-400"></i>
                    <span>Simpan Seluruh Konfigurasi MoM</span>
                </button>
            </div>
        </form>

        <!-- Eksekusi Snapshot Manual Backup 10 Tahun (Emergency / On-Demand Action) -->
        <div class="bg-purple-50/60 rounded-3xl p-6 sm:p-8 border border-purple-200/80 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-6">
            <div>
                <h4 class="text-sm font-bold text-purple-900 flex items-center gap-2">
                    <i data-lucide="database-backup" class="w-4 h-4 text-purple-600"></i>
                    <span>Tindakan Langsung: Jalankan Snapshot Backup Database Sekarang</span>
                </h4>
                <p class="text-xs text-purple-800 mt-1.5 leading-relaxed max-w-2xl">
                    Ambil snapshot basis data dan perbarui berkas indeks manifest retensi 10 tahun seketika tanpa menunggu jadwal tengah malam.
                </p>
            </div>

            <form action="{{ route('setting.backup-now') }}" method="POST" data-confirm="Mulai proses backup database dan pengindeksan dokumen 10 tahun sekarang?">
                @csrf
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-purple-700 hover:bg-purple-800 text-white font-bold text-xs shadow-xs transition-all active:scale-95 whitespace-nowrap cursor-pointer flex items-center gap-1.5">
                    <i data-lucide="play" class="w-3.5 h-3.5"></i>
                    <span>Backup Database Sekarang</span>
                </button>
            </form>
        </div>
    </div>

    <!-- TAB: PENGATURAN TERPUSAT SELURUH MODUL & FITUR -->
    <div x-show="activeTab === 'feature_modules'" x-cloak class="space-y-6">
        <!-- Quick Links ke Konsol Spesialis -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
            <a href="{{ route('settings.roles.index') }}" class="p-4 rounded-2xl bg-white border border-slate-200/80 hover:border-sky-400 transition shadow-xs">
                <div class="text-xs font-bold text-slate-900">Master Peran RBAC</div>
                <div class="text-[11px] text-slate-500 mt-0.5">Kelola peran &amp; izin granular</div>
            </a>
            <a href="{{ route('settings.templates.index') }}" class="p-4 rounded-2xl bg-white border border-slate-200/80 hover:border-sky-400 transition shadow-xs">
                <div class="text-xs font-bold text-slate-900">Template Dokumen</div>
                <div class="text-[11px] text-slate-500 mt-0.5">Invoice, Quotation, Surat Jalan</div>
            </a>
            <a href="{{ route('config.index') }}" class="p-4 rounded-2xl bg-white border border-slate-200/80 hover:border-sky-400 transition shadow-xs">
                <div class="text-xs font-bold text-slate-900">Gateway CEISA 4.0</div>
                <div class="text-[11px] text-slate-500 mt-0.5">Kredensial DJBC, BTKI &amp; Sinkron</div>
            </a>
            <a href="{{ route('settings.mcp') }}" class="p-4 rounded-2xl bg-white border border-slate-200/80 hover:border-sky-400 transition shadow-xs">
                <div class="text-xs font-bold text-slate-900">MCP &amp; Asisten AI</div>
                <div class="text-[11px] text-slate-500 mt-0.5">Token integrasi AI &amp; HS Code</div>
            </a>
        </div>

        <form action="{{ route('setting.features.update') }}" method="POST" class="bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6 space-y-6 text-xs">
            @csrf
            <div class="border-b border-slate-100 pb-4">
                <h3 class="text-sm font-bold text-slate-900">Pusat Pengaturan Modul Bisnis Enterprise</h3>
                <p class="text-[11px] text-slate-500 mt-0.5">Seluruh parameter operasional Core Bisnis, Salesman Tracking, HRM, Finance/Accounting, dan CRM dikendalikan dari satu tempat.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Core Bisnis & Ekstraksi -->
                <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/60 space-y-3">
                    <h4 class="font-bold text-slate-900">1. Core Bisnis &amp; Ekstraksi Dokumen</h4>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="core_auto_dedup_items" value="1" {{ $featureSettings['core_auto_dedup_items'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Deduplikasi otomatis item kargo lintas dokumen (Invoice/PL/COO)</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="core_block_duplicate_bl" value="1" {{ $featureSettings['core_block_duplicate_bl'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Deteksi &amp; peringatkan B/L duplikat antar proyek</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="core_ai_extraction_enabled" value="1" {{ $featureSettings['core_ai_extraction_enabled'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Izinkan ekstraksi AI Hybrid pada dokumen scan</span>
                    </label>
                    <div>
                        <label class="flex items-center gap-2 cursor-pointer mb-2">
                            <input type="checkbox" name="document_require_review_approval" value="1" {{ $featureSettings['document_require_review_approval'] ? 'checked' : '' }} class="rounded text-sky-600">
                            <span>Wajibkan Approval Draft PIB/PEB (Customer atau SPV/Manager) sebelum penagihan/billing</span>
                        </label>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Default Free Time Kontainer (Hari)</label>
                        <input type="number" name="core_default_free_time_days" value="{{ $featureSettings['core_default_free_time_days'] }}" min="0" max="60" class="w-32 px-3 py-1.5 rounded-xl border border-slate-200">
                    </div>
                </div>

                <!-- Salesman Tracking & Absensi Lapangan -->
                <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/60 space-y-3">
                    <h4 class="font-bold text-slate-900">2. Salesman Tracking &amp; Absensi Lapangan</h4>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="hrm_allow_field_attendance" value="1" {{ $featureSettings['hrm_allow_field_attendance'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Izinkan absensi mode lapangan untuk tim SALES/FIELD/TRAFFIC/DO</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="hrm_block_mock_gps" value="1" {{ $featureSettings['hrm_block_mock_gps'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Tandai tidak valid jika terdeteksi Mock GPS</span>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Radius Geofence Klien (m)</label>
                            <input type="number" name="sales_geofence_radius_m" value="{{ $featureSettings['sales_geofence_radius_m'] }}" min="50" max="5000" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Interval Ping GPS (detik)</label>
                            <input type="number" name="sales_ping_interval_sec" value="{{ $featureSettings['sales_ping_interval_sec'] }}" min="10" max="600" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                    </div>
                </div>

                <!-- HRM & Payroll -->
                <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/60 space-y-3">
                    <h4 class="font-bold text-slate-900">3. HRM &amp; Penggajian</h4>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="hrm_payroll_auto_journal" value="1" {{ $featureSettings['hrm_payroll_auto_journal'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Posting jurnal payroll otomatis ke Buku Besar</span>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Dispensasi Keterlambatan (Menit)</label>
                            <input type="number" name="hrm_grace_period_minutes" value="{{ $featureSettings['hrm_grace_period_minutes'] }}" min="0" max="120" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Denda Telat / 10 Menit (Rp)</label>
                            <input type="number" name="hrm_late_fine_per_10m_idr" value="{{ $featureSettings['hrm_late_fine_per_10m_idr'] }}" min="0" step="1000" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tanggal Cut-Off Absensi</label>
                            <input type="number" name="hrm_cutoff_day" value="{{ $featureSettings['hrm_cutoff_day'] }}" min="1" max="28" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Jam Pulang WFO Sabtu</label>
                            <input type="text" name="hrm_saturday_end_time" value="{{ $featureSettings['hrm_saturday_end_time'] }}" placeholder="12:00" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Insentif WFO Sabtu (Rp)</label>
                            <input type="number" name="hrm_saturday_incentive_idr" value="{{ $featureSettings['hrm_saturday_incentive_idr'] }}" min="0" step="5000" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Lembur/Jam &amp; Uang Makan (>2j)</label>
                            <div class="flex gap-1.5">
                                <input type="number" name="hrm_overtime_hourly_idr" value="{{ $featureSettings['hrm_overtime_hourly_idr'] }}" min="0" step="1000" class="w-1/2 px-2 py-1.5 rounded-xl border border-slate-200" title="Insentif Lembur / Jam">
                                <input type="number" name="hrm_overtime_meal_idr" value="{{ $featureSettings['hrm_overtime_meal_idr'] }}" min="0" step="1000" class="w-1/2 px-2 py-1.5 rounded-xl border border-slate-200" title="Uang Makan Lembur >2 jam">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Finance, Accounting & CRM -->
                <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/60 space-y-3">
                    <h4 class="font-bold text-slate-900">4. Finance, Pajak (PPN/PPh), Accounting &amp; CRM</h4>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="finance_auto_lock_closed_period" value="1" {{ $featureSettings['finance_auto_lock_closed_period'] ? 'checked' : '' }} class="rounded text-sky-600">
                        <span>Kunci jurnal otomatis setelah tutup buku periode</span>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">TOP Invoice Default (Hari)</label>
                            <input type="number" name="finance_default_payment_terms_days" value="{{ $featureSettings['finance_default_payment_terms_days'] }}" min="0" max="180" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tarif PPN Umum (%)</label>
                            <input type="number" step="0.1" name="finance_ppn_rate_pct" value="{{ $featureSettings['finance_ppn_rate_pct'] }}" min="0" max="25" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tarif PPN Jasa Forwarding (%)</label>
                            <input type="number" step="0.1" name="finance_ppn_jasa_rate_pct" value="{{ $featureSettings['finance_ppn_jasa_rate_pct'] }}" min="0" max="25" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tarif PPh 23 Jasa (%)</label>
                            <input type="number" step="0.1" name="finance_pph23_rate_pct" value="{{ $featureSettings['finance_pph23_rate_pct'] }}" min="0" max="25" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tarif PPh Final / Alternatif (%)</label>
                            <input type="number" step="0.1" name="finance_pph_final_rate_pct" value="{{ $featureSettings['finance_pph_final_rate_pct'] }}" min="0" max="25" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Min. Surat Kuasa PPJK (Hari)</label>
                            <input type="number" name="crm_surat_kuasa_min_days" value="{{ $featureSettings['crm_surat_kuasa_min_days'] }}" min="0" max="365" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                        <div class="col-span-2">
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Maks. Diskon Tanpa Approval (%)</label>
                            <input type="number" step="0.5" name="crm_max_discount_without_approval_pct" value="{{ $featureSettings['crm_max_discount_without_approval_pct'] }}" min="0" max="100" class="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                        </div>
                    </div>
                </div>

                <!-- Integrasi Google Calendar OAuth -->
                <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/60 space-y-3 md:col-span-2">
                    <h4 class="font-bold text-slate-900">5. Integrasi Google Calendar (OAuth 2.0)</h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Google OAuth Client ID</label>
                            <input type="text" name="google_calendar_client_id" value="{{ $featureSettings['google_calendar_client_id'] }}" placeholder="xxx.apps.googleusercontent.com" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Google OAuth Client Secret</label>
                            <input type="password" name="google_calendar_client_secret" value="{{ $featureSettings['google_calendar_client_secret'] }}" placeholder="GOCSPX-..." class="w-full px-3 py-1.5 rounded-xl border border-slate-200 font-mono">
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-500">Redirect URI: <code class="bg-slate-200/70 px-1.5 py-0.5 rounded">{{ route('calendar.google.callback') }}</code></p>
                </div>

                <!-- Integrasi Radar Live Pelayaran (AIS) & Penerbangan (ADS-B / Flight Status) -->
                <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/60 space-y-3 md:col-span-2">
                    <h4 class="font-bold text-slate-900">6. Live Radar Tracking Pelayaran (AIS) &amp; Penerbangan (ADS-B / Flight API)</h4>
                    <p class="text-[11px] text-slate-500">Pelayaran laut menggunakan <code class="bg-slate-200/70 px-1 rounded">ais.openwaters.io</code> (Open API gratis tanpa kunci untuk bendera kapal, posisi &amp; ETA) dan penerbangan menggunakan <code class="bg-slate-200/70 px-1 rounded">api.adsb.lol</code> &amp; <code class="bg-slate-200/70 px-1 rounded">OpenSky Network</code> tanpa kunci.</p>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Provider Marine AIS</label>
                            <select name="radar_ais_provider" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 bg-white">
                                <option value="openwaters" {{ $featureSettings['radar_ais_provider'] === 'openwaters' ? 'selected' : '' }}>Open Waters AIS (GRATIS — Tanpa API Key)</option>
                                <option value="aisstream" {{ $featureSettings['radar_ais_provider'] === 'aisstream' ? 'selected' : '' }}>AISStream.io (Legacy WebSocket)</option>
                                <option value="datalastic" {{ $featureSettings['radar_ais_provider'] === 'datalastic' ? 'selected' : '' }}>Datalastic Maritime API</option>
                                <option value="vesselfinder" {{ $featureSettings['radar_ais_provider'] === 'vesselfinder' ? 'selected' : '' }}>VesselFinder API</option>
                                <option value="myshiptracking" {{ $featureSettings['radar_ais_provider'] === 'myshiptracking' ? 'selected' : '' }}>MyShipTracking API</option>
                                <option value="custom" {{ $featureSettings['radar_ais_provider'] === 'custom' ? 'selected' : '' }}>Custom AIS REST Endpoint</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Endpoint URL Marine AIS</label>
                            <input type="url" name="radar_ais_api_url" value="{{ $featureSettings['radar_ais_api_url'] }}" placeholder="https://ais.openwaters.io (Gratis Tanpa Key)" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Marine AIS API Key / Token</label>
                            <input type="password" name="radar_ais_api_key" value="{{ $featureSettings['radar_ais_api_key'] }}" placeholder="API Key Provider AIS" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Flight Status API URL (Opsional)</label>
                            <input type="url" name="radar_flight_api_url" value="{{ $featureSettings['radar_flight_api_url'] }}" placeholder="https://api.aviationstack.com/v1/flights" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Flight Status API Key (Opsional)</label>
                            <input type="password" name="radar_flight_api_key" value="{{ $featureSettings['radar_flight_api_key'] }}" placeholder="AviationStack / AirLabs Key" class="w-full px-3 py-1.5 rounded-xl border border-slate-200 font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">OpenSky Username / Password (Opsional)</label>
                            <div class="grid grid-cols-2 gap-1.5">
                                <input type="text" name="radar_opensky_username" value="{{ $featureSettings['radar_opensky_username'] }}" placeholder="User" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 font-mono">
                                <input type="password" name="radar_opensky_password" value="{{ $featureSettings['radar_opensky_password'] }}" placeholder="Pass" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 font-mono">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end pt-2">
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs cursor-pointer">
                    Simpan Pengaturan Seluruh Fitur
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
