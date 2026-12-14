@extends('layouts.app')

@section('title', 'Fixed Assets, Governance & Budget')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{ tab: 'depreciation', editDeed: null, editSh: null, editBg: null }"
     @keydown.escape.window="editDeed = null; editSh = null; editBg = null">

    <x-module-header
        title="Aset Tetap, Tata Kelola & Anggaran"
        subtitle="Depresiasi dan revaluasi aset tetap berkala, histori akta serta pemegang saham, dan manajemen Annual Budget (RKAP)."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Accounting', 'url' => route('accounting.index')],
            ['label' => 'Aset Tetap & Anggaran']
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('accounting.index') }}" class="btn-apple-gray w-full sm:w-auto">
                <i data-lucide="arrow-left" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Kembali ke Buku Besar</span>
            </a>
        </x-slot>
    </x-module-header>

    @php
        $govAssetCount = $assets->count();
        $govBookValue = (float) $assets->sum('book_value');
        $govBudgetTarget = (float) ($budgets->sum('budget_amount_idr') ?? 0);
        $govBudgetReal = (float) ($budgets->sum('realized_amount_idr') ?? 0);
        $govBudgetPct = $govBudgetTarget > 0 ? round(($govBudgetReal / $govBudgetTarget) * 100, 1) : 0;
    @endphp
    <section aria-label="Ringkasan Aset &amp; Tata Kelola"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Aset Tetap Aktif</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">{{ number_format($govAssetCount) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Terdaftar di neraca aset</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Nilai Buku Bersih</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-[#0284c7] dark:text-[#38bdf8]">Rp {{ number_format($govBookValue, 0, ',', '.') }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Setelah akumulasi penyusutan</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Anggaran RKAP</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">Rp {{ number_format($govBudgetTarget, 0, ',', '.') }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Plafon anggaran tahunan</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Serapan Realisasi RKAP</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ $govBudgetPct > 100 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ $govBudgetPct }}%</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">Rp {{ number_format($govBudgetReal, 0, ',', '.') }} terealisasi</div>
            </div>
        </div>
    </section>

    <div class="inline-flex flex-wrap gap-1 p-1 rounded-2xl bg-black/[0.04] dark:bg-white/[0.06] text-xs font-semibold">
        <button type="button" @click="tab = 'depreciation'"
                :class="tab === 'depreciation' ? 'bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-0 px-4 py-2 rounded-xl transition cursor-pointer">1. Penyusutan &amp; Revaluasi Aset</button>
        <button type="button" @click="tab = 'deeds'"
                :class="tab === 'deeds' ? 'bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-0 px-4 py-2 rounded-xl transition cursor-pointer">2. Akta &amp; Pemegang Saham</button>
        <button type="button" @click="tab = 'budget'"
                :class="tab === 'budget' ? 'bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-0 px-4 py-2 rounded-xl transition cursor-pointer">3. Anggaran Tahunan (RKAP)</button>
    </div>

    <!-- TAB 1: Penyusutan Aset Berkala -->
    <div x-show="tab === 'depreciation'" class="space-y-4 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Jalankan Penyusutan Bulanan Aset Perusahaan</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Menghitung penyusutan Garis Lurus / Saldo Menurun ke tabel riwayat penyusutan secara idempoten.</p>
            </div>
            @canany(['accounting.governance.manage', 'accounting.manage', 'finance.manage'])
            <form action="{{ route('accounting.governance.depreciate') }}" method="POST" class="flex flex-wrap items-center gap-2">
                @csrf
                <label for="gov_period_ym" class="sr-only">Periode Penyusutan</label>
                <input id="gov_period_ym" type="month" name="period_ym" value="{{ now()->format('Y-m') }}" required class="h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                <button type="submit" class="btn-apple-filled cursor-pointer">Hitung &amp; Catat Depresiasi</button>
            </form>
            @endcanany
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="table-responsive">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr><th class="p-3">Periode</th><th class="p-3">Aset</th><th class="p-3">Metode</th><th class="p-3 text-right">Beban Susut/Bln</th><th class="p-3 text-right">Akumulasi</th><th class="p-3 text-right">Nilai Buku Akhir</th></tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-slate-800 dark:text-slate-100">
                        @forelse($depreciationLogs as $dl)
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors">
                                <td class="p-3 font-mono font-bold tabular-nums">{{ $dl->period_ym }}</td>
                                <td class="p-3">{{ $dl->asset?->name ?? '-' }}</td>
                                <td class="p-3 font-mono text-[11px] text-slate-600 dark:text-slate-300">{{ $dl->method }}</td>
                                <td class="p-3 text-right font-mono tabular-nums">Rp {{ number_format((float) $dl->depreciation_amount_idr, 0, ',', '.') }}</td>
                                <td class="p-3 text-right font-mono tabular-nums">Rp {{ number_format((float) $dl->accumulated_depreciation_idr, 0, ',', '.') }}</td>
                                <td class="p-3 text-right font-mono font-bold text-[#0284c7] dark:text-[#38bdf8] tabular-nums">Rp {{ number_format((float) $dl->book_value_after_idr, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-6 text-center text-slate-500 dark:text-slate-400">Belum ada riwayat penyusutan periodik.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Revaluasi / Penyesuaian Nilai Aset (Naik & Turun) -->
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/[0.08] space-y-4">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Revaluasi &amp; Penyesuaian Nilai Aset (Naik / Turun)</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Catat kenaikan nilai pasar (tanah/properti) atau penurunan nilai (impairment) secara otomatis dengan jurnal berpasangan.</p>
            </div>
            @canany(['accounting.governance.manage', 'accounting.manage', 'finance.manage'])
            <form action="{{ route('accounting.governance.valuations.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                @csrf
                <div>
                    <label for="val_asset_id" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Pilih Aset *</label>
                    <select id="val_asset_id" name="asset_id" required class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        @foreach($assets as $a)
                            <option value="{{ $a->id }}">[{{ $a->code }}] {{ $a->name }} (Buku: Rp {{ number_format($a->book_value, 0, ',', '.') }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="val_mode" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Mode Input *</label>
                    <select id="val_mode" name="valuation_mode" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        <option value="APPRAISAL">Set Nilai Wajar Baru (Appraisal)</option>
                        <option value="DELTA">Selisih Langsung (+/-)</option>
                    </select>
                </div>
                <div>
                    <label for="val_direction" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Arah (jika mode Selisih)</label>
                    <select id="val_direction" name="direction" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        <option value="UP">Naik / Apresiasi (+)</option>
                        <option value="DOWN">Turun / Impairment (-)</option>
                    </select>
                </div>
                <div>
                    <label for="val_amount_idr" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nominal (IDR) *</label>
                    <input id="val_amount_idr" type="number" name="amount_idr" min="1" step="any" required placeholder="Nilai baru / selisih" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono tabular-nums">
                </div>
                <div>
                    <label for="val_date" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Tanggal Efektif *</label>
                    <input id="val_date" type="date" name="valuation_date" value="{{ now()->toDateString() }}" required class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="val_counter_coa_id" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Akun Lawan COA (Opsional)</label>
                    <select id="val_counter_coa_id" name="counter_coa_id" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        <option value="">-- Otomatis (3-2200 / 5-4200) --</option>
                        @foreach(($valuationCoas ?? collect()) as $coa)
                            <option value="{{ $coa->id }}">[{{ $coa->code }}] {{ $coa->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="val_reason" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Alasan / Dasar Penilaian *</label>
                    <input id="val_reason" type="text" name="reason" required placeholder="Appraisal pasar / Impairment" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <button type="submit" class="btn-apple-filled w-full justify-center cursor-pointer">Catat Penyesuaian Nilai</button>
                </div>
            </form>
            @endcanany

            <div class="table-responsive border-t border-black/[0.06] dark:border-white/[0.08] pt-3">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-300">
                        <tr><th class="p-3">Tanggal</th><th class="p-3">Aset</th><th class="p-3">Arah</th><th class="p-3 text-right">Selisih Nilai</th><th class="p-3 text-right">Nilai Buku Akhir</th><th class="p-3">Alasan &amp; Ref</th><th class="p-3 text-right">Aksi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-slate-800 dark:text-slate-100">
                        @forelse(($valuationLogs ?? collect()) as $vl)
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors">
                                <td class="p-3 font-mono tabular-nums">{{ $vl->valuation_date?->format('Y-m-d') }}</td>
                                <td class="p-3">{{ $vl->asset?->name ?? '-' }}</td>
                                <td class="p-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $vl->direction === 'UP' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-rose-500/15 text-rose-700 dark:text-rose-300' }}">
                                        {{ $vl->direction === 'UP' ? 'NAIK (+)' : 'TURUN (-)' }}
                                    </span>
                                </td>
                                <td class="p-3 text-right font-mono tabular-nums {{ $vl->direction === 'UP' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                    {{ $vl->direction === 'UP' ? '+' : '-' }}Rp {{ number_format((float) $vl->adjustment_amount_idr, 0, ',', '.') }}
                                </td>
                                <td class="p-3 text-right font-mono font-bold text-[#0284c7] dark:text-[#38bdf8] tabular-nums">Rp {{ number_format((float) $vl->book_value_after_idr, 0, ',', '.') }}</td>
                                <td class="p-3">{{ $vl->reason }} @if($vl->appraisal_ref)<span class="font-mono text-[11px] text-slate-400">({{ $vl->appraisal_ref }})</span>@endif</td>
                                <td class="p-3 text-right">
                                    @canany(['accounting.governance.manage', 'accounting.manage', 'finance.manage'])
                                    <form action="{{ route('accounting.governance.valuations.reverse', $vl->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Batalkan penyesuaian nilai ini dengan jurnal pembalik?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center min-h-[44px] sm:min-h-0 px-2 py-1 text-[11px] font-bold text-rose-600 dark:text-rose-400 hover:underline cursor-pointer">Reversal</button>
                                    </form>
                                    @endcanany
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-5 text-center text-slate-500 dark:text-slate-400">Belum ada riwayat revaluasi atau penyesuaian nilai aset.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: Akta & Pemegang Saham -->
    <div x-show="tab === 'deeds'" x-cloak class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/[0.08] space-y-4">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Akta Perusahaan &amp; Riwayat Perubahan</h2>
            @canany(['accounting.governance.manage', 'accounting.manage', 'finance.manage'])
            <form action="{{ route('accounting.governance.deeds.store') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <div>
                    <label for="deed_number_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">No. Akta *</label>
                    <input id="deed_number_new" type="text" name="deed_number" required placeholder="cth: Akta No. 12" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="deed_title_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Judul Akta *</label>
                    <input id="deed_title_new" type="text" name="deed_title" required placeholder="Pendirian / Perubahan" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="deed_date_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Tanggal Akta *</label>
                    <input id="deed_date_new" type="date" name="deed_date" required class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="notary_name_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Notaris *</label>
                    <input id="notary_name_new" type="text" name="notary_name" required placeholder="Nama Notaris" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="auth_cap_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Modal Dasar (Rp)</label>
                    <input id="auth_cap_new" type="number" step="any" name="authorized_capital_idr" placeholder="0" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono tabular-nums">
                </div>
                <div>
                    <label for="paid_cap_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Modal Disetor (Rp)</label>
                    <input id="paid_cap_new" type="number" step="any" name="paid_up_capital_idr" placeholder="0" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono tabular-nums">
                </div>
                <div class="sm:col-span-2"><button type="submit" class="btn-apple-filled cursor-pointer">Simpan Akta</button></div>
            </form>
            @endcanany
            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                @forelse($deeds as $d)
                    <div class="py-3 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-900 dark:text-white">{{ $d->deed_number }} - {{ $d->deed_title }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">Notaris: {{ $d->notary_name }} • {{ $d->deed_date?->format('d/m/Y') }} • Modal Disetor: Rp {{ number_format((float) $d->paid_up_capital_idr, 0, ',', '.') }}</div>
                        </div>
                        @canany(['accounting.governance.manage', 'accounting.manage', 'finance.manage'])
                        <div class="shrink-0">
                            <x-action-menu label="Aksi Akta {{ $d->deed_number }}" size="sm">
                                <button type="button" @click="editDeed = {{ \Illuminate\Support\Js::from(['id'=>$d->id,'deed_number'=>$d->deed_number,'deed_title'=>$d->deed_title,'deed_date'=>$d->deed_date?->format('Y-m-d'),'notary_name'=>$d->notary_name,'authorized_capital_idr'=>(float)$d->authorized_capital_idr,'paid_up_capital_idr'=>(float)$d->paid_up_capital_idr]) }}" class="action-menu-item">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                    <span>Edit Akta</span>
                                </button>
                                <div class="action-menu-divider"></div>
                                <form action="{{ route('accounting.governance.deeds.destroy', $d->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus akta {{ $d->deed_number }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="action-menu-item action-menu-item-danger">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                        <span>Hapus Akta</span>
                                    </button>
                                </form>
                            </x-action-menu>
                        </div>
                        @endcanany
                    </div>
                @empty
                    <div class="py-4 text-slate-500 dark:text-slate-400 text-center">Belum ada akta tersimpan.</div>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/[0.08] space-y-4">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Pemegang Saham &amp; Porsi Kepemilikan</h2>
            @canany(['accounting.governance.manage', 'accounting.manage', 'finance.manage'])
            <form action="{{ route('accounting.governance.shareholders.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <div>
                    <label for="sh_name_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Pemegang Saham *</label>
                    <input id="sh_name_new" type="text" name="shareholder_name" required placeholder="Nama lengkap / badan" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="sh_role_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Jabatan</label>
                    <input id="sh_role_new" type="text" name="role_title" placeholder="Direktur / Komisaris" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="sh_count_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Jumlah Lembar Saham *</label>
                    <input id="sh_count_new" type="number" step="any" name="share_count" required placeholder="0" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono tabular-nums">
                </div>
                <div>
                    <label for="sh_nom_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nominal / Lembar (Rp) *</label>
                    <input id="sh_nom_new" type="number" step="any" name="nominal_per_share_idr" required placeholder="0" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono tabular-nums">
                </div>
                <div>
                    <label for="sh_pct_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">% Kepemilikan *</label>
                    <input id="sh_pct_new" type="number" step="any" max="100" name="ownership_pct" required placeholder="0" class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono tabular-nums">
                </div>
                <div>
                    <label for="sh_eff_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Tanggal Efektif *</label>
                    <input id="sh_eff_new" type="date" name="effective_date" value="{{ now()->toDateString() }}" required class="w-full h-10 sm:h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div class="sm:col-span-2"><button type="submit" class="btn-apple-filled cursor-pointer">Catat Pemegang Saham</button></div>
            </form>
            @endcanany
            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                @forelse($shareholders as $sh)
                    <div class="py-3 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-slate-900 dark:text-white">
                                <strong>{{ $sh->shareholder_name }}</strong> ({{ $sh->role_title }}) • <strong class="text-[#0284c7] dark:text-[#38bdf8] tabular-nums">{{ $sh->ownership_pct }}%</strong>
                            </div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">{{ number_format($sh->share_count) }} lbr • Modal: Rp {{ number_format((float) $sh->total_capital_idr, 0, ',', '.') }} • {{ $sh->is_active ? 'Aktif' : 'Histori Nonaktif' }}</div>
                        </div>
                        @canany(['accounting.governance.manage', 'accounting.manage', 'finance.manage'])
                        <div class="shrink-0">
                            <x-action-menu label="Aksi Pemegang Saham {{ $sh->shareholder_name }}" size="sm">
                                <button type="button" @click="editSh = {{ \Illuminate\Support\Js::from(['id'=>$sh->id,'shareholder_name'=>$sh->shareholder_name,'role_title'=>$sh->role_title,'share_count'=>(int)$sh->share_count,'nominal_per_share_idr'=>(float)$sh->nominal_per_share_idr,'ownership_pct'=>(float)$sh->ownership_pct,'effective_date'=>$sh->effective_date?->format('Y-m-d')]) }}" class="action-menu-item">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                    <span>Edit</span>
                                </button>
                                <form action="{{ route('accounting.governance.shareholders.toggle', $sh->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="action-menu-item">
                                        <i data-lucide="{{ $sh->is_active ? 'archive' : 'check-circle-2' }}" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                        <span>{{ $sh->is_active ? 'Arsipkan' : 'Aktifkan' }}</span>
                                    </button>
                                </form>
                                <div class="action-menu-divider"></div>
                                <form action="{{ route('accounting.governance.shareholders.destroy', $sh->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus pemegang saham {{ $sh->shareholder_name }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="action-menu-item action-menu-item-danger">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                        <span>Hapus</span>
                                    </button>
                                </form>
                            </x-action-menu>
                        </div>
                        @endcanany
                    </div>
                @empty
                    <div class="py-4 text-slate-500 dark:text-slate-400 text-center">Belum ada data pemegang saham.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- TAB 3: Independent Annual Budget -->
    <div x-show="tab === 'budget'" x-cloak class="space-y-4 text-xs">
        @canany(['accounting.governance.manage', 'accounting.manage', 'finance.manage'])
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/[0.08]">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3">Annual Budget Manajemen (Independen dari Ledger Finance/Accounting)</h2>
            <form action="{{ route('accounting.governance.budgets.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                @csrf
                <div><label for="bg_year_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Tahun *</label><input id="bg_year_new" type="number" step="any" name="budget_year" value="{{ $budgetYear }}" required class="w-full h-10 sm:h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums"></div>
                <div><label for="bg_div_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Divisi *</label><input id="bg_div_new" type="text" name="division" required placeholder="Traffic / Marketing / IT" class="w-full h-10 sm:h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white"></div>
                <div><label for="bg_cc_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Pos Anggaran *</label><input id="bg_cc_new" type="text" name="cost_center_name" required placeholder="Operasional Armada / Event" class="w-full h-10 sm:h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white"></div>
                <div><label for="bg_plan_new" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Pagu Tahunan (Rp) *</label><input id="bg_plan_new" type="number" step="any" name="planned_amount_idr" required class="w-full h-10 sm:h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono tabular-nums"></div>
                <div><button type="submit" class="btn-apple-filled w-full justify-center cursor-pointer">Simpan Budget</button></div>
            </form>
        </div>
        @endcanany

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="table-responsive">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr><th class="p-3">Tahun &amp; Divisi</th><th class="p-3">Pos Anggaran</th><th class="p-3 text-right">Pagu</th><th class="p-3 text-right">Realisasi</th><th class="p-3 text-right">Serapan</th><th class="p-3 text-right">Update Realisasi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-slate-800 dark:text-slate-100">
                        @forelse($budgets as $bg)
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors">
                                <td class="p-3 font-bold tabular-nums">{{ $bg->budget_year }} • {{ $bg->division }}</td>
                                <td class="p-3">{{ $bg->cost_center_name }}</td>
                                <td class="p-3 text-right font-mono tabular-nums">Rp {{ number_format((float) $bg->planned_amount_idr, 0, ',', '.') }}</td>
                                <td class="p-3 text-right font-mono tabular-nums">Rp {{ number_format((float) $bg->realized_amount_idr, 0, ',', '.') }}</td>
                                <td class="p-3 text-right font-mono font-bold tabular-nums {{ $bg->utilization_pct > 100 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ $bg->utilization_pct }}%</td>
                                <td class="p-3 text-right whitespace-nowrap">
                                    @canany(['accounting.governance.manage', 'accounting.manage', 'finance.manage'])
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <form action="{{ route('accounting.governance.budgets.realization', $bg->id) }}" method="POST" class="inline-flex items-center gap-1">
                                            @csrf
                                            <input type="number" step="any" name="realized_amount_idr" value="{{ (int) $bg->realized_amount_idr }}" aria-label="Realisasi anggaran {{ $bg->cost_center_name }}" class="w-28 h-8 px-2 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[11px] font-mono tabular-nums">
                                            <button type="submit" class="px-2.5 h-8 rounded-lg bg-[#0284c7] text-white text-[11px] font-bold hover:bg-[#0369a1] transition cursor-pointer">Simpan</button>
                                        </form>
                                        <x-action-menu label="Aksi Budget {{ $bg->cost_center_name }}" size="sm">
                                            <button type="button" @click="editBg = {{ \Illuminate\Support\Js::from(['id'=>$bg->id,'budget_year'=>(int)$bg->budget_year,'division'=>$bg->division,'cost_center_name'=>$bg->cost_center_name,'planned_amount_idr'=>(float)$bg->planned_amount_idr,'realized_amount_idr'=>(float)$bg->realized_amount_idr,'status'=>$bg->status]) }}" class="action-menu-item">
                                                <i data-lucide="pencil" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                                <span>Edit Budget</span>
                                            </button>
                                            <div class="action-menu-divider"></div>
                                            <form action="{{ route('accounting.governance.budgets.destroy', $bg->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus budget {{ $bg->cost_center_name }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="action-menu-item action-menu-item-danger">
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                                    <span>Hapus Budget</span>
                                                </button>
                                            </form>
                                        </x-action-menu>
                                    </div>
                                    @endcanany
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-6 text-center text-slate-500 dark:text-slate-400">Belum ada annual budget untuk tahun {{ $budgetYear }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modals Edit Akta / Pemegang Saham / Budget -->
    <template x-if="editDeed">
        <div role="dialog" aria-modal="true" aria-label="Edit Akta Perusahaan" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/60" @click="editDeed = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
                <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <h3 class="text-sm font-semibold text-black dark:text-white">Edit Akta Perusahaan</h3>
                    <button type="button" @click="editDeed = null" aria-label="Tutup modal edit akta" class="w-9 h-9 rounded-full flex items-center justify-center text-slate-400 hover:bg-black/5 dark:hover:bg-white/10">
                        <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                    </button>
                </div>
                <form :action="'/accounting/governance/deeds/' + editDeed.id" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">@csrf @method('PUT')
                    <div><label for="edit_deed_no" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">No. Akta *</label><input id="edit_deed_no" type="text" name="deed_number" x-model="editDeed.deed_number" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white"></div>
                    <div><label for="edit_deed_title" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Judul Akta *</label><input id="edit_deed_title" type="text" name="deed_title" x-model="editDeed.deed_title" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white"></div>
                    <div><label for="edit_deed_date" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Tanggal Akta *</label><input id="edit_deed_date" type="date" name="deed_date" x-model="editDeed.deed_date" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white"></div>
                    <div><label for="edit_deed_notary" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Notaris *</label><input id="edit_deed_notary" type="text" name="notary_name" x-model="editDeed.notary_name" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white"></div>
                    <div><label for="edit_deed_auth" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Modal Dasar (Rp)</label><input id="edit_deed_auth" type="number" step="any" name="authorized_capital_idr" x-model="editDeed.authorized_capital_idr" class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white tabular-nums"></div>
                    <div><label for="edit_deed_paid" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Modal Disetor (Rp)</label><input id="edit_deed_paid" type="number" step="any" name="paid_up_capital_idr" x-model="editDeed.paid_up_capital_idr" class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white tabular-nums"></div>
                    <div class="sm:col-span-2 flex justify-end gap-2 pt-2"><button type="button" @click="editDeed = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>

    <template x-if="editSh">
        <div role="dialog" aria-modal="true" aria-label="Edit Pemegang Saham" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/60" @click="editSh = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
                <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <h3 class="text-sm font-semibold text-black dark:text-white">Edit Pemegang Saham</h3>
                    <button type="button" @click="editSh = null" aria-label="Tutup modal edit pemegang saham" class="w-9 h-9 rounded-full flex items-center justify-center text-slate-400 hover:bg-black/5 dark:hover:bg-white/10">
                        <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                    </button>
                </div>
                <form :action="'/accounting/governance/shareholders/' + editSh.id" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">@csrf @method('PUT')
                    <div><label for="edit_sh_name" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Pemegang Saham *</label><input id="edit_sh_name" type="text" name="shareholder_name" x-model="editSh.shareholder_name" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white"></div>
                    <div><label for="edit_sh_role" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Jabatan</label><input id="edit_sh_role" type="text" name="role_title" x-model="editSh.role_title" class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white"></div>
                    <div><label for="edit_sh_count" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Jumlah Lembar Saham *</label><input id="edit_sh_count" type="number" step="any" name="share_count" x-model="editSh.share_count" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white tabular-nums"></div>
                    <div><label for="edit_sh_nom" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nominal / Lembar (Rp) *</label><input id="edit_sh_nom" type="number" step="any" name="nominal_per_share_idr" x-model="editSh.nominal_per_share_idr" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white tabular-nums"></div>
                    <div><label for="edit_sh_pct" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">% Kepemilikan *</label><input id="edit_sh_pct" type="number" step="any" name="ownership_pct" x-model="editSh.ownership_pct" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white tabular-nums"></div>
                    <div><label for="edit_sh_date" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Tanggal Efektif *</label><input id="edit_sh_date" type="date" name="effective_date" x-model="editSh.effective_date" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white"></div>
                    <div class="sm:col-span-2 flex justify-end gap-2 pt-2"><button type="button" @click="editSh = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>

    <template x-if="editBg">
        <div role="dialog" aria-modal="true" aria-label="Edit Annual Budget" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/60" @click="editBg = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
                <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <h3 class="text-sm font-semibold text-black dark:text-white">Edit Annual Budget</h3>
                    <button type="button" @click="editBg = null" aria-label="Tutup modal edit budget" class="w-9 h-9 rounded-full flex items-center justify-center text-slate-400 hover:bg-black/5 dark:hover:bg-white/10">
                        <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                    </button>
                </div>
                <form :action="'/accounting/governance/budgets/' + editBg.id" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">@csrf @method('PUT')
                    <div><label for="edit_bg_year" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Tahun *</label><input id="edit_bg_year" type="number" step="any" name="budget_year" x-model="editBg.budget_year" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white tabular-nums"></div>
                    <div><label for="edit_bg_div" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Divisi *</label><input id="edit_bg_div" type="text" name="division" x-model="editBg.division" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white"></div>
                    <div class="sm:col-span-2"><label for="edit_bg_cc" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Pos Anggaran *</label><input id="edit_bg_cc" type="text" name="cost_center_name" x-model="editBg.cost_center_name" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white"></div>
                    <div><label for="edit_bg_plan" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Pagu Tahunan (Rp) *</label><input id="edit_bg_plan" type="number" step="any" name="planned_amount_idr" x-model="editBg.planned_amount_idr" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white tabular-nums"></div>
                    <div><label for="edit_bg_real" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Realisasi (Rp)</label><input id="edit_bg_real" type="number" step="any" name="realized_amount_idr" x-model="editBg.realized_amount_idr" class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white tabular-nums"></div>
                    <div class="sm:col-span-2 flex justify-end gap-2 pt-2"><button type="button" @click="editBg = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>
</div>
@endsection
