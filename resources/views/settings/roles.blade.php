@extends('layouts.app')

@section('title', 'Roles & Permissions (RBAC)')

@section('content')
<script>
window.roleCockpitApp = function roleCockpitApp() {
    return {
        activeTab: 'roles',
        showGuide: true,
        showCreateModal: false,
        showMemberRoleModal: false,
        showAddMemberModal: false,
        
        editingRole: null,
        editFormAction: '{{ route('settings.roles.store') }}',
        formRoleName: '',
        formRoleCode: '',
        formRoleDesc: '',
        
        searchPermission: '',
        selectedPermissions: [],
        
        editingMember: null,
        memberRoleAction: '',
        memberSelectedRoleId: '',

        openCreateModal() {
            this.editingRole = null;
            this.editFormAction = '{{ route('settings.roles.store') }}';
            this.formRoleName = '';
            this.formRoleCode = '';
            this.formRoleDesc = '';
            this.selectedPermissions = [];
            this.showCreateModal = true;
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        openEditModal(role, actionUrl, permIds) {
            this.editingRole = role;
            this.editFormAction = actionUrl;
            this.formRoleName = role.name;
            this.formRoleCode = role.code;
            this.formRoleDesc = role.description || '';
            this.selectedPermissions = permIds.map(String);
            this.showCreateModal = true;
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        openChangeRoleModal(member, actionUrl, currentRoleId) {
            this.editingMember = member;
            this.memberRoleAction = actionUrl;
            this.memberSelectedRoleId = currentRoleId;
            this.showMemberRoleModal = true;
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        toggleSinglePermission(id) {
            const strId = String(id);
            if (this.selectedPermissions.includes(strId)) {
                this.selectedPermissions = this.selectedPermissions.filter(i => i !== strId);
            } else {
                this.selectedPermissions.push(strId);
            }
        },

        toggleCategory(categoryIds) {
            const strIds = categoryIds.map(String);
            const allSelected = strIds.every(id => this.selectedPermissions.includes(id));
            if (allSelected) {
                this.selectedPermissions = this.selectedPermissions.filter(id => !strIds.includes(id));
            } else {
                strIds.forEach(id => {
                    if (!this.selectedPermissions.includes(id)) {
                        this.selectedPermissions.push(id);
                    }
                });
            }
        }
    };
};

document.addEventListener('alpine:init', () => {
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('roleCockpitApp', window.roleCockpitApp);
    }
});
if (window.Alpine && typeof window.Alpine.data === 'function') {
    window.Alpine.data('roleCockpitApp', window.roleCockpitApp);
}
</script>

<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="roleCockpitApp()">

    <!-- ===================================================== -->
    <!-- 1. TOOLBAR / PAGE HEADER (macOS Sonoma Toolbar Style)  -->
    <!-- ===================================================== -->
    <x-module-header
        title="Roles & Permissions (RBAC)"
        subtitle="Kendalikan otoritas hak akses staf operasional dan klien AI pabean secara tersentralisasi dan granular."
        badge="Multi-Tenant"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Pengaturan', 'url' => route('setting.index')],
            ['label' => 'Roles & Permissions (RBAC)'],
        ]"
    >
        <x-slot name="actions">
            @canany(['setting.role.manage', 'setting.manage'])
            <button type="button"
                    @click="openCreateModal()"
                    class="btn-apple-filled min-h-[44px] sm:min-h-[38px] cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i>
                <span>Buat Role Custom</span>
            </button>
            @endcanany
        </x-slot>
    </x-module-header>

    <!-- ===================================================== -->
    <!-- 2. UNIFIED SEAMLESS METRIC STRIP                      -->
    <!-- ===================================================== -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] overflow-hidden">
        <!-- Tile 1: Total Role -->
        <div class="p-4 sm:p-5 flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between">
                <span class="text-[11px] tracking-normal font-semibold text-slate-500 dark:text-slate-400">Total Peran (Roles)</span>
                <i data-lucide="shield" class="w-4 h-4 text-[#0284c7] dark:text-[#38bdf8]" aria-hidden="true"></i>
            </div>
            <div class="flex items-baseline justify-between gap-2">
                <span class="text-2xl font-bold tabular-nums text-slate-900 dark:text-white tracking-tight">{{ $roles->count() }}</span>
                <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Preset &amp; Custom</span>
            </div>
        </div>

        <!-- Tile 2: Anggota Tim Aktif -->
        <div class="p-4 sm:p-5 flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between">
                <span class="text-[11px] tracking-normal font-semibold text-slate-500 dark:text-slate-400">Anggota Tim Terdaftar</span>
                <i data-lucide="users" class="w-4 h-4 text-emerald-600 dark:text-emerald-400" aria-hidden="true"></i>
            </div>
            <div class="flex items-baseline justify-between gap-2">
                <span class="text-2xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400 tracking-tight">{{ $members->count() }}</span>
                <span class="text-[11px] font-medium text-emerald-700 dark:text-emerald-400">Pengguna Aktif</span>
            </div>
        </div>

        <!-- Tile 3: Cakupan Permissions -->
        <div class="p-4 sm:p-5 flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between">
                <span class="text-[11px] tracking-normal font-semibold text-slate-500 dark:text-slate-400">Cakupan Izin Granular</span>
                <i data-lucide="key" class="w-4 h-4 text-indigo-600 dark:text-indigo-400" aria-hidden="true"></i>
            </div>
            <div class="flex items-baseline justify-between gap-2">
                <span class="text-2xl font-bold tabular-nums text-indigo-600 dark:text-indigo-400 tracking-tight">{{ collect($permissions)->flatten(1)->count() }}</span>
                <span class="text-[11px] font-medium text-indigo-600 dark:text-indigo-400 tabular-nums">{{ $permissions->count() }} Modul Sistem</span>
            </div>
        </div>

        <!-- Tile 4: Status Proteksi Keamanan -->
        <div class="p-4 sm:p-5 flex flex-col justify-between gap-2">
            <div class="flex items-center justify-between">
                <span class="text-[11px] tracking-normal font-semibold text-slate-500 dark:text-slate-400">Tingkat Proteksi</span>
                <i data-lucide="lock" class="w-4 h-4 text-purple-600 dark:text-purple-400" aria-hidden="true"></i>
            </div>
            <div class="flex items-baseline justify-between gap-2">
                <span class="text-base sm:text-lg font-bold text-purple-700 dark:text-purple-400">RBAC Controller</span>
                <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Dual-Control</span>
            </div>
        </div>
    </div>

    <!-- ===================================================== -->
    <!-- 3. SEGMENTED NAVIGATION & VIEW SWITCHER               -->
    <!-- ===================================================== -->
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-black/5 dark:border-white/5 pb-3">
        <div class="overflow-x-auto pb-1 scrollbar-none">
            <div class="inline-flex p-1 rounded-[10px] bg-black/[0.04] dark:bg-white/[0.06] border border-black/5 dark:border-white/10 text-[12px] font-medium whitespace-nowrap">
                <button type="button" 
                        @click="activeTab = 'roles'"
                        :class="activeTab === 'roles' ? 'bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-bold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white'"
                        class="min-h-[44px] sm:min-h-[34px] px-3.5 py-1.5 rounded-[8px] transition-colors flex items-center gap-2 cursor-pointer">
                    <i data-lucide="shield" class="w-3.5 h-3.5 text-[#0284c7]" aria-hidden="true"></i>
                    <span>Daftar Peran (Roles)</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold bg-[#0284c7]/10 text-[#0284c7] tabular-nums">{{ $roles->count() }}</span>
                </button>

                <button type="button" 
                        @click="activeTab = 'members'"
                        :class="activeTab === 'members' ? 'bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-bold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white'"
                        class="min-h-[44px] sm:min-h-[34px] px-3.5 py-1.5 rounded-[8px] transition-colors flex items-center gap-2 cursor-pointer">
                    <i data-lucide="users" class="w-3.5 h-3.5 text-[#34C759]" aria-hidden="true"></i>
                    <span>Anggota Tim &amp; Pengguna</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] tabular-nums">{{ $members->count() }}</span>
                </button>

                <button type="button" 
                        @click="activeTab = 'matrix'"
                        :class="activeTab === 'matrix' ? 'bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-bold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white'"
                        class="min-h-[44px] sm:min-h-[34px] px-3.5 py-1.5 rounded-[8px] transition-colors flex items-center gap-2 cursor-pointer">
                    <i data-lucide="grid" class="w-3.5 h-3.5 text-[#5856D6]" aria-hidden="true"></i>
                    <span>Matriks Akses RBAC</span>
                </button>
            </div>
        </div>

        <button type="button" 
                @click="showGuide = !showGuide"
                aria-label="Tampilkan atau sembunyikan panduan otoritas"
                class="btn-apple-plain min-h-[44px] sm:min-h-[34px] text-[12px] cursor-pointer">
            <i data-lucide="info" class="w-3.5 h-3.5" aria-hidden="true"></i>
            <span x-text="showGuide ? 'Sembunyikan Panduan' : 'Tampilkan Panduan Otoritas'"></span>
        </button>
    </div>

    <!-- Interactive Callout: Panduan RBAC -->
    <div x-show="showGuide" x-transition class="rounded-2xl bg-sky-50/70 dark:bg-sky-950/20 border-l-4 border-[#0284c7] border-y border-r border-black/[0.06] dark:border-white/[0.08] p-4 sm:p-5 space-y-3">
        <div class="flex items-center gap-2">
            <i data-lucide="info" class="w-4 h-4 text-[#0284c7] dark:text-[#38bdf8]" aria-hidden="true"></i>
            <h2 class="text-xs font-bold tracking-normal text-[#0284c7] dark:text-[#38bdf8]">Panduan Tingkat Otoritas Hak Akses Peran</h2>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] text-[12px]">
            <div class="p-3.5 space-y-1">
                <span class="font-bold text-[#0284c7] dark:text-[#38bdf8]">Pimpinan &amp; Administrator</span>
                <p class="text-slate-600 dark:text-slate-300 leading-relaxed text-[11px]">Memiliki hak akses penuh tanpa batasan terhadap seluruh modul bisnis, laporan laba rugi, CEISA, dan approval pabean.</p>
            </div>
            <div class="p-3.5 space-y-1">
                <span class="font-bold text-emerald-700 dark:text-emerald-400">Tim Dokumen PPJK</span>
                <p class="text-slate-600 dark:text-slate-300 leading-relaxed text-[11px]">Mengelola pengapalan, ekstraksi packing list, draft PIB/PEB, dan pengajuan submit respon dokumen ke CEISA 4.0.</p>
            </div>
            <div class="p-3.5 space-y-1">
                <span class="font-bold text-amber-700 dark:text-amber-400">Keuangan &amp; Kasir</span>
                <p class="text-slate-600 dark:text-slate-300 leading-relaxed text-[11px]">Mengelola piutang invoice, pembayaran hutang vendor pelayaran/truk, rekonsiliasi kas &amp; bank, dan rekap pajak.</p>
            </div>
            <div class="p-3.5 space-y-1">
                <span class="font-bold text-purple-700 dark:text-purple-400">Tim Traffic Lapangan</span>
                <p class="text-slate-600 dark:text-slate-300 leading-relaxed text-[11px]">Memantau fisik kontainer pelabuhan, pendampingan behandle jalur merah, koordinasi supir truk, dan upload Surat Jalan.</p>
            </div>
        </div>
    </div>

    <!-- ===================================================== -->
    <!-- TAB 1: DAFTAR ROLE CARDS                              -->
    <!-- ===================================================== -->
    <div x-show="activeTab === 'roles'" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach ($roles as $role)
                @php
                    $isPreset = in_array($role->code, ['R-ADM', 'R-OWN', 'R-DOC-SPV', 'R-FIN']);
                    $permIds = $role->permissions->pluck('id')->toArray();
                    $userCount = $role->users->count();
                @endphp
                <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 flex flex-col justify-between gap-4 hover:border-[#0284c7]/30 transition-colors">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="text-[16px] font-bold text-black dark:text-white">{{ $role->name }}</h3>
                                </div>
                                <div class="flex items-center gap-2 mt-1">
                                    <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded-[6px] bg-black/[0.05] dark:bg-white/[0.08] text-black/70 dark:text-white/70">
                                        {{ $role->code }}
                                    </span>
                                    @if ($isPreset)
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-[#0284c7]/10 text-[#0284c7]">
                                            Preset Sistem
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-[#AF52DE]/10 text-[#AF52DE]">
                                            Role Custom
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <span class="text-[11px] font-semibold text-black/50 dark:text-white/50 bg-black/[0.04] dark:bg-white/[0.06] px-2.5 py-1 rounded-[8px]">
                                {{ $userCount }} Staf
                            </span>
                        </div>

                        <p class="text-[12px] text-black/60 dark:text-white/60 leading-relaxed">
                            {{ $role->description ?? 'Peran operasional sistem kepabeanan & logistik GENIE.' }}
                        </p>

                        <!-- Permissions summary chips -->
                        <div class="pt-2 border-t border-black/5 dark:border-white/5">
                            <span class="text-[11px] font-bold text-black/40 dark:text-white/40 block mb-1.5 uppercase">
                                Izin Akses Aktif ({{ count($permIds) }})
                            </span>
                            <div class="flex flex-wrap gap-1 max-h-24 overflow-y-auto">
                                @forelse($role->permissions->take(8) as $p)
                                    <span class="px-2 py-0.5 bg-black/[0.04] dark:bg-white/[0.06] rounded-[6px] text-[11px] font-mono text-black/70 dark:text-white/70 truncate max-w-[140px]" title="{{ $p->name }}">
                                        {{ $p->code }}
                                    </span>
                                @empty
                                    <span class="text-black/40 dark:text-white/40 italic text-[11px]">Belum ada hak akses terhubung</span>
                                @endforelse
                                @if(count($permIds) > 8)
                                    <span class="px-2 py-0.5 bg-[#0284c7]/10 rounded-[6px] text-[11px] font-bold text-[#0284c7]">
                                        +{{ count($permIds) - 8 }} lainnya
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Card Actions -->
                    @canany(['setting.role.manage', 'setting.manage'])
                    <div class="pt-3 border-t border-black/5 dark:border-white/5 flex items-center justify-between gap-2">
                        <button type="button" 
                                @click="openEditModal({{ json_encode($role) }}, '{{ route('settings.roles.update', $role->id) }}', {{ json_encode($permIds) }})"
                                class="btn-apple-tinted !h-9 !px-3 !text-[11px] cursor-pointer">
                            <i data-lucide="edit-3" class="w-3.5 h-3.5" aria-hidden="true"></i>
                            <span>Atur Hak Akses</span>
                        </button>

                        @if(!$isPreset)
                        <x-action-menu size="sm" :width="175" title="Opsi Role">
                            <form action="{{ route('settings.roles.destroy', $role->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Apakah Anda yakin ingin menghapus role custom ini?', { isDanger: true, confirmText: 'Ya, Hapus' });">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="action-menu-item-danger">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                    <span>Hapus Role</span>
                                </button>
                            </form>
                        </x-action-menu>
                        @endif
                    </div>
                    @endcanany
                </div>
            @endforeach
        </div>
    </div>

    <!-- ===================================================== -->
    <!-- TAB 2: ANGGOTA TIM & PENGGUNA                         -->
    <!-- ===================================================== -->
    <div x-show="activeTab === 'members'" class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden flex flex-col space-y-4">
        <div class="p-4 sm:p-5 border-b border-black/5 dark:border-white/5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h3 class="text-[14px] font-bold text-black dark:text-white">Daftar Anggota Tim &amp; Otoritas Peran</h3>
                <p class="text-[12px] text-black/50 dark:text-white/50 mt-0.5">Kelola penugasan peran bagi staf operasional, tim dokumen, dan finance.</p>
            </div>
            @canany(['setting.role.manage', 'setting.manage'])
            <button type="button" 
                    @click="showAddMemberModal = true"
                    class="btn-apple-filled min-h-[44px] sm:min-h-[38px] text-[12px] cursor-pointer">
                <i data-lucide="user-plus" class="w-4 h-4" aria-hidden="true"></i>
                <span>Daftarkan Anggota Baru</span>
            </button>
            @endcanany
        </div>

        <div class="table-responsive flex-1">
            <table class="w-full text-left text-[13px]">
                <thead class="text-[11px] font-semibold text-black/50 dark:text-white/50 tracking-normal bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/5 dark:border-white/10">
                    <tr>
                        <th class="p-3.5">Nama & Kontak</th>
                        <th class="p-3.5">Jabatan / Departemen</th>
                        <th class="p-3.5">Peran Aktif</th>
                        <th class="p-3.5">Status Akun</th>
                        <th class="p-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/5 dark:divide-white/5">
                    @forelse($members as $m)
                    @php $firstRole = $m->roles->first(); @endphp
                    <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                        <td class="p-3.5">
                            <div class="font-bold text-black dark:text-white">{{ $m->name }}</div>
                            <div class="text-[11px] text-black/45 dark:text-white/45 font-mono">{{ $m->email }}{{ $m->phone ? ' / ' . $m->phone : '' }}</div>
                        </td>
                        <td class="p-3.5 text-black/80 dark:text-white/80">
                            <div class="font-medium">{{ $m->job_title ?? 'Staf Operasional' }}</div>
                            <div class="text-[11px] text-black/45 dark:text-white/45">{{ $m->department ?? 'Operasional Logistik' }}</div>
                        </td>
                        <td class="p-3.5">
                            @if($firstRole)
                                <span class="px-2.5 py-1 rounded-[6px] text-[11px] font-bold bg-[#0284c7]/10 text-[#0284c7] font-mono">
                                    [{{ $firstRole->code }}] {{ $firstRole->name }}
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded-[4px] text-[11px] bg-black/[0.05] dark:bg-white/[0.08] text-black/45 dark:text-white/45 italic">Belum Ada Peran</span>
                            @endif
                        </td>
                        <td class="p-3.5">
                            @if($m->is_active)
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158]">Aktif</span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-black/[0.08] dark:bg-white/[0.1] text-black/50 dark:text-white/50">Non-Aktif</span>
                            @endif
                        </td>
                        <td class="p-3.5 text-right whitespace-nowrap">
                            @canany(['setting.role.manage', 'setting.manage'])
                            <div class="inline-flex items-center justify-end gap-1.5">
                                <button type="button" 
                                        @click="openChangeRoleModal({{ json_encode($m) }}, '{{ route('settings.roles.members.role', $m->id) }}', '{{ $firstRole?->id ?? '' }}')"
                                        class="btn-apple-tinted !h-8 !px-2.5 !text-[11px] cursor-pointer">
                                    Ubah Peran
                                </button>
                                @if($m->email !== 'admin@agungtrans.co.id' && $m->id !== auth()->id())
                                <x-action-menu size="sm" :width="175" title="Opsi Anggota">
                                    <form action="{{ route('settings.roles.members.destroy', $m->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus anggota tim ini?', { isDanger: true, confirmText: 'Ya, Hapus' });">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="action-menu-item-danger">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                            <span>Hapus Anggota</span>
                                        </button>
                                    </form>
                                </x-action-menu>
                                @endif
                            </div>
                            @else
                            <span class="text-[11px] text-black/40 dark:text-white/40">Hanya Baca</span>
                            @endcanany
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="p-8 text-center text-black/40 dark:text-white/40">Belum ada anggota tim terdaftar.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- ===================================================== -->
    <!-- TAB 3: MATRIKS AKSES RBAC (Matrix Table)              -->
    <!-- ===================================================== -->
    <div x-show="activeTab === 'matrix'" class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden space-y-4 p-5">
        <div>
            <h3 class="text-[14px] font-bold text-black dark:text-white">Matriks Hak Akses Granular Seluruh Peran (Role vs Permission)</h3>
            <p class="text-[12px] text-black/50 dark:text-white/50 mt-0.5">Tinjau hak akses yang dimiliki tiap peran di seluruh modul sistem kepabeanan, logistik, dan finance.</p>
        </div>

        <div class="table-responsive border border-black/5 dark:border-white/10 rounded-[12px]">
            <table class="w-full text-left text-[12px]">
                <thead class="bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/5 dark:border-white/10 text-black dark:text-white font-bold">
                    <tr>
                        <th class="p-3 min-w-[240px]">Modul & Izin Sistem</th>
                        @foreach($roles as $r)
                        <th class="p-3 text-center min-w-[100px] border-l border-black/5 dark:border-white/10">
                            <span class="block font-bold text-black dark:text-white font-mono">{{ $r->code }}</span>
                            <span class="text-[11px] font-normal text-black/50 dark:text-white/50 block truncate max-w-[100px]">{{ $r->name }}</span>
                        </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/5 dark:divide-white/5">
                    @foreach($permissions as $module => $perms)
                    <tr class="bg-black/[0.03] dark:bg-white/[0.04] font-bold text-black dark:text-white">
                        <td colspan="{{ $roles->count() + 1 }}" class="p-2.5 text-[11px] uppercase tracking-wider text-[#0284c7]">
                            <span class="inline-flex items-center gap-1.5"><i data-lucide="folder" class="w-3.5 h-3.5"></i><span>Modul: {{ $module }}</span></span>
                        </td>
                    </tr>
                    @foreach($perms as $p)
                    <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                        <td class="p-2.5 font-medium text-black/80 dark:text-white/80">
                            <div>{{ $p->name }}</div>
                            <code class="text-[11px] text-black/40 dark:text-white/40 font-mono">{{ $p->code }}</code>
                        </td>
                        @foreach($roles as $r)
                        @php $hasPerm = $r->hasPermission($p->code); @endphp
                        <td class="p-2.5 text-center border-l border-black/5 dark:border-white/5">
                            @if($hasPerm)
                                <span class="w-5 h-5 rounded-full bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] inline-flex items-center justify-center font-bold text-xs" title="Diizinkan"><i data-lucide="check" class="w-3.5 h-3.5"></i></span>
                            @else
                                <span class="text-black/20 dark:text-white/20 font-mono text-xs" title="Tidak Memiliki Akses">-</span>
                            @endif
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- ===================================================== -->
    <!-- MODAL 1: BUAT / EDIT ROLE & PERMISSIONS               -->
    <!-- ===================================================== -->
    <div x-show="showCreateModal" 
         @keydown.escape.window="showCreateModal = false"
         role="dialog"
         aria-modal="true"
         aria-label="Kelola Peran dan Hak Akses"
         x-cloak 
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         x-transition>
        <div @click="showCreateModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full app-modal-dialog max-h-[92vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-6 pb-24 sm:pb-6 text-[13px] space-y-5">
            
            <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
                <div class="flex items-center space-x-2">
                    <div class="w-8 h-8 rounded-[10px] bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center">
                        <i data-lucide="shield" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-[16px] font-bold text-black dark:text-white" x-text="editingRole ? 'Edit Peran: ' + editingRole.name : 'Buat Role Custom Baru'"></h3>
                        <p class="text-[11px] text-black/50 dark:text-white/50">Tentukan nama peran dan pilih hak akses spesifik yang diizinkan.</p>
                    </div>
                </div>
                <button type="button" @click="showCreateModal = false" aria-label="Tutup Modal Role" class="p-2 rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>

            <form :action="editFormAction" method="POST" class="space-y-4">
                @csrf
                <template x-if="editingRole">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="role_form_name" class="block text-[12px] font-semibold text-black dark:text-white mb-1">
                            Nama Peran (Role Name) <span class="text-[#FF3B30]">*</span>
                        </label>
                        <input id="role_form_name"
                               type="text" 
                               name="name" 
                               x-model="formRoleName" 
                               required 
                               placeholder="Contoh: Operasional Impor Laut" 
                               class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                    </div>
                    <div>
                        <label for="role_form_code" class="block text-[12px] font-semibold text-black dark:text-white mb-1">
                            Kode Peran (Role Code)
                        </label>
                        <input id="role_form_code"
                               type="text" 
                               name="code" 
                               x-model="formRoleCode" 
                               :disabled="editingRole !== null"
                               placeholder="Contoh: R-SEAOPS" 
                               class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] font-mono uppercase focus:outline-none focus:border-[#0284c7] disabled:opacity-50">
                    </div>
                </div>

                <div>
                    <label for="role_form_desc" class="block text-[12px] font-semibold text-black dark:text-white mb-1">
                        Deskripsi Tanggung Jawab
                    </label>
                    <textarea id="role_form_desc"
                              name="description" 
                              x-model="formRoleDesc" 
                              rows="2" 
                              placeholder="Deskripsi tugas dan tanggung jawab peran..." 
                              class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]"></textarea>
                </div>

                <!-- Permission Selector with Filter Search -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label for="role_perm_search" class="text-[12px] font-semibold text-black dark:text-white">
                            Pilih Hak Akses Granular (Permissions)
                        </label>
                        <input id="role_perm_search"
                               type="text" 
                               x-model="searchPermission" 
                               placeholder="Cari izin..." 
                               class="px-2.5 py-1.5 rounded-[8px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[11px] w-44">
                    </div>

                    <div class="border border-black/10 dark:border-white/10 rounded-[12px] max-h-60 overflow-y-auto divide-y divide-black/5 dark:divide-white/5 p-2 bg-black/[0.02] dark:bg-white/[0.02]">
                        @foreach($permissions as $module => $perms)
                        @php $moduleIds = $perms->pluck('id')->toArray(); @endphp
                        <div class="py-2.5 px-2">
                            <div class="flex items-center justify-between mb-1.5 pb-1 border-b border-black/5 dark:border-white/5">
                                <span class="font-bold text-[11px] text-[#0284c7] uppercase inline-flex items-center gap-1.5"><i data-lucide="folder" class="w-3.5 h-3.5"></i><span>{{ $module }}</span></span>
                                <button type="button" 
                                        @click="toggleCategory({{ json_encode($moduleIds) }})" 
                                        class="text-[11px] text-[#0284c7] hover:underline font-semibold cursor-pointer">
                                    Pilih/Batal Semua
                                </button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 mt-1">
                                @foreach($perms as $p)
                                <label x-show="!searchPermission || '{{ strtolower($p->name . ' ' . $p->code) }}'.includes(searchPermission.toLowerCase())" 
                                       class="flex items-start space-x-2 text-[12px] text-black/80 dark:text-white/80 p-1.5 rounded-[8px] hover:bg-white dark:hover:bg-[#2C2C2E] transition-colors cursor-pointer">
                                    <input type="checkbox" 
                                           name="permissions[]" 
                                           value="{{ $p->id }}" 
                                           :checked="selectedPermissions.includes('{{ $p->id }}')"
                                           @change="toggleSinglePermission('{{ $p->id }}')"
                                           class="rounded text-[#0284c7] focus:ring-[#0284c7] mt-0.5">
                                    <div>
                                        <div class="font-semibold text-black dark:text-white text-[11px]">{{ $p->name }}</div>
                                        <code class="text-[11px] text-black/40 dark:text-white/40 font-mono">{{ $p->code }}</code>
                                    </div>
                                </label>
                                @endforeach
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>

                <div class="pt-3 border-t border-black/5 dark:border-white/5 flex items-center justify-end space-x-2">
                    <button type="button" 
                            @click="showCreateModal = false" 
                            class="btn-apple-gray !h-9 text-[12px]">
                        Batal
                    </button>
                    <button type="submit" 
                            class="btn-apple-filled !h-9 text-[12px]">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Simpan Peran & Hak Akses</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===================================================== -->
    <!-- MODAL 2: UBAH PERAN ANGGOTA TIM                       -->
    <!-- ===================================================== -->
    <div x-show="showMemberRoleModal" 
         @keydown.escape.window="showMemberRoleModal = false"
         role="dialog"
         aria-modal="true"
         aria-label="Ubah Peran Anggota"
         x-cloak 
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         x-transition>
        <div @click="showMemberRoleModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full app-modal-dialog-sm max-h-[92vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-6 pb-24 sm:pb-6 text-[13px] space-y-4">
            
            <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
                <div class="flex items-center space-x-2">
                    <div class="w-8 h-8 rounded-[10px] bg-[#34C759]/10 text-[#34C759] flex items-center justify-center">
                        <i data-lucide="user-check" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-[16px] font-bold text-black dark:text-white">Ubah Peran Anggota</h3>
                        <p class="text-[11px] text-black/50 dark:text-white/50" x-text="editingMember ? editingMember.name : ''"></p>
                    </div>
                </div>
                <button type="button" @click="showMemberRoleModal = false" aria-label="Tutup Modal Ubah Peran" class="p-2 rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>

            <form :action="memberRoleAction" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="_method" value="PUT">

                <div>
                    <label for="member_change_role_id" class="block text-[12px] font-semibold text-black dark:text-white mb-1">
                        Pilih Peran Baru (Role) <span class="text-[#FF3B30]">*</span>
                    </label>
                    <select id="member_change_role_id"
                            name="role_id" 
                            x-model="memberSelectedRoleId" 
                            required 
                            class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                        @foreach($roles as $r)
                        <option value="{{ $r->id }}">[{{ $r->code }}] {{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="pt-3 border-t border-black/5 dark:border-white/5 flex items-center justify-end space-x-2">
                    <button type="button" 
                            @click="showMemberRoleModal = false" 
                            class="btn-apple-gray min-h-[44px] sm:min-h-[36px] text-[12px] cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" 
                            class="btn-apple-filled min-h-[44px] sm:min-h-[36px] text-[12px] cursor-pointer">
                        <i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>
                        <span>Perbarui Peran Anggota</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===================================================== -->
    <!-- MODAL 3: DAFTARKAN ANGGOTA BARU                       -->
    <!-- ===================================================== -->
    <div x-show="showAddMemberModal" 
         @keydown.escape.window="showAddMemberModal = false"
         role="dialog"
         aria-modal="true"
         aria-label="Daftarkan Anggota Tim Baru"
         x-cloak 
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         x-transition>
        <div @click="showAddMemberModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full app-modal-dialog max-h-[92vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-6 pb-24 sm:pb-6 text-[13px] space-y-4">
            
            <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
                <div class="flex items-center space-x-2">
                    <div class="w-8 h-8 rounded-[10px] bg-[#34C759]/10 text-[#34C759] flex items-center justify-center">
                        <i data-lucide="user-plus" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-[16px] font-bold text-black dark:text-white">Daftarkan Anggota Tim Baru</h3>
                        <p class="text-[11px] text-black/50 dark:text-white/50">Buat akun staf operasional dan tentukan perannya.</p>
                    </div>
                </div>
                <button type="button" @click="showAddMemberModal = false" aria-label="Tutup Modal Tambah Anggota" class="p-2 rounded-[8px] text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white hover:bg-black/[0.05] dark:hover:bg-white/[0.08] transition-colors cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>

            <form action="{{ route('settings.roles.members.store') }}" method="POST" class="space-y-3">
                @csrf

                <div>
                    <label for="add_member_name" class="block text-[12px] font-semibold text-black dark:text-white mb-1">Nama Lengkap <span class="text-[#FF3B30]">*</span></label>
                    <input id="add_member_name" type="text" name="name" required placeholder="Nama lengkap staf..." class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="add_member_email" class="block text-[12px] font-semibold text-black dark:text-white mb-1">Email Login <span class="text-[#FF3B30]">*</span></label>
                        <input id="add_member_email" type="email" name="email" required placeholder="staf@agungtrans.co.id" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                    </div>
                    <div>
                        <label for="add_member_password" class="block text-[12px] font-semibold text-black dark:text-white mb-1">Kata Sandi <span class="text-[#FF3B30]">*</span></label>
                        <input id="add_member_password" type="password" name="password" required placeholder="Minimal 6 karakter" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="add_member_role_id" class="block text-[12px] font-semibold text-black dark:text-white mb-1">Peran (Role) <span class="text-[#FF3B30]">*</span></label>
                        <select id="add_member_role_id" name="role_id" required class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                            @foreach($roles as $r)
                            <option value="{{ $r->id }}">[{{ $r->code }}] {{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="add_member_phone" class="block text-[12px] font-semibold text-black dark:text-white mb-1">No. Telepon / WA</label>
                        <input id="add_member_phone" type="text" name="phone" placeholder="0812..." class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="add_member_job_title" class="block text-[12px] font-semibold text-black dark:text-white mb-1">Jabatan (Job Title)</label>
                        <input id="add_member_job_title" type="text" name="job_title" placeholder="Staf Dokumen PPJK" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                    </div>
                    <div>
                        <label for="add_member_department" class="block text-[12px] font-semibold text-black dark:text-white mb-1">Departemen</label>
                        <input id="add_member_department" type="text" name="department" placeholder="Operasional" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7]">
                    </div>
                </div>

                <div class="pt-3 border-t border-black/5 dark:border-white/5 flex items-center justify-end space-x-2">
                    <button type="button" @click="showAddMemberModal = false" class="btn-apple-gray min-h-[44px] sm:min-h-[36px] text-[12px] cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[36px] text-[12px] cursor-pointer">
                        <i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>
                        <span>Daftarkan Anggota</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
