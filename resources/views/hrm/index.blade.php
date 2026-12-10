@extends('layouts.app')

@section('title', 'SDM & Penggajian (HRM Hub) - GENIE ERP')

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
    <style>
        .hrm-leaflet-map {
            font-family: inherit;
            z-index: 10;
        }
        .hrm-leaflet-map .leaflet-control-attribution {
            font-size: 10px;
        }
    </style>
@endpush

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
        activeTab: '{{ request('tab', $activeTab ?? 'employees') }}',
        setTab(tab) {
            this.activeTab = tab;
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url.toString());
            if (tab === 'locations') {
                this.$nextTick(() => window.HrmGeoMap && window.HrmGeoMap.initOverview());
            }
        },
        init() {
            if (this.activeTab === 'locations') {
                this.$nextTick(() => window.HrmGeoMap && window.HrmGeoMap.initOverview());
            }
            this.$watch('showCreateLocationModal', (val) => {
                if (val) {
                    this.$nextTick(() => {
                        if (window.HrmGeoMap) {
                            window.HrmGeoMap.initPicker(this.locForm.lat, this.locForm.lng, this.locForm.radius_m, (lat, lng, addr) => {
                                this.locForm.lat = Number(lat.toFixed(6));
                                this.locForm.lng = Number(lng.toFixed(6));
                                if (addr && !this.locForm.address) {
                                    this.locForm.address = addr;
                                }
                            });
                        }
                    });
                }
            });
        },

        // Modals
        showCreateEmployeeModal: false,
        showEditEmployeeModal: false,
        editEmpForm: {
            id: '',
            nik: '',
            full_name: '',
            email: '',
            phone: '',
            team: 'OPERATIONS',
            position: '',
            work_mode: 'OFFICE',
            base_salary: 0,
            bank_name: 'BCA',
            bank_account_number: '',
            bank_account_holder: '',
            tax_ptkp_status: 'TK/0',
            tax_id_npwp: '',
            start_date: '',
            status: 'ACTIVE',
        },
        openEditEmployeeModal(emp) {
            this.editEmpForm = {
                id: emp.id || '',
                nik: emp.nik || '',
                full_name: emp.full_name || '',
                email: emp.email || '',
                phone: emp.phone || '',
                team: emp.team || 'OPERATIONS',
                position: emp.position || '',
                work_mode: emp.work_mode || 'OFFICE',
                base_salary: emp.base_salary ?? 0,
                bank_name: emp.bank_name || 'BCA',
                bank_account_number: emp.bank_account_number || '',
                bank_account_holder: emp.bank_account_holder || '',
                tax_ptkp_status: emp.tax_ptkp_status || 'TK/0',
                tax_id_npwp: emp.tax_id_npwp || '',
                start_date: emp.start_date || '',
                status: emp.status || 'ACTIVE',
            };
            this.showEditEmployeeModal = true;
        },
        showCreateLocationModal: false,
        locationModalMode: 'create',
        locForm: {
            id: '',
            name: '',
            address: '',
            lat: -6.1038,
            lng: 106.8837,
            radius_m: 300,
            is_active: true,
        },
        locSearchQuery: '',
        locSearchResults: [],
        locSearching: false,
        locGpsLoading: false,
        locGpsStatus: '',
        openCreateLocationModal() {
            this.locationModalMode = 'create';
            this.locForm = {
                id: '',
                name: '',
                address: '',
                lat: -6.1038,
                lng: 106.8837,
                radius_m: 300,
                is_active: true,
            };
            this.locSearchQuery = '';
            this.locSearchResults = [];
            this.locGpsStatus = '';
            this.showCreateLocationModal = true;
        },
        openEditLocationModal(loc) {
            this.locationModalMode = 'edit';
            this.locForm = {
                id: loc.id,
                name: loc.name || '',
                address: loc.address || '',
                lat: parseFloat(loc.lat) || -6.1038,
                lng: parseFloat(loc.lng) || 106.8837,
                radius_m: parseInt(loc.radius_m || 300, 10),
                is_active: loc.is_active !== false && loc.is_active !== 0 && loc.is_active !== '0',
            };
            this.locSearchQuery = '';
            this.locSearchResults = [];
            this.locGpsStatus = '';
            this.showCreateLocationModal = true;
        },
        syncPickerFromInputs() {
            const lat = parseFloat(this.locForm.lat);
            const lng = parseFloat(this.locForm.lng);
            const rad = parseInt(this.locForm.radius_m || 300, 10);
            if (!isNaN(lat) && !isNaN(lng) && window.HrmGeoMap) {
                window.HrmGeoMap.updatePicker(lat, lng, isNaN(rad) ? 300 : rad, false);
            }
        },
        useCurrentGpsForLocation() {
            if (!navigator.geolocation) {
                this.locGpsStatus = 'Browser tidak mendukung Geolocation GPS.';
                return;
            }
            this.locGpsLoading = true;
            this.locGpsStatus = 'Mengunci koordinat GPS perangkat...';
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.locGpsLoading = false;
                    const lat = Number(pos.coords.latitude.toFixed(6));
                    const lng = Number(pos.coords.longitude.toFixed(6));
                    this.locForm.lat = lat;
                    this.locForm.lng = lng;
                    this.locGpsStatus = 'GPS terkunci: ' + lat + ', ' + lng + ' (akurasi ±' + Math.round(pos.coords.accuracy || 0) + 'm)';
                    if (window.HrmGeoMap) {
                        window.HrmGeoMap.updatePicker(lat, lng, parseInt(this.locForm.radius_m || 300, 10), true);
                        window.HrmGeoMap.reverseGeocode(lat, lng, (addr) => {
                            if (addr && !this.locForm.address) {
                                this.locForm.address = addr;
                            }
                        });
                    }
                },
                (err) => {
                    this.locGpsLoading = false;
                    this.locGpsStatus = 'Gagal mengambil GPS (' + (err.message || 'izin ditolak') + '). Klik langsung titik di peta.';
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
            );
        },
        searchMapPlace() {
            const q = (this.locSearchQuery || '').trim();
            if (!q) return;
            this.locSearching = true;
            fetch('https://nominatim.openstreetmap.org/search?format=json&limit=5&addressdetails=1&q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json' }
            })
            .then(r => r.json())
            .then(list => {
                this.locSearching = false;
                this.locSearchResults = Array.isArray(list) ? list : [];
            })
            .catch(() => {
                this.locSearching = false;
                this.locSearchResults = [];
            });
        },
        pickSearchResult(item) {
            const lat = Number(parseFloat(item.lat).toFixed(6));
            const lng = Number(parseFloat(item.lon).toFixed(6));
            this.locForm.lat = lat;
            this.locForm.lng = lng;
            if (item.display_name) {
                this.locForm.address = item.display_name;
                if (!this.locForm.name) {
                    this.locForm.name = item.display_name.split(',')[0].trim();
                }
            }
            this.locSearchResults = [];
            if (window.HrmGeoMap) {
                window.HrmGeoMap.updatePicker(lat, lng, parseInt(this.locForm.radius_m || 300, 10), true);
            }
        },
        showCreateShiftModal: false,
        showCreateScheduleModal: false,
        showCreateAssetModal: false,
        showAssignAssetModal: false,
        showCashAdvanceModal: false,
        showPhotoModal: false,
        activePhotoUrl: '',
        selectedAssetId: '',
        selectedAssetName: '',

        // Import Employee State
        showImportEmployeeModal: false,
        importEmployeeFile: null,
        importEmployeeFileName: '',
        importEmployeePreview: null,
        importEmployeeDuplicateStrategy: 'skip',
        importEmployeeLoading: false,

        handleImportEmployeeFile(e) {
            const file = e.target.files[0];
            if (file) {
                this.importEmployeeFile = file;
                this.importEmployeeFileName = file.name;
                this.previewEmployeeUpload();
            }
        },

        previewEmployeeUpload() {
            if (!this.importEmployeeFile) return;
            this.importEmployeeLoading = true;
            const formData = new FormData();
            formData.append('file', this.importEmployeeFile);
            formData.append('_token', '{{ csrf_token() }}');

            fetch('{{ route('hrm.employees.import-preview') }}', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(res => {
                this.importEmployeeLoading = false;
                if (res.success) {
                    this.importEmployeePreview = res.data;
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Impor',
                        text: res.message || 'Gagal memproses file import',
                        confirmButtonColor: '#0284c7'
                    });
                }
            })
            .catch(err => {
                this.importEmployeeLoading = false;
                Swal.fire({
                    icon: 'error',
                    title: 'Kesalahan Unggah',
                    text: 'Terjadi kesalahan unggah: ' + err.message,
                    confirmButtonColor: '#0284c7'
                });
            });
        },

        async executeEmployeeImport() {
            if (!this.importEmployeePreview || !this.importEmployeePreview.rows) return;
            const confirmRes = await Swal.fire({
                title: 'Konfirmasi Impor Pegawai',
                text: 'Proses ' + this.importEmployeePreview.valid_count + ' data pegawai baru?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#0284c7',
                cancelButtonColor: '#8E8E93',
                confirmButtonText: 'Ya, Proses',
                cancelButtonText: 'Batal'
            });
            if (!confirmRes.isConfirmed) return;

            fetch('{{ route('hrm.employees.import-execute') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    rows: this.importEmployeePreview.rows,
                    duplicate_strategy: this.importEmployeeDuplicateStrategy
                })
            })
            .then(res => res.json())
            .then(res => {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: res.message,
                    confirmButtonColor: '#0284c7'
                }).then(() => {
                    window.location.reload();
                });
            });
        },

        // Import Attendance State
        showImportAttendanceModal: false,
        importAttendanceFile: null,
        importAttendanceFileName: '',
        importAttendancePreview: null,
        importAttendanceLoading: false,

        handleImportAttendanceFile(e) {
            const file = e.target.files[0];
            if (file) {
                this.importAttendanceFile = file;
                this.importAttendanceFileName = file.name;
                this.previewAttendanceUpload();
            }
        },

        previewAttendanceUpload() {
            if (!this.importAttendanceFile) return;
            this.importAttendanceLoading = true;
            const formData = new FormData();
            formData.append('file', this.importAttendanceFile);
            formData.append('_token', '{{ csrf_token() }}');

            fetch('{{ route('hrm.attendance.import-preview') }}', {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(res => {
                this.importAttendanceLoading = false;
                if (res.success) {
                    this.importAttendancePreview = res.data;
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Impor Presensi',
                        text: res.message || 'Gagal memproses file log presensi',
                        confirmButtonColor: '#0284c7'
                    });
                }
            })
            .catch(err => {
                this.importAttendanceLoading = false;
                Swal.fire({
                    icon: 'error',
                    title: 'Kesalahan Sistem',
                    text: 'Terjadi kesalahan: ' + err.message,
                    confirmButtonColor: '#0284c7'
                });
            });
        },

        executeAttendanceImport() {
            if (!this.importAttendancePreview || !this.importAttendancePreview.rows) return;
            fetch('{{ route('hrm.attendance.import-execute') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ rows: this.importAttendancePreview.rows })
            })
            .then(res => res.json())
            .then(res => {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: res.message,
                    confirmButtonColor: '#0284c7'
                }).then(() => {
                    window.location.reload();
                });
            });
        }
     }">

    <!-- ============================================================== -->
    <!-- 1. PAGE TITLE & EXECUTIVE ACTION CTA                           -->
    <!-- ============================================================== -->
    <x-module-header
        title="Manajemen SDM & Penggajian"
        subtitle="Kelola profil staf forwarder/PPJK, presensi geofencing pelabuhan & wajah, persetujuan koreksi, shift kerja, dan siklus penggajian otomatis."
        badge="Genie Hub"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'HRM & Kepegawaian'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('hrm.ops.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="calendar-clock" class="w-3.5 h-3.5 text-sky-600 shrink-0"></i>
                <span>Operasional &amp; PKWT</span>
            </a>
            <button type="button" @click="showCreateEmployeeModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Tambah Pegawai</span>
            </button>
            <x-action-menu label="Lainnya" size="md" :width="225">
                <a href="{{ route('hrm.portal') }}" target="_blank" rel="noopener noreferrer" class="action-menu-item">
                    <i data-lucide="external-link" class="w-3.5 h-3.5 text-sky-600 shrink-0"></i>
                    <span>Portal Mandiri Staf (ESS)</span>
                </a>
                <a href="{{ route('email-center.index', ['account' => 'hrm', 'compose' => 1, 'linked_module' => 'hrm']) }}" class="action-menu-item">
                    <i data-lucide="mail" class="w-3.5 h-3.5 text-purple-600 shrink-0"></i>
                    <span>Email Center HRM</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <!-- ============================================================== -->
    <!-- 2. BENTO GRID METRICS SUMMARY (Apple HIG Architecture)          -->
    <!-- ============================================================== -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:mx-0 sm:px-0 sm:pb-0 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:gap-4">
        <!-- Card 1: Kehadiran Hari Ini -->
        <div class="shrink-0 w-[68vw] max-w-[260px] sm:w-auto sm:max-w-none snap-start bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 dark:border-white/10 shadow-xs flex flex-col justify-between space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold text-slate-400 tracking-normal">Hadir Hari Ini</span>
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
            </div>
            <div>
                <div class="text-2xl sm:text-3xl font-semibold text-emerald-600 tracking-tight font-mono">
                    {{ $metrics['attendance_rate'] ?? 100 }}%
                </div>
                <p class="text-xs text-slate-500 font-medium mt-0.5">
                    {{ $todayPresentCount }} dari {{ $totalStaff }} staf aktif
                </p>
            </div>
            <div class="text-[11px] text-slate-400 font-medium">Valid Radius TPS Pelabuhan & Kantor</div>
        </div>

        <!-- Card 2: Beban Gaji & BPJS -->
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex flex-col justify-between space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold text-slate-400 tracking-normal">Beban Gaji Pokok</span>
                <svg class="w-4 h-4 text-sky-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            </div>
            <div>
                <div class="text-xl sm:text-2xl font-semibold text-slate-900 tracking-tight font-mono">
                    Rp {{ number_format($totalBaseSalary, 0, ',', '.') }}
                </div>
                <p class="text-xs text-slate-500 font-medium mt-0.5">
                    BPJS TK: Rp {{ number_format($totalBpjsTk, 0, ',', '.') }} / Kes: Rp {{ number_format($totalBpjsKes, 0, ',', '.') }}
                </p>
            </div>
            <div class="text-[11px] text-slate-400 font-medium">Iuran 2% JHT & 1% BPJS Kes</div>
        </div>

        <!-- Card 3: Saldo Kasbon Berjalan -->
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex flex-col justify-between space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold text-slate-400 tracking-normal">Saldo Kasbon Aktif</span>
                <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
            </div>
            <div>
                <div class="text-xl sm:text-2xl font-semibold text-amber-600 tracking-tight font-mono">
                    Rp {{ number_format($totalActiveLoans, 0, ',', '.') }}
                </div>
                <p class="text-xs text-slate-500 font-medium mt-0.5">
                    Dipotong otomatis di siklus payroll bulanan
                </p>
            </div>
            <div class="text-[11px] text-slate-400 font-medium">Cicilan kasbon aktif staf</div>
        </div>

        <!-- Card 4: Status Payroll Terakhir -->
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex flex-col justify-between space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold text-slate-400 tracking-normal">Payroll Terakhir</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-purple-100 text-purple-800">
                    {{ $latestPaidPayroll ? 'LUNAS (DISBURSED)' : ($metrics['latest_payroll']?->status ?? 'DRAFT') }}
                </span>
            </div>
            <div>
                <div class="text-lg sm:text-xl font-semibold text-slate-900 tracking-tight font-mono">
                    Periode {{ $latestPaidPayroll?->period ?? ($metrics['latest_payroll']?->period ?? date('Y-m')) }}
                </div>
                <p class="text-xs text-slate-500 font-medium mt-0.5">
                    THP: Rp {{ number_format((float) ($latestPaidPayroll?->total_net ?? $metrics['latest_payroll']?->total_net ?? 0), 0, ',', '.') }}
                </p>
            </div>
            <a href="{{ route('hrm.payrolls.create') }}" class="text-[11px] text-sky-600 font-bold hover:underline">
                Buat Siklus Payroll Baru &rarr;
            </a>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- 3. APPLE HIG SEGMENTED NAVIGATION CONTROLS (8 TABS)            -->
    <!-- ============================================================== -->
    <div class="bg-slate-200/80 p-1.5 rounded-2xl overflow-x-auto no-scrollbar shadow-inner">
        <div class="flex items-center space-x-1 min-w-max">
            <button type="button" @click="setTab('employees')"
                    :class="activeTab === 'employees' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2">
                <svg class="w-4 h-4 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                <span>Data Pegawai</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-slate-100 text-slate-700 font-bold">{{ $totalStaff }}</span>
            </button>

            <button type="button" @click="setTab('attendance')"
                    :class="activeTab === 'attendance' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span>Log Presensi</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-emerald-100 text-emerald-800 font-bold">{{ $todayPresentCount }}</span>
            </button>

            <button type="button" @click="setTab('corrections')"
                    :class="activeTab === 'corrections' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2">
                <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                <span>Koreksi Presensi</span>
                @if($pendingCorrectionsCount > 0)
                    <span class="px-2 py-0.5 rounded-full text-[11px] bg-rose-600 text-white font-bold">{{ $pendingCorrectionsCount }}</span>
                @else
                    <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-slate-100 text-slate-700 font-bold">{{ $corrections->total() }}</span>
                @endif
            </button>

            <button type="button" @click="setTab('locations')"
                    :class="activeTab === 'locations' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2">
                <svg class="w-4 h-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span>Titik Geofence (TPS)</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-slate-100 text-slate-700 font-bold">{{ $allLocations->count() }}</span>
            </button>

            <button type="button" @click="setTab('shifts')"
                    :class="activeTab === 'shifts' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2">
                <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Shift Kerja</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-slate-100 text-slate-700 font-bold">{{ $workShifts->count() }}</span>
            </button>

            <button type="button" @click="setTab('schedules')"
                    :class="activeTab === 'schedules' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2">
                <svg class="w-4 h-4 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <span>Jadwal Staf</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-slate-100 text-slate-700 font-bold">{{ $employeeSchedules->total() }}</span>
            </button>

            <button type="button" @click="setTab('payrolls')"
                    :class="activeTab === 'payrolls' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2">
                <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                <span>Payroll Engine</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-slate-100 text-slate-700 font-bold">{{ $payrolls->total() }}</span>
            </button>

            <button type="button" @click="setTab('loans')"
                    :class="activeTab === 'loans' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2">
                <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Kasbon Staf</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-slate-100 text-slate-700 font-bold">{{ $loans->total() }}</span>
            </button>

            <button type="button" @click="setTab('assets')"
                    :class="activeTab === 'assets' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2">
                <svg class="w-4 h-4 text-slate-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                <span>Aset Inventaris</span>
                <span class="px-1.5 py-0.2 rounded-full text-[11px] bg-slate-100 text-slate-700 font-bold">{{ $assets->count() }}</span>
            </button>

            <button type="button" @click="setTab('analytics')"
                    :class="activeTab === 'analytics' ? 'bg-white text-slate-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900 font-semibold'"
                    class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs transition-colors flex items-center space-x-2">
                <svg class="w-4 h-4 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                <span>Analitik &amp; Rekap Bulanan</span>
            </button>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: DATA PEGAWAI & KONTRAK (EMPLOYEES)                      -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'employees'" class="space-y-4">
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <!-- Filter & Search -->
            <form method="GET" action="{{ route('hrm.index') }}" class="flex items-center space-x-2 flex-1 max-w-lg">
                <input type="hidden" name="tab" value="employees">
                <div class="relative flex-1">
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari NIK, Nama Pegawai, Posisi..."
                           class="w-full pl-9 pr-4 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs focus:ring-2 focus:ring-sky-500/20">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <select name="team" onchange="this.form.submit()" class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-700">
                    <option value="">Semua Divisi</option>
                    @foreach($teams as $t)
                        <option value="{{ $t }}" {{ request('team') === $t ? 'selected' : '' }}>{{ $t }}</option>
                    @endforeach
                </select>
            </form>

            <!-- Export / Import / Bulk Kebijakan Lokasi Absen Actions -->
            <div class="flex items-center space-x-2 flex-wrap gap-y-2">
                <form method="POST" action="{{ route('hrm.employees.bulk-attendance-mode') }}" class="inline" onsubmit="return confirmSweetAlert(event, 'Ubah kebijakan absensi SELURUH pegawai aktif menjadi Bebas Lokasi (Dimana Saja)?');">
                    @csrf
                    <input type="hidden" name="work_mode" value="ANYWHERE">
                    <button type="submit"
                            class="px-3 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold transition cursor-pointer"
                            title="Izinkan semua pegawai aktif absen dimana saja (tanpa kunci radius kantor)">
                        Set Semua: Bebas Lokasi
                    </button>
                </form>

                <form method="POST" action="{{ route('hrm.employees.bulk-attendance-mode') }}" class="inline" onsubmit="return confirmSweetAlert(event, 'Ubah kebijakan absensi SELURUH pegawai aktif menjadi Lokasi Kantor (Wajib Geofence)?');">
                    @csrf
                    <input type="hidden" name="work_mode" value="OFFICE">
                    <button type="submit"
                            class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 text-xs font-bold transition cursor-pointer"
                            title="Kunci semua pegawai aktif agar wajib absen di Lokasi Kantor">
                        Set Semua: Lokasi Kantor
                    </button>
                </form>

                <button type="button" @click="showCreateEmployeeModal = true"
                        class="btn-apple-filled !h-9 !px-3.5 text-xs cursor-pointer">
                    <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                    <span>Tambah Pegawai</span>
                </button>

                <a href="{{ route('hrm.employees.export') }}"
                   class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition flex items-center space-x-1.5"
                   title="Export Data ke Excel/CSV">
                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    <span>Export Excel</span>
                </a>

                <a href="{{ route('hrm.employees.template') }}"
                   class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold transition"
                   title="Download Template CSV">
                    Template
                </a>

                <button type="button" @click="showImportEmployeeModal = true"
                        class="px-3.5 py-2 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 text-xs font-bold transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-4 h-4 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                    <span>Import Excel / CSV</span>
                </button>
            </div>
        </div>

        <!-- Tabel Data Pegawai -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto custom-scrollbar relative">
                <table class="w-full text-left text-xs text-slate-600 border-separate border-spacing-0 min-w-max whitespace-nowrap">
                    <thead class="bg-slate-50 text-slate-500 font-bold text-[11px] tracking-normal border-b border-slate-200">
                        <tr>
                            <th class="px-5 py-3.5">Pegawai</th>
                            <th class="px-4 py-3.5">Divisi & Jabatan</th>
                            <th class="px-4 py-3.5">Lokasi Absen</th>
                            <th class="px-4 py-3.5">Kontrak Kerja</th>
                            <th class="px-4 py-3.5">Gaji Pokok</th>
                            <th class="px-4 py-3.5">Rekening Bank</th>
                            <th class="px-4 py-3.5">Biometrik Wajah</th>
                            <th class="px-4 py-3.5 text-right sticky right-0 z-20 bg-slate-50 border-l border-slate-200 shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($employees as $emp)
                            @php
                                $isAnywhere = $emp->isFieldWorker();
                                $empEditPayload = [
                                    'id' => $emp->id,
                                    'nik' => $emp->nik,
                                    'full_name' => $emp->full_name,
                                    'email' => $emp->user?->email ?? '',
                                    'phone' => $emp->phone ?? ($emp->user?->phone ?? ''),
                                    'team' => $emp->team ?? 'OPERATIONS',
                                    'position' => $emp->position ?? '',
                                    'work_mode' => strtoupper((string) ($emp->work_mode ?: ($isAnywhere ? 'FIELD' : 'OFFICE'))),
                                    'base_salary' => (float) ($emp->base_salary ?? 0),
                                    'bank_name' => $emp->bank_name ?: 'BCA',
                                    'bank_account_number' => $emp->bank_account_number ?? '',
                                    'bank_account_holder' => $emp->bank_account_holder ?? '',
                                    'tax_ptkp_status' => $emp->tax_ptkp_status ?: 'TK/0',
                                    'tax_id_npwp' => $emp->tax_id_npwp ?? '',
                                    'start_date' => $emp->start_date ? $emp->start_date->format('Y-m-d') : '',
                                    'status' => $emp->status ?: 'ACTIVE',
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="px-5 py-3.5">
                                    <div class="flex items-center space-x-3">
                                        <div class="w-9 h-9 rounded-xl bg-sky-100 text-sky-800 font-bold flex items-center justify-center text-xs shrink-0 overflow-hidden">
                                            @if($emp->photo_url)
                                                <img src="{{ $emp->photo_url }}" class="w-full h-full object-cover">
                                            @else
                                                {{ $emp->initials }}
                                            @endif
                                        </div>
                                        <div>
                                            <div class="font-bold text-slate-900">{{ $emp->full_name }}</div>
                                            <div class="font-mono text-[11px] text-slate-400">{{ $emp->nik }} @if($emp->user?->email) &bull; {{ $emp->user->email }} @endif</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 text-slate-800">{{ $emp->team }}</span>
                                    <div class="text-[11px] text-slate-500 mt-0.5">{{ $emp->position }}</div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <form method="POST" action="{{ route('hrm.employees.attendance-mode', $emp->id) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="work_mode" value="{{ $isAnywhere ? 'OFFICE' : 'ANYWHERE' }}">
                                        <button type="submit"
                                                title="Klik untuk ganti cepat antara Lokasi Kantor dan Bebas Lokasi (Dimana Saja)"
                                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold border transition cursor-pointer {{ $isAnywhere ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100' : 'bg-slate-100 text-slate-700 border-slate-200 hover:bg-slate-200' }}">
                                            <span class="w-1.5 h-1.5 rounded-full {{ $isAnywhere ? 'bg-emerald-500' : 'bg-slate-500' }}"></span>
                                            <span>{{ $emp->attendance_location_label }}</span>
                                        </button>
                                    </form>
                                </td>
                                <td class="px-4 py-3.5">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-sky-50 text-sky-800 border border-sky-100">
                                        {{ $emp->latestContract?->kind ?? 'PKWT' }}
                                    </span>
                                    <div class="text-[11px] text-slate-400 mt-0.5">Mulai: {{ $emp->start_date ? $emp->start_date->format('d/m/Y') : '-' }}</div>
                                </td>
                                <td class="px-4 py-3.5 font-mono font-bold text-slate-800">
                                    Rp {{ number_format((float) $emp->base_salary, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3.5 font-mono text-[11px] text-slate-600">
                                    {{ $emp->bank_name ?: 'BCA' }} - {{ $emp->bank_account_number ?: '-' }}
                                </td>
                                <td class="px-4 py-3.5">
                                    @if($emp->hasFaceRegistered())
                                        <span class="inline-flex items-center space-x-1 text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full text-[11px] font-bold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            <span>Terverifikasi</span>
                                        </span>
                                    @else
                                        <span class="inline-flex items-center space-x-1 text-amber-700 bg-amber-50 px-2 py-0.5 rounded-full text-[11px] font-bold">
                                            <span>Belum Rekam</span>
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-slate-100 shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">
                                    <div class="flex items-center justify-end space-x-1.5">
                                        <button type="button"
                                                @click="openEditEmployeeModal({{ \Illuminate\Support\Js::from($empEditPayload) }})"
                                                class="px-2.5 py-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 text-[11px] font-bold transition flex items-center gap-1 cursor-pointer"
                                                title="Edit Data Pegawai & Lokasi Absen">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            <span>Edit</span>
                                        </button>
                                        @can('hrm.manage')
                                        <form method="POST" action="{{ route('hrm.employees.destroy', $emp->id) }}" onsubmit="return confirmSweetAlert(event, 'Hapus/nonaktifkan pegawai ini?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer" title="Hapus Pegawai">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-8 text-center text-slate-400">
                                    Belum ada data pegawai yang cocok dengan pencarian.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-100">
                {{ $employees->links() }}
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: LOG PRESENSI HARIAN & BULANAN (ATTENDANCE)              -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'attendance'" class="space-y-4">
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-slate-900">Log Presensi Harian Satelit & Geofencing</h2>
                <p class="text-xs text-slate-500">Rekaman presensi masuk/pulang, foto selfie verifikasi, dan jarak toleransi meter.</p>
            </div>

            <div class="flex items-center space-x-2 flex-wrap">
                <a href="{{ route('hrm.attendance.export') }}"
                   class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition flex items-center space-x-1.5">
                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    <span>Export Presensi</span>
                </a>

                <button type="button" @click="showImportAttendanceModal = true"
                        class="px-3.5 py-2 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 text-xs font-bold transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-4 h-4 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                    <span>Import Mesin Absensi</span>
                </button>
            </div>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600">
                    <thead class="bg-slate-50 text-slate-500 font-bold text-[11px] tracking-normal border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3.5">Waktu</th>
                            <th class="px-4 py-3.5">Pegawai</th>
                            <th class="px-4 py-3.5">Tipe</th>
                            <th class="px-4 py-3.5">Titik Geofence</th>
                            <th class="px-4 py-3.5">Jarak Radius</th>
                            <th class="px-4 py-3.5">Foto Selfie</th>
                            <th class="px-4 py-3.5">Status Validasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($recentAttendances as $log)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-3.5 font-mono text-slate-800">
                                    {{ $log->at?->format('d/m/Y H:i') }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-900">{{ $log->employee?->full_name }}</div>
                                    <div class="text-[11px] font-mono text-slate-400">{{ $log->employee?->nik }}</div>
                                </td>
                                <td class="px-4 py-3.5 font-bold">
                                    @if($log->kind === 'CLOCK_IN')
                                        <span class="text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded text-[11px]">MASUK</span>
                                    @else
                                        <span class="text-sky-700 bg-sky-100 px-2 py-0.5 rounded text-[11px]">PULANG</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-slate-700">
                                    {{ $log->location?->name ?? 'Titik Bebas' }}
                                </td>
                                <td class="px-4 py-3.5 font-mono">
                                    {{ $log->distance_m ?? 0 }} m
                                </td>
                                <td class="px-4 py-3.5">
                                    @if($log->photo_url)
                                        @php
                                            $photoSrc = $log->secure_photo_url ?? (str_starts_with($log->photo_url, 'data:image') ? $log->photo_url : route('private.attendance-photo', $log->id));
                                        @endphp
                                        <button type="button" @click="activePhotoUrl = '{{ $photoSrc }}'; showPhotoModal = true"
                                                class="w-8 h-8 rounded-lg overflow-hidden border border-slate-200 shadow-xs transition cursor-pointer">
                                            <img src="{{ $photoSrc }}" class="w-full h-full object-cover">
                                        </button>
                                    @else
                                        <span class="text-slate-400 text-[11px]">Tidak ada</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 font-bold">
                                    @if($log->is_geofenced)
                                        <span class="text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded text-[11px]">DALAM RADIUS</span>
                                    @else
                                        <span class="text-amber-600 bg-amber-50 px-2 py-0.5 rounded text-[11px]">LUAR RADIUS</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-8 text-center text-slate-400">
                                    Belum ada log presensi tercatat.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: APPROVAL KOREKSI PRESENSI (CORRECTIONS)                 -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'corrections'" class="space-y-4">
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-slate-900">Pusat Persetujuan Koreksi Presensi</h2>
                <p class="text-xs text-slate-500">Tinjau permohonan koreksi jam masuk/pulang yang diajukan oleh staf.</p>
            </div>
            <span class="px-3 py-1 rounded-xl text-xs font-bold bg-amber-100 text-amber-800">
                {{ $pendingCorrectionsCount }} Menunggu Review
            </span>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600">
                    <thead class="bg-slate-50 text-slate-500 font-bold text-[11px] tracking-normal border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3.5">Tanggal Usulan</th>
                            <th class="px-4 py-3.5">Pegawai</th>
                            <th class="px-4 py-3.5">Usulan Jam</th>
                            <th class="px-4 py-3.5">Alasan Koreksi</th>
                            <th class="px-4 py-3.5">Status</th>
                            <th class="px-4 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($corrections as $corr)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-3.5 font-bold font-mono text-slate-900">
                                    {{ $corr->correction_date?->format('d/m/Y') }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-900">{{ $corr->employee?->full_name }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $corr->employee?->position }}</div>
                                </td>
                                <td class="px-4 py-3.5 font-mono">
                                    In: <span class="font-bold text-emerald-700">{{ $corr->proposed_clock_in ?: '--:--' }}</span> |
                                    Out: <span class="font-bold text-sky-700">{{ $corr->proposed_clock_out ?: '--:--' }}</span>
                                </td>
                                <td class="px-4 py-3.5 max-w-xs truncate" title="{{ $corr->reason }}">
                                    {{ $corr->reason }}
                                </td>
                                <td class="px-4 py-3.5 font-bold">
                                    @if($corr->status === 'APPROVED')
                                        <span class="text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded text-[11px]">DISETUJUI</span>
                                    @elseif($corr->status === 'REJECTED')
                                        <span class="text-rose-700 bg-rose-100 px-2 py-0.5 rounded text-[11px]">DITOLAK</span>
                                    @else
                                        <span class="text-amber-700 bg-amber-100 px-2 py-0.5 rounded text-[11px]">MENUNGGU</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-slate-100 shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">
                                    @if($corr->status === 'PENDING')
                                        <div class="flex items-center justify-end space-x-1.5">
                                            <form method="POST" action="{{ route('hrm.attendance.corrections.approve', $corr->id) }}">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] shadow-xs">
                                                    Setujui
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('hrm.attendance.corrections.reject', $corr->id) }}">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold text-[11px] shadow-xs">
                                                    Tolak
                                                </button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="text-slate-400 text-[11px]">Selesai ditinjau</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-8 text-center text-slate-400">
                                    Tidak ada pengajuan koreksi presensi.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-100">
                {{ $corrections->links() }}
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 4: TITIK GEOFENCE MULTI-LOKASI (LOCATIONS)                 -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'locations'" class="space-y-4">
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 dark:border-white/10 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white">Titik Geofencing &amp; Peta GPS Kehadiran</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Pilih titik kantor, TPS JICT Tanjung Priok, Bandara Soetta, atau depo kontainer langsung dari peta interaktif.</p>
            </div>
            <button type="button" @click="openCreateLocationModal()"
                    class="px-4 py-2 bg-slate-900 dark:bg-[#0A84FF] hover:bg-slate-800 dark:hover:bg-[#0284c7] text-white rounded-xl text-xs font-bold transition flex items-center space-x-1.5 cursor-pointer shrink-0">
                <svg class="w-4 h-4 text-sky-400 dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Tambah Lokasi Baru</span>
            </button>
        </div>

        <!-- PETA INTERAKTIF SEMUA TITIK GEOFENCE -->
        <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-3xl border border-slate-200/80 dark:border-white/10 shadow-xs space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="flex items-center gap-2 font-bold text-slate-800 dark:text-white">
                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                    <span>Peta Sebaran Titik Geofence ({{ $allLocations->count() }} Lokasi)</span>
                </div>
                <span class="text-[11px] text-slate-500 dark:text-slate-400">Klik pin di peta atau tombol <b>Fokus Peta</b> / <b>Edit</b> pada kartu lokasi.</span>
            </div>
            <div id="locationsOverviewMap" class="hrm-leaflet-map w-full h-72 sm:h-80 rounded-2xl border border-slate-200 dark:border-white/10 overflow-hidden bg-slate-100 dark:bg-slate-900"></div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($allLocations as $loc)
                <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 dark:border-white/10 shadow-xs flex flex-col justify-between space-y-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-[11px] font-bold text-slate-400 tracking-normal">Titik Geofence</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $loc->is_active ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-white/10 dark:text-slate-400' }}">
                                {{ $loc->is_active ? 'AKTIF' : 'NON-AKTIF' }}
                            </span>
                        </div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white leading-snug">{{ $loc->name }}</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 line-clamp-2">{{ $loc->address ?: 'Alamat belum diatur' }}</p>
                    </div>

                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-[#2C2C2E] border border-slate-100 dark:border-white/10 space-y-1.5 text-xs font-mono">
                        <div class="flex justify-between">
                            <span class="text-slate-400 font-sans">Koordinat Lat/Lng:</span>
                            <span class="text-slate-800 dark:text-slate-200 font-bold">{{ number_format((float) $loc->lat, 6) }}, {{ number_format((float) $loc->lng, 6) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-400 font-sans">Radius Toleransi:</span>
                            <span class="text-sky-700 dark:text-sky-400 font-bold">{{ $loc->radius_m }} meter</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100 dark:border-white/10">
                        <button type="button"
                                onclick="window.HrmGeoMap && window.HrmGeoMap.focusLocation('{{ $loc->id }}')"
                                class="px-2.5 py-1.5 rounded-lg bg-slate-100 dark:bg-white/10 hover:bg-sky-50 dark:hover:bg-sky-500/20 text-slate-700 dark:text-slate-200 text-[11px] font-semibold transition cursor-pointer">
                            Fokus Peta
                        </button>
                        <div class="flex items-center space-x-1.5">
                            <button type="button"
                                    @click="openEditLocationModal({{ \Illuminate\Support\Js::from(['id' => $loc->id, 'name' => $loc->name, 'address' => $loc->address, 'lat' => $loc->lat, 'lng' => $loc->lng, 'radius_m' => $loc->radius_m, 'is_active' => (bool) $loc->is_active]) }})"
                                    class="px-3 py-1.5 rounded-lg bg-sky-50 dark:bg-sky-500/15 hover:bg-sky-100 dark:hover:bg-sky-500/25 text-sky-700 dark:text-sky-300 text-[11px] font-bold transition cursor-pointer flex items-center gap-1"
                                    title="Edit Titik &amp; Peta Lokasi">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                <span>Edit</span>
                            </button>
                            @can('hrm.manage')
                            <form method="POST" action="{{ route('hrm.locations.destroy', $loc->id) }}" onsubmit="return confirmSweetAlert(event, 'Hapus titik lokasi ini?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 transition cursor-pointer" title="Hapus Lokasi">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </form>
                            @endcan
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 5: MASTER SHIFT KERJA (SHIFTS)                             -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'shifts'" class="space-y-4">
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-slate-900">Master Shift Jam Kerja</h2>
                <p class="text-xs text-slate-500">Atur jam masuk, jam pulang, toleransi keterlambatan, dan shift 24 jam operasional.</p>
            </div>
            <button type="button" @click="showCreateShiftModal = true"
                    class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold transition flex items-center space-x-1.5">
                <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Tambah Shift Baru</span>
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($workShifts as $sh)
                <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex flex-col justify-between space-y-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-[11px] font-bold text-slate-400 tracking-normal">Shift Jam Kerja</span>
                            @if($sh->is_night_shift)
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-800">SHIFT MALAM (24H)</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700">REGULER</span>
                            @endif
                        </div>
                        <h3 class="text-base font-bold text-slate-900">{{ $sh->name }}</h3>
                        <div class="text-xl font-mono font-semibold text-sky-700 mt-2">
                            {{ $sh->formatted_hours }}
                        </div>
                    </div>

                    <div class="text-xs text-slate-500 flex justify-between pt-2 border-t border-slate-100">
                        <span>Toleransi Keterlambatan:</span>
                        <span class="font-bold text-slate-800">{{ $sh->grace_period_minutes ?? 15 }} Menit</span>
                    </div>

                    <div class="flex items-center justify-end space-x-2 pt-2">
                        @can('hrm.manage')
                        <form method="POST" action="{{ route('hrm.shifts.destroy', $sh->id) }}" onsubmit="return confirmSweetAlert(event, 'Hapus shift ini?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 transition" title="Hapus Shift">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </form>
                        @endcan
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 6: PENUGASAN JADWAL STAF (SCHEDULES)                       -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'schedules'" class="space-y-4">
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-slate-900">Jadwal Kerja Karyawan</h2>
                <p class="text-xs text-slate-500">Tugaskan shift khusus untuk petugas lapangan, checker dokumen, dan tim traffic.</p>
            </div>
            <button type="button" @click="showCreateScheduleModal = true"
                    class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold transition flex items-center space-x-1.5">
                <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Tugaskan Jadwal</span>
            </button>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600">
                    <thead class="bg-slate-50 text-slate-500 font-bold text-[11px] tracking-normal border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3.5">Tanggal Kerja</th>
                            <th class="px-4 py-3.5">Nama Pegawai</th>
                            <th class="px-4 py-3.5">Shift yang Ditugaskan</th>
                            <th class="px-4 py-3.5">Jam Operasional</th>
                            <th class="px-4 py-3.5">Catatan</th>
                            <th class="px-4 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($employeeSchedules as $sch)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-3.5 font-bold font-mono text-slate-900">
                                    {{ $sch->work_date?->format('d/m/Y') }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-900">{{ $sch->employee?->full_name }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $sch->employee?->position }}</div>
                                </td>
                                <td class="px-4 py-3.5 font-bold text-slate-800">
                                    {{ $sch->shift?->name }}
                                </td>
                                <td class="px-4 py-3.5 font-mono text-sky-700 font-bold">
                                    {{ $sch->shift?->formatted_hours }}
                                </td>
                                <td class="px-4 py-3.5 text-slate-500">
                                    {{ $sch->notes ?: '-' }}
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-slate-100 shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">
                                    @can('hrm.manage')
                                    <form method="POST" action="{{ route('hrm.schedules.destroy', $sch->id) }}" onsubmit="return confirmSweetAlert(event, 'Hapus jadwal kerja ini?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 transition" title="Hapus Jadwal">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-8 text-center text-slate-400">
                                    Belum ada penugasan jadwal kerja harian staf.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-100">
                {{ $employeeSchedules->links() }}
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 7: PAYROLL ENGINE BULANAN & BATCH RUN                      -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'payrolls'" class="space-y-4">
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-slate-900">Riwayat Batch Penggajian (Payroll Engine)</h2>
                <p class="text-xs text-slate-500">Kalkulasi bulanan kompensasi staf, cetak slip gaji digital, dan ekspor transfer BCA/Mandiri.</p>
            </div>
            <a href="{{ route('hrm.payrolls.create') }}"
               class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold transition flex items-center space-x-1.5 shadow-sm">
                <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Buat Batch Payroll Baru (Wizard)</span>
            </a>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600">
                    <thead class="bg-slate-50 text-slate-500 font-bold text-[11px] tracking-normal border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3.5">Periode Penggajian</th>
                            <th class="px-4 py-3.5">Status Siklus</th>
                            <th class="px-4 py-3.5">Jumlah Staf</th>
                            <th class="px-4 py-3.5">Total Take Home Pay (Net)</th>
                            <th class="px-4 py-3.5 text-right">Aksi & Ekspor</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($payrolls as $run)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-3.5 font-bold font-mono text-base text-slate-900">
                                    {{ $run->period }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold
                                        {{ $run->status === 'DISBURSED' ? 'bg-emerald-100 text-emerald-800' : ($run->status === 'APPROVED' ? 'bg-sky-100 text-sky-800' : 'bg-slate-100 text-slate-700') }}">
                                        {{ $run->status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 font-bold text-slate-700">
                                    {{ $run->payslips->count() }} Orang
                                </td>
                                <td class="px-4 py-3.5 font-mono font-semibold text-slate-900 text-sm">
                                    Rp {{ number_format((float) $run->payslips->sum('net'), 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-slate-100 shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">
                                    <div class="flex items-center justify-end space-x-2">
                                        <a href="{{ route('hrm.payrolls.show', $run->id) }}"
                                           class="px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs transition">
                                            Rincian & Audit &rarr;
                                        </a>
                                        <a href="{{ route('hrm.payrolls.export-bank', $run->id) }}"
                                           class="px-2.5 py-1.5 rounded-xl bg-purple-50 hover:bg-purple-100 text-purple-700 font-bold text-xs border border-purple-200 transition"
                                           title="Download CSV Bank BCA">
                                            CSV BCA
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-8 text-center text-slate-400">
                                    Belum ada batch payroll yang dibuat. Klik tombol di atas untuk memulai.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-100">
                {{ $payrolls->links() }}
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 8: KASBON & PINJAMAN KARYAWAN (LOANS)                      -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'loans'" class="space-y-4">
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-slate-900">Manajemen Kasbon & Pinjaman Karyawan</h2>
                <p class="text-xs text-slate-500">Plafon kasbon, tenor cicilan, sisa saldo, dan riwayat pemotongan gaji otomatis.</p>
            </div>
            <button type="button" @click="showCashAdvanceModal = true"
                    class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold transition flex items-center space-x-1.5">
                <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Terbitkan Kasbon Baru</span>
            </button>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-600">
                    <thead class="bg-slate-50 text-slate-500 font-bold text-[11px] tracking-normal border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3.5">Tanggal</th>
                            <th class="px-4 py-3.5">Pegawai</th>
                            <th class="px-4 py-3.5">Plafon Nominal</th>
                            <th class="px-4 py-3.5">Tenor</th>
                            <th class="px-4 py-3.5">Sisa Saldo Pinjaman</th>
                            <th class="px-4 py-3.5">Status</th>
                            <th class="px-4 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($loans as $loan)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-3.5 font-mono text-slate-800">
                                    {{ $loan->created_at?->format('d/m/Y') }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-900">{{ $loan->employee?->full_name }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $loan->employee?->position }}</div>
                                </td>
                                <td class="px-4 py-3.5 font-mono font-bold text-slate-900">
                                    Rp {{ number_format((float) $loan->amount, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3.5 font-bold text-slate-700">
                                    {{ $loan->installments }} Bulan
                                </td>
                                <td class="px-4 py-3.5 font-mono font-bold text-amber-700">
                                    Rp {{ number_format((float) $loan->balance, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3.5">
                                    @php
                                        $loanBadgeClass = match($loan->status) {
                                            'ACTIVE' => 'bg-amber-100 text-amber-800',
                                            'PENDING_APPROVAL' => 'bg-sky-100 text-sky-800',
                                            'REJECTED' => 'bg-rose-100 text-rose-800',
                                            default => 'bg-emerald-100 text-emerald-800',
                                        };
                                    @endphp
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $loanBadgeClass }}">
                                        {{ $loan->status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-slate-100 shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">
                                    @if($loan->status === 'PENDING_APPROVAL')
                                        <div class="inline-flex items-center space-x-1.5">
                                            <form method="POST" action="{{ route('hrm.loans.approve', $loan->id) }}">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] transition">
                                                    Setujui
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('hrm.loans.reject', $loan->id) }}">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-100 hover:bg-rose-200 text-rose-700 font-bold text-[11px] transition">
                                                    Tolak
                                                </button>
                                            </form>
                                        </div>
                                    @elseif($loan->status === 'ACTIVE')
                                        <form method="POST" action="{{ route('hrm.loans.cancel', $loan->id) }}" onsubmit="return confirmSweetAlert(event, 'Selesaikan/lunaskan kasbon ini secara manual?', { isDanger: false, confirmText: 'Ya, Selesaikan', icon: 'question' });">
                                            @csrf
                                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px] transition">
                                                Lunaskan
                                            </button>
                                        </form>
                                    @elseif($loan->status === 'REJECTED')
                                        <span class="text-rose-500 text-[11px] font-semibold">Ditolak</span>
                                    @else
                                        <span class="text-slate-400 text-[11px]">Tuntas</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-8 text-center text-slate-400">
                                    Belum ada catatan kasbon karyawan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-100">
                {{ $loans->links() }}
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 9: INVENTARIS ASET PERUSAHAAN (ASSETS)                     -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'assets'" class="space-y-4">
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-slate-900">Aset & Inventaris Staf Lapangan</h2>
                <p class="text-xs text-slate-500">Laptop kantor, Handy Talkie (HT) TPS Pelabuhan, ID Card Pass Bandara, dan perlengkapan dinas.</p>
            </div>
            <button type="button" @click="showCreateAssetModal = true"
                    class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold transition flex items-center space-x-1.5">
                <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Tambah Aset Baru</span>
            </button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @forelse($assets as $asset)
                <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs flex flex-col justify-between space-y-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-mono text-[11px] font-bold text-slate-400">{{ $asset->code }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $asset->status === 'AVAILABLE' ? 'bg-emerald-100 text-emerald-800' : 'bg-sky-100 text-sky-800' }}">
                                {{ $asset->status }}
                            </span>
                        </div>
                        <h3 class="text-base font-bold text-slate-900 leading-snug">{{ $asset->name }}</h3>
                        <div class="text-xs text-slate-500 mt-1">
                            Nilai Beli: Rp {{ number_format((float) ($asset->purchase_value ?? 0), 0, ',', '.') }}
                        </div>
                    </div>

                    <div class="p-3 rounded-2xl bg-slate-50 border border-slate-100 text-xs">
                        @if($asset->currentAssignment)
                            <div class="text-[11px] text-slate-400 uppercase font-bold">Dipinjam Oleh:</div>
                            <div class="font-bold text-slate-800 mt-0.5">{{ $asset->currentAssignment->employee?->full_name }}</div>
                            <div class="text-[11px] text-slate-500">Sejak: {{ $asset->currentAssignment->assigned_at ? $asset->currentAssignment->assigned_at->format('d/m/Y') : '-' }}</div>
                        @else
                            <div class="text-slate-400 italic">Siap diserahterimakan (Tersedia)</div>
                        @endif
                    </div>

                    <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-50">
                        @if($asset->status === 'AVAILABLE')
                            <button type="button" @click="selectedAssetId = '{{ $asset->id }}'; selectedAssetName = '{{ $asset->name }}'; showAssignAssetModal = true"
                                    class="px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                                Serahkan ke Staf
                            </button>
                        @elseif($asset->currentAssignment)
                            <form method="POST" action="{{ route('hrm.assets.return', $asset->currentAssignment->id) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition">
                                    Catat Pengembalian
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 text-center text-slate-400">
                    Belum ada data inventaris aset perusahaan.
                </div>
            @endforelse
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 10: ANALITIK SDM & REKAP ABSENSI BULANAN (ENTERPRISE)      -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'analytics'" x-cloak class="space-y-5">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="text-[11px] font-semibold text-slate-500">Pegawai Kantor (OFFICE)</div>
                <div class="text-2xl font-bold text-slate-900 mt-1">{{ $workforceAnalytics['by_work_mode']['OFFICE'] }}</div>
            </div>
            <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="text-[11px] font-semibold text-slate-500">Tim Lapangan (FIELD / HYBRID)</div>
                <div class="text-2xl font-bold text-sky-600 mt-1">
                    {{ $workforceAnalytics['by_work_mode']['FIELD'] + $workforceAnalytics['by_work_mode']['HYBRID'] }}
                </div>
            </div>
            <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="text-[11px] font-semibold text-slate-500">Kepatuhan Biometrik UU PDP</div>
                <div class="text-2xl font-bold text-emerald-600 mt-1">{{ $workforceAnalytics['consent_compliance_pct'] }}%</div>
            </div>
            <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="text-[11px] font-semibold text-slate-500">Kontrak Segera Berakhir (&lt;30 hr)</div>
                <div class="text-2xl font-bold {{ $workforceAnalytics['expiring_contracts_count'] > 0 ? 'text-amber-600' : 'text-slate-400' }} mt-1">
                    {{ $workforceAnalytics['expiring_contracts_count'] }}
                </div>
            </div>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden p-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 mb-4 border-b border-slate-100">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Rekapitulasi Kehadiran, Lapangan, Lembur &amp; Cuti Bulanan</h3>
                    <p class="text-xs text-slate-500">Periode {{ sprintf('%04d-%02d', $recapYear, $recapMonth) }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <form method="GET" action="{{ route('hrm.index') }}" class="flex items-center gap-2 text-xs">
                        <input type="hidden" name="tab" value="analytics">
                        <select name="recap_month" class="px-2.5 py-1.5 rounded-xl border border-slate-200 text-xs">
                            @for($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" {{ $recapMonth === $m ? 'selected' : '' }}>{{ \Carbon\Carbon::create()->month($m)->translatedFormat('F') }}</option>
                            @endfor
                        </select>
                        <input type="number" step="any" name="recap_year" value="{{ $recapYear }}" min="2024" max="2035" class="w-20 px-2.5 py-1.5 rounded-xl border border-slate-200 text-xs">
                        <button type="submit" class="px-3 py-1.5 rounded-xl bg-sky-600 text-white font-semibold text-xs">Filter</button>
                    </form>
                    <a href="{{ route('hrm.attendance.monthly-recap.export', ['year' => $recapYear, 'month' => $recapMonth]) }}"
                       class="px-3 py-1.5 rounded-xl bg-slate-900 text-white font-semibold text-xs hover:bg-slate-800">
                        Export Rekap CSV
                    </a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50 text-slate-500 uppercase text-[11px] border-b border-slate-200">
                            <th class="py-2.5 px-3">NIK</th>
                            <th class="py-2.5 px-3">Nama Pegawai</th>
                            <th class="py-2.5 px-3">Tim &amp; Mode</th>
                            <th class="py-2.5 px-3 text-right">Hadir</th>
                            <th class="py-2.5 px-3 text-right">Valid</th>
                            <th class="py-2.5 px-3 text-right">Lapangan</th>
                            <th class="py-2.5 px-3 text-right">Lembur (Jam)</th>
                            <th class="py-2.5 px-3 text-right">Cuti (Hari)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($monthlyRecap as $rec)
                        <tr class="hover:bg-slate-50/70">
                            <td class="py-2 px-3 font-mono text-slate-500">{{ $rec['nik'] }}</td>
                            <td class="py-2 px-3 font-semibold text-slate-900">{{ $rec['full_name'] }}</td>
                            <td class="py-2 px-3">{{ $rec['team'] }} &bull; {{ $rec['work_mode'] }}</td>
                            <td class="py-2 px-3 text-right font-semibold">{{ $rec['present_days'] }} hr</td>
                            <td class="py-2 px-3 text-right text-emerald-600 font-semibold">{{ $rec['valid_days'] }}</td>
                            <td class="py-2 px-3 text-right text-sky-600 font-semibold">{{ $rec['field_days'] }}</td>
                            <td class="py-2 px-3 text-right">{{ $rec['overtime_hours'] }}</td>
                            <td class="py-2 px-3 text-right">{{ $rec['leave_days'] }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="8" class="py-8 text-center text-slate-400">Belum ada data pegawai aktif.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: IMPORT PEGAWAI DENGAN LIVE PREVIEW                      -->
    <!-- ============================================================== -->
    <div x-show="showImportEmployeeModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         role="dialog" aria-modal="true">
        <div @click="showImportEmployeeModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-4xl p-5 sm:p-6 shadow-2xl border border-slate-200 dark:border-white/10 space-y-4 max-h-[92vh] flex flex-col pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-white/10">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Import Data Pegawai dari Excel / CSV</h3>
                <button type="button" @click="showImportEmployeeModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-2 cursor-pointer" aria-label="Tutup Modal Import Pegawai">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Upload Area -->
            <div class="border-2 border-dashed border-slate-200 dark:border-white/15 hover:border-sky-400 rounded-2xl p-6 text-center cursor-pointer transition bg-slate-50/50 dark:bg-white/[0.03]">
                <input type="file" @change="handleImportEmployeeFile($event)" accept=".csv,.txt" class="hidden" id="empFileInput">
                <label for="empFileInput" class="cursor-pointer block space-y-2">
                    <svg class="w-10 h-10 text-sky-500 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                    <div class="text-xs font-bold text-slate-800 dark:text-white" x-text="importEmployeeFileName || 'Pilih atau Tarik File CSV Pegawai ke Sini'"></div>
                    <div class="text-[11px] text-slate-400">Gunakan format template yang sesuai untuk mapping otomatis NIK, Nama, dan Gaji.</div>
                </label>
            </div>

            <!-- Preview Data Table -->
            <template x-if="importEmployeeLoading">
                <div class="py-8 text-center text-xs font-bold text-slate-500">
                    Menganalisa dan memvalidasi baris CSV...
                </div>
            </template>

            <template x-if="importEmployeePreview">
                <div class="space-y-3 flex-1 overflow-y-auto custom-scrollbar">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-slate-800 dark:text-white">
                            Total: <span x-text="importEmployeePreview.total_count"></span> |
                            Valid: <span class="text-emerald-600" x-text="importEmployeePreview.valid_count"></span> |
                            Duplikat: <span class="text-amber-600" x-text="importEmployeePreview.duplicate_count"></span>
                        </span>

                        <div class="flex items-center space-x-2">
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 font-bold">Jika Duplikat:</span>
                            <select x-model="importEmployeeDuplicateStrategy" class="text-xs font-bold px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                                <option value="skip">Lewati (Skip)</option>
                                <option value="overwrite">Timpa (Overwrite)</option>
                            </select>
                        </div>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-white/10">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 dark:bg-white/[0.04] text-slate-500 dark:text-slate-400 font-bold text-[11px] uppercase border-b border-slate-200 dark:border-white/10">
                                <tr>
                                    <th class="px-3 py-2">NIK</th>
                                    <th class="px-3 py-2">Nama</th>
                                    <th class="px-3 py-2">Jabatan</th>
                                    <th class="px-3 py-2">Divisi</th>
                                    <th class="px-3 py-2">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                <template x-for="r in importEmployeePreview.rows.slice(0, 8)" :key="r.nik">
                                    <tr>
                                        <td class="px-3 py-2 font-mono" x-text="r.nik"></td>
                                        <td class="px-3 py-2 font-bold" x-text="r.name"></td>
                                        <td class="px-3 py-2 text-slate-600 dark:text-slate-300" x-text="r.position"></td>
                                        <td class="px-3 py-2" x-text="r.team"></td>
                                        <td class="px-3 py-2">
                                            <span class="px-2 py-0.5 rounded text-[11px] font-bold"
                                                  :class="r.is_duplicate ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'"
                                                  x-text="r.is_duplicate ? 'DUPLIKAT' : 'SIAP'"></span>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>

            <!-- Modal Action Buttons -->
            <div class="flex justify-end space-x-2 pt-3 border-t border-slate-100 dark:border-white/10">
                <button type="button" @click="showImportEmployeeModal = false" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 text-slate-700 dark:text-slate-200 text-xs font-bold cursor-pointer">
                    Batal
                </button>
                <button type="button" @click="executeEmployeeImport()" :disabled="!importEmployeePreview"
                        class="px-5 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white text-xs font-bold transition shadow-sm disabled:opacity-40 cursor-pointer">
                    Eksekusi Import Sekarang
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: IMPORT PRESENSI MESIN                                   -->
    <!-- ============================================================== -->
    <div x-show="showImportAttendanceModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         role="dialog" aria-modal="true">
        <div @click="showImportAttendanceModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[92vh] overflow-y-auto p-5 sm:p-6 shadow-2xl border border-slate-200 dark:border-white/10 space-y-4 pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-white/10">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Import Log Mesin Presensi / Fingerprint</h3>
                <button type="button" @click="showImportAttendanceModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-2 cursor-pointer" aria-label="Tutup Modal Presensi">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="border-2 border-dashed border-slate-200 dark:border-white/15 hover:border-sky-400 rounded-2xl p-6 text-center cursor-pointer transition bg-slate-50/50 dark:bg-white/[0.03]">
                <input type="file" @change="handleImportAttendanceFile($event)" accept=".csv,.txt" class="hidden" id="attFileInput">
                <label for="attFileInput" class="cursor-pointer block space-y-2">
                    <svg class="w-10 h-10 text-emerald-500 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div class="text-xs font-bold text-slate-800 dark:text-white" x-text="importAttendanceFileName || 'Pilih File CSV Presensi Mesin'"></div>
                    <div class="text-[11px] text-slate-400">Format: NIK, Tanggal (YYYY-MM-DD), Jam Masuk (HH:MM), Jam Pulang (HH:MM).</div>
                </label>
            </div>

            <div class="flex justify-end space-x-2 pt-3 border-t border-slate-100 dark:border-white/10">
                <button type="button" @click="showImportAttendanceModal = false" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 text-slate-700 dark:text-slate-200 text-xs font-bold cursor-pointer">
                    Batal
                </button>
                <button type="button" @click="executeAttendanceImport()" :disabled="!importAttendancePreview"
                        class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition shadow-sm disabled:opacity-40 cursor-pointer">
                    Proses Log Presensi
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: TAMBAH PEGAWAI BARU                                     -->
    <!-- ============================================================== -->
    <div x-show="showCreateEmployeeModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         role="dialog" aria-modal="true">
        <div @click="showCreateEmployeeModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-4xl p-5 sm:p-6 shadow-2xl border border-slate-200 dark:border-white/10 space-y-4 max-h-[92vh] overflow-y-auto custom-scrollbar pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-white/10">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Pegawai &amp; Buat Kontrak Kerja</h3>
                <button type="button" @click="showCreateEmployeeModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-2 cursor-pointer" aria-label="Tutup Modal Pegawai">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('hrm.employees.store') }}" class="space-y-4 text-xs">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">NIK (Nomor Induk Karyawan)</label>
                        <input type="text" name="nik" placeholder="Contoh: GENIE-00105" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-sky-500/20 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Lengkap</label>
                        <input type="text" name="full_name" placeholder="Nama lengkap karyawan" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-sky-500/20">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Email Akun (Opsional)</label>
                        <input type="email" name="email" placeholder="nama@genie.test"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-sky-500/20">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Divisi / Tim Operasional</label>
                        <select name="team" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-sky-500/20 font-bold">
                            @foreach($teams as $t)
                                <option value="{{ $t }}">{{ $t }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Jabatan / Posisi</label>
                        <input type="text" name="position" placeholder="Contoh: Customs Specialist PPJK" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-sky-500/20">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Gaji Pokok (Nominal Rp)</label>
                        <input type="number" step="any" name="base_salary" placeholder="5000000" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-sky-500/20 font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Jenis Perjanjian Kerja</label>
                        <select name="contract_kind" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-bold">
                            <option value="PKWT">PKWT (Kontrak Waktu Tertentu)</option>
                            <option value="PKWTT">PKWTT (Pegawai Tetap)</option>
                            <option value="INTERNSHIP">Magang (Internship)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Kebijakan Lokasi Absen</label>
                        <select name="work_mode" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-bold">
                            <option value="">Otomatis sesuai Divisi</option>
                            <option value="OFFICE">Lokasi Kantor (Wajib Geofence)</option>
                            <option value="ANYWHERE">Bebas Lokasi (Dimana Saja)</option>
                            <option value="FIELD">Lapangan (Bebas Lokasi + Tracking)</option>
                            <option value="HYBRID">Fleksibel (Kantor &amp; Dimana Saja)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Tanggal Mulai Bekerja</label>
                        <input type="date" name="start_date" value="{{ date('Y-m-d') }}" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-sky-500/20">
                    </div>
                </div>

                <div class="flex justify-end space-x-2 pt-3 border-t border-slate-100 dark:border-white/10">
                    <button type="button" @click="showCreateEmployeeModal = false" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 text-slate-700 dark:text-slate-200 font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold shadow-sm cursor-pointer">
                        Simpan Pegawai
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: EDIT DATA PEGAWAI & KEBIJAKAN LOKASI ABSEN             -->
    <!-- ============================================================== -->
    <div x-show="showEditEmployeeModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         role="dialog" aria-modal="true">
        <div @click="showEditEmployeeModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-4xl p-5 sm:p-6 shadow-2xl border border-slate-200 dark:border-white/10 space-y-4 max-h-[92vh] overflow-y-auto custom-scrollbar pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-white/10">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Data Pegawai &amp; Lokasi Absensi</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Perbarui identitas karyawan, rekening payroll, dan kebijakan lokasi absen (Lokasi Kantor vs Bebas Lokasi).</p>
                </div>
                <button type="button" @click="showEditEmployeeModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-2 cursor-pointer" aria-label="Tutup Modal Edit Pegawai">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" :action="'{{ url('/hrm/employees') }}/' + editEmpForm.id" class="space-y-4 text-xs">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">NIK (Nomor Induk Karyawan)</label>
                        <input type="text" name="nik" x-model="editEmpForm.nik" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Lengkap *</label>
                        <input type="text" name="full_name" x-model="editEmpForm.full_name" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Email Login Terhubung</label>
                        <input type="email" name="email" x-model="editEmpForm.email" placeholder="Opsional jika punya akun"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">No. HP / WhatsApp</label>
                        <input type="text" name="phone" x-model="editEmpForm.phone" placeholder="08xxxxxxxxxx"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Divisi / Tim *</label>
                        <select name="team" x-model="editEmpForm.team" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-bold">
                            @foreach($teams as $t)
                                <option value="{{ $t }}">{{ $t }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Jabatan / Posisi *</label>
                        <input type="text" name="position" x-model="editEmpForm.position" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Status Karyawan *</label>
                        <select name="status" x-model="editEmpForm.status" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-bold">
                            <option value="ACTIVE">ACTIVE (Aktif)</option>
                            <option value="INACTIVE">INACTIVE (Nonaktif)</option>
                            <option value="RESIGNED">RESIGNED (Mengundurkan Diri)</option>
                            <option value="TERMINATED">TERMINATED (PHK)</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Kebijakan Lokasi Absen *</label>
                        <select name="work_mode" x-model="editEmpForm.work_mode" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-bold">
                            <option value="OFFICE">Lokasi Kantor (Wajib berada di Radius Geofence Kantor / TPS)</option>
                            <option value="ANYWHERE">Bebas Lokasi (Bisa Absen Dimana Saja Tanpa Kunci Geofence)</option>
                            <option value="FIELD">Lapangan / Luar Kantor (Bebas Lokasi + Tracking Rute)</option>
                            <option value="HYBRID">Fleksibel Hybrid (Lokasi Kantor &amp; Bebas Lokasi)</option>
                            <option value="REMOTE">WFH / Remote (Dimana Saja)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Tanggal Mulai Kerja</label>
                        <input type="date" name="start_date" x-model="editEmpForm.start_date"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Gaji Pokok (Rp) *</label>
                        <input type="number" step="any" name="base_salary" x-model="editEmpForm.base_salary" min="0" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Bank</label>
                        <input type="text" name="bank_name" x-model="editEmpForm.bank_name" placeholder="BCA / Mandiri"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">No. Rekening</label>
                        <input type="text" name="bank_account_number" x-model="editEmpForm.bank_account_number"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Status PTKP</label>
                        <input type="text" name="tax_ptkp_status" x-model="editEmpForm.tax_ptkp_status" placeholder="TK/0, K/1"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">NPWP</label>
                        <input type="text" name="tax_id_npwp" x-model="editEmpForm.tax_id_npwp" placeholder="15/16 digit NPWP / NIK"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono">
                    </div>
                </div>

                <div class="flex justify-end space-x-2 pt-3 border-t border-slate-100 dark:border-white/10">
                    <button type="button" @click="showEditEmployeeModal = false" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 text-slate-700 dark:text-slate-200 font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white font-bold shadow-sm cursor-pointer">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: TAMBAH / EDIT TITIK GEOFENCE LOKASI KERJA (PETA MAPS)   -->
    <!-- ============================================================== -->
    <div x-show="showCreateLocationModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         role="dialog" aria-modal="true">
        <div @click="showCreateLocationModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-4xl p-5 sm:p-6 shadow-2xl border border-slate-200 dark:border-white/10 space-y-4 max-h-[92vh] overflow-y-auto pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-white/10">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white"
                        x-text="locationModalMode === 'edit' ? 'Edit Titik Geofence & Lokasi Peta' : 'Tambah Titik Geofence Baru via Peta'"></h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Klik peta, geser pin, cari nama tempat, atau gunakan GPS perangkat saat ini.</p>
                </div>
                <button type="button" @click="showCreateLocationModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-2 cursor-pointer" aria-label="Tutup Modal Geofence">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Bar Pencarian Lokasi & Tombol GPS Saat Ini -->
            <div class="space-y-2 text-xs">
                <div class="flex flex-col sm:flex-row gap-2">
                    <div class="relative flex-1">
                        <input type="text"
                               x-model="locSearchQuery"
                               @keydown.enter.prevent="searchMapPlace()"
                               placeholder="Cari nama lokasi di peta (cth: Tanjung Priok, Kantor SCBD, Bandara Soetta)..."
                               class="w-full pl-3.5 pr-20 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                        <button type="button"
                                @click="searchMapPlace()"
                                :disabled="locSearching"
                                class="absolute right-1.5 top-1.5 px-3 py-1 rounded-lg bg-slate-900 dark:bg-[#0A84FF] text-white text-[11px] font-bold cursor-pointer">
                            <span x-text="locSearching ? 'Cari...' : 'Cari Peta'"></span>
                        </button>
                    </div>
                    <button type="button"
                            @click="useCurrentGpsForLocation()"
                            :disabled="locGpsLoading"
                            class="px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold flex items-center justify-center gap-1.5 cursor-pointer shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span x-text="locGpsLoading ? 'Mengunci GPS...' : 'Gunakan GPS Saya'"></span>
                    </button>
                </div>

                <!-- Dropdown Hasil Pencarian OpenStreetMap -->
                <div x-show="locSearchResults.length > 0" x-cloak class="rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] divide-y divide-slate-100 dark:divide-white/10 max-h-40 overflow-y-auto shadow-md">
                    <template x-for="(item, idx) in locSearchResults" :key="idx">
                        <button type="button" @click="pickSearchResult(item)" class="w-full text-left px-3 py-2 hover:bg-sky-50 dark:hover:bg-sky-500/20 text-[11px] text-slate-700 dark:text-slate-200 cursor-pointer flex items-start justify-between gap-2">
                            <span x-text="item.display_name"></span>
                            <span class="font-mono text-[11px] text-sky-600 dark:text-sky-400 shrink-0" x-text="parseFloat(item.lat).toFixed(4) + ', ' + parseFloat(item.lon).toFixed(4)"></span>
                        </button>
                    </template>
                </div>

                <div x-show="locGpsStatus" x-cloak class="text-[11px] font-medium text-emerald-700 dark:text-emerald-400" x-text="locGpsStatus"></div>

                <!-- Canvas Peta Leaflet Interaktif -->
                <div id="locationPickerMap" class="hrm-leaflet-map w-full h-64 sm:h-72 rounded-2xl border border-slate-200 dark:border-white/15 overflow-hidden bg-slate-100 dark:bg-slate-900"></div>
            </div>

            <form method="POST"
                  :action="locationModalMode === 'edit' ? '{{ url('/hrm/locations') }}/' + locForm.id : '{{ route('hrm.locations.store') }}'"
                  class="space-y-3.5 text-xs">
                @csrf
                <input type="hidden" name="_method" :value="locationModalMode === 'edit' ? 'PUT' : 'POST'">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Lokasi Titik Tugas *</label>
                        <input type="text" name="name" x-model="locForm.name" placeholder="Contoh: Terminal Petikemas Koja TPS Priok" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-sky-500/20">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Alamat / Keterangan</label>
                        <input type="text" name="address" x-model="locForm.address" placeholder="Otomatis terisi dari peta atau ketik manual"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Latitude (Otomatis dari Peta)</label>
                        <input type="number" step="any" name="lat" x-model="locForm.lat" @input="syncPickerFromInputs()" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Longitude (Otomatis dari Peta)</label>
                        <input type="number" step="any" name="lng" x-model="locForm.lng" @input="syncPickerFromInputs()" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono">
                    </div>
                    <div class="col-span-2 sm:col-span-1">
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Radius Toleransi (Meter)</label>
                        <input type="number" step="any" name="radius_m" x-model.number="locForm.radius_m" @input="syncPickerFromInputs()" min="20" max="5000" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono">
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <label class="inline-flex items-center gap-2 cursor-pointer text-slate-700 dark:text-slate-300 font-semibold">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" x-model="locForm.is_active"
                               class="rounded border-slate-300 text-[#0284c7] focus:ring-[#0284c7]">
                        <span>Titik Geofence Aktif</span>
                    </label>
                    <div class="flex items-center gap-2 text-[11px] text-slate-500 dark:text-slate-400">
                        <span>Geser slider radius:</span>
                        <input type="range" min="20" max="2000" step="10" x-model.number="locForm.radius_m" @input="syncPickerFromInputs()" class="w-28 accent-[#0284c7]">
                    </div>
                </div>

                <div class="flex justify-end space-x-2 pt-3 border-t border-slate-100 dark:border-white/10">
                    <button type="button" @click="showCreateLocationModal = false" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 text-slate-700 dark:text-slate-200 font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white font-bold cursor-pointer"
                            x-text="locationModalMode === 'edit' ? 'Perbarui Lokasi' : 'Simpan Titik Geofence'"></button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: TAMBAH MASTER SHIFT                                     -->
    <!-- ============================================================== -->
    <div x-show="showCreateShiftModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         role="dialog" aria-modal="true">
        <div @click="showCreateShiftModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[92vh] overflow-y-auto p-5 sm:p-6 shadow-2xl border border-slate-200 dark:border-white/10 space-y-4 pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-white/10">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Master Shift Jam Kerja</h3>
                <button type="button" @click="showCreateShiftModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-2 cursor-pointer" aria-label="Tutup Modal Shift">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('hrm.shifts.store') }}" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Shift</label>
                    <input type="text" name="name" placeholder="Contoh: Shift 3 Bongkar Muat Malam" required
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Jam Masuk (HH:MM)</label>
                        <input type="time" name="start_time" value="08:00" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Jam Pulang (HH:MM)</label>
                        <input type="time" name="end_time" value="17:00" required
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 items-center">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Toleransi (Menit)</label>
                        <input type="number" step="any" name="grace_period_minutes" value="15" min="0" max="120"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                    <div class="pt-4">
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input type="checkbox" name="is_night_shift" value="1" class="rounded border-slate-300 text-indigo-600">
                            <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Shift Malam (24 Jam)</span>
                        </label>
                    </div>
                </div>

                <div class="flex justify-end space-x-2 pt-3 border-t border-slate-100 dark:border-white/10">
                    <button type="button" @click="showCreateShiftModal = false" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 text-slate-700 dark:text-slate-200 font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white font-bold cursor-pointer">
                        Simpan Shift
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: PENUGASAN JADWAL KERJA STAF                             -->
    <!-- ============================================================== -->
    <div x-show="showCreateScheduleModal" x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         role="dialog" aria-modal="true">
        <div @click="showCreateScheduleModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[92vh] overflow-y-auto p-5 sm:p-6 shadow-2xl border border-slate-200 dark:border-white/10 space-y-4 pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-white/10">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Tugaskan Shift ke Karyawan</h3>
                <button type="button" @click="showCreateScheduleModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-2 cursor-pointer" aria-label="Tutup Modal Jadwal">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('hrm.schedules.store') }}" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Pilih Pegawai</label>
                    <select name="employee_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-bold">
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->full_name }} ({{ $emp->nik }} - {{ $emp->position }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Pilih Shift</label>
                    <select name="shift_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-bold">
                        @foreach($workShifts as $sh)
                            <option value="{{ $sh->id }}">{{ $sh->name }} ({{ $sh->formatted_hours }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Tanggal Tugas</label>
                    <input type="date" name="work_date" value="{{ date('Y-m-d') }}" required
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                </div>

                <div class="flex justify-end space-x-2 pt-3 border-t border-slate-100 dark:border-white/10">
                    <button type="button" @click="showCreateScheduleModal = false" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 text-slate-700 dark:text-slate-200 font-bold cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0071E3] text-white font-bold cursor-pointer">
                        Tugaskan Shift
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: PREVIEW FOTO PRESENSI ZOOM                              -->
    <!-- ============================================================== -->
    <div x-show="showPhotoModal" x-cloak
         class="fixed inset-0 z-[200] flex items-center justify-center p-4 sm:p-6"
         role="dialog" aria-modal="true">
        <div @click="showPhotoModal = false" class="fixed inset-0 bg-black/80 backdrop-blur-md"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-xl bg-slate-900 rounded-3xl p-4 border border-white/15 shadow-2xl">
            <button type="button" @click="showPhotoModal = false"
                    class="absolute -top-3 -right-3 w-8 h-8 rounded-full bg-slate-800 text-white flex items-center justify-center hover:bg-slate-700 cursor-pointer"
                    aria-label="Tutup Preview Foto">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
            <img :src="activePhotoUrl" class="w-full h-80 object-cover rounded-2xl" alt="Foto Selfie Presensi" />
            <div class="text-center text-xs font-mono text-slate-400 mt-2">Foto Verifikasi Biometrik Satelit</div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" referrerpolicy="no-referrer"></script>
<script>
window.HrmGeoMap = (function () {
    let overviewMap = null;
    const overviewMarkers = {};
    let pickerMap = null;
    let pickerMarker = null;
    let pickerCircle = null;
    let onPickerChange = null;

    @php
        $savedLocationsJson = $allLocations->map(function ($l) {
            return [
                'id' => $l->id,
                'name' => $l->name,
                'address' => $l->address,
                'lat' => (float) $l->lat,
                'lng' => (float) $l->lng,
                'radius_m' => (int) $l->radius_m,
                'is_active' => (bool) $l->is_active,
            ];
        })->values();
    @endphp
    const savedLocations = @json($savedLocationsJson);

    function escHtml(v) {
        return String(v || '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function addOsmLayer(map) {
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19
        }).addTo(map);
    }

    function reverseGeocode(lat, lng, cb) {
        fetch('https://nominatim.openstreetmap.org/reverse?format=json&lat=' + encodeURIComponent(lat) + '&lon=' + encodeURIComponent(lng), {
            headers: { 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(data => {
            if (cb) cb(data && data.display_name ? data.display_name : '');
        })
        .catch(() => {});
    }

    function initOverview() {
        const el = document.getElementById('locationsOverviewMap');
        if (!el || typeof L === 'undefined') return;

        if (!overviewMap) {
            const first = savedLocations[0] || { lat: -6.1038, lng: 106.8837 };
            overviewMap = L.map(el, { center: [first.lat, first.lng], zoom: 13 });
            addOsmLayer(overviewMap);

            const bounds = [];
            savedLocations.forEach((loc) => {
                if (isNaN(loc.lat) || isNaN(loc.lng)) return;
                const color = loc.is_active ? '#0284c7' : '#64748b';
                L.circle([loc.lat, loc.lng], {
                    color: color,
                    fillColor: color,
                    fillOpacity: 0.16,
                    radius: loc.radius_m || 250
                }).addTo(overviewMap);

                const marker = L.marker([loc.lat, loc.lng]).addTo(overviewMap);
                marker.bindPopup(
                    '<div style="min-width:170px;font-size:12px;">' +
                    '<strong>' + escHtml(loc.name || 'Lokasi') + '</strong><br>' +
                    '<span style="color:#64748b;">' + escHtml(loc.address || 'Alamat belum diatur') + '</span><br>' +
                    '<span style="font-family:monospace;font-size:11px;">' + loc.lat.toFixed(6) + ', ' + loc.lng.toFixed(6) + ' • ' + (loc.radius_m || 250) + 'm</span>' +
                    '</div>'
                );
                overviewMarkers[loc.id] = marker;
                bounds.push([loc.lat, loc.lng]);
            });

            if (bounds.length > 1) {
                overviewMap.fitBounds(bounds, { padding: [32, 32], maxZoom: 15 });
            }
        }

        setTimeout(() => overviewMap && overviewMap.invalidateSize(), 180);
    }

    function focusLocation(locId) {
        initOverview();
        const loc = savedLocations.find(l => String(l.id) === String(locId));
        if (loc && overviewMap) {
            overviewMap.flyTo([loc.lat, loc.lng], 16, { duration: 0.6 });
            const marker = overviewMarkers[loc.id];
            if (marker) {
                setTimeout(() => marker.openPopup(), 350);
            }
            document.getElementById('locationsOverviewMap')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    function initPicker(lat, lng, radius, callback) {
        onPickerChange = callback;
        const el = document.getElementById('locationPickerMap');
        if (!el || typeof L === 'undefined') return;

        const safeLat = isNaN(parseFloat(lat)) ? -6.1038 : parseFloat(lat);
        const safeLng = isNaN(parseFloat(lng)) ? 106.8837 : parseFloat(lng);
        const safeRad = Math.max(20, parseInt(radius || 300, 10) || 300);

        if (!pickerMap) {
            pickerMap = L.map(el, { center: [safeLat, safeLng], zoom: 16 });
            addOsmLayer(pickerMap);

            pickerCircle = L.circle([safeLat, safeLng], {
                color: '#0284c7',
                fillColor: '#38bdf8',
                fillOpacity: 0.22,
                radius: safeRad
            }).addTo(pickerMap);

            pickerMarker = L.marker([safeLat, safeLng], { draggable: true }).addTo(pickerMap);
            pickerMarker.on('dragend', function () {
                const pos = pickerMarker.getLatLng();
                pickerCircle.setLatLng(pos);
                reverseGeocode(pos.lat, pos.lng, (addr) => {
                    if (onPickerChange) onPickerChange(pos.lat, pos.lng, addr);
                });
                if (onPickerChange) onPickerChange(pos.lat, pos.lng, '');
            });

            pickerMap.on('click', function (e) {
                const pos = e.latlng;
                pickerMarker.setLatLng(pos);
                pickerCircle.setLatLng(pos);
                reverseGeocode(pos.lat, pos.lng, (addr) => {
                    if (onPickerChange) onPickerChange(pos.lat, pos.lng, addr);
                });
                if (onPickerChange) onPickerChange(pos.lat, pos.lng, '');
            });
        } else {
            updatePicker(safeLat, safeLng, safeRad, true);
        }

        setTimeout(() => {
            if (pickerMap) {
                pickerMap.invalidateSize();
                pickerMap.setView([safeLat, safeLng], 16);
            }
        }, 220);
    }

    function updatePicker(lat, lng, radius, panTo) {
        if (!pickerMap || !pickerMarker || !pickerCircle) return;
        const safeLat = parseFloat(lat);
        const safeLng = parseFloat(lng);
        const safeRad = Math.max(20, parseInt(radius || 300, 10) || 300);
        if (isNaN(safeLat) || isNaN(safeLng)) return;

        pickerMarker.setLatLng([safeLat, safeLng]);
        pickerCircle.setLatLng([safeLat, safeLng]);
        pickerCircle.setRadius(safeRad);
        if (panTo) {
            pickerMap.setView([safeLat, safeLng], Math.max(pickerMap.getZoom(), 16));
        }
    }

    return { initOverview, focusLocation, initPicker, updatePicker, reverseGeocode };
})();
</script>
@endpush
