@extends('layouts.app')

@section('title', 'Tata Kelola Aset, Akta & Annual Budget Independen')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{ tab: 'depreciation', editDeed: null, editSh: null, editBg: null }">

    <x-module-header
        title="Accounting Governance - Depresiasi, Akta & Annual Budget"
        subtitle="Penyusutan aset perusahaan berkala, histori Akta & Pemegang Saham, dan Manajemen Annual Budget terpisah."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Akuntansi & GL', 'url' => route('accounting.index')],
            ['label' => 'Governance']
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('accounting.index') }}" class="btn-apple-gray w-full sm:w-auto">
                <i data-lucide="arrow-left" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Kembali ke Buku Besar</span>
            </a>
        </x-slot>
    </x-module-header>

    <div class="flex flex-wrap gap-2 text-xs font-semibold">
        <button type="button" @click="tab = 'depreciation'" :class="tab === 'depreciation' ? 'bg-[#0284c7] text-white' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/10'" class="px-4 py-2 rounded-xl cursor-pointer">1. Depresiasi &amp; Revaluasi Aset</button>
        <button type="button" @click="tab = 'deeds'" :class="tab === 'deeds' ? 'bg-[#0284c7] text-white' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/10'" class="px-4 py-2 rounded-xl cursor-pointer">2. Akta &amp; Pemegang Saham</button>
        <button type="button" @click="tab = 'budget'" :class="tab === 'budget' ? 'bg-[#0284c7] text-white' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/10'" class="px-4 py-2 rounded-xl cursor-pointer">3. Annual Budget (Independen)</button>
    </div>

    <!-- TAB 1: Penyusutan Aset Berkala -->
    <div x-show="tab === 'depreciation'" class="space-y-4 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Jalankan Penyusutan Bulanan Aset Perusahaan</h2>
                <p class="text-[11px] text-slate-500">Menghitung penyusutan Garis Lurus / Saldo Menurun ke tabel riwayat penyusutan secara idempoten.</p>
            </div>
            <form action="{{ route('accounting.governance.depreciate') }}" method="POST" class="flex items-center gap-2">
                @csrf
                <input type="month" name="period_ym" value="{{ now()->format('Y-m') }}" required class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <button type="submit" class="btn-apple-filled !h-9 cursor-pointer">Hitung &amp; Catat Depresiasi</button>
            </form>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-black/[0.02] text-[11px] font-bold uppercase text-slate-500">
                    <tr><th class="p-3">Periode</th><th class="p-3">Aset</th><th class="p-3">Metode</th><th class="p-3 text-right">Beban Susut/Bln</th><th class="p-3 text-right">Akumulasi</th><th class="p-3 text-right">Nilai Buku Akhir</th></tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05]">
                    @forelse($depreciationLogs as $dl)
                        <tr>
                            <td class="p-3 font-mono font-bold">{{ $dl->period_ym }}</td>
                            <td class="p-3">{{ $dl->asset?->name ?? '-' }}</td>
                            <td class="p-3 font-mono text-[11px]">{{ $dl->method }}</td>
                            <td class="p-3 text-right font-mono tabular-nums">Rp {{ number_format((float) $dl->depreciation_amount_idr, 0, ',', '.') }}</td>
                            <td class="p-3 text-right font-mono tabular-nums">Rp {{ number_format((float) $dl->accumulated_depreciation_idr, 0, ',', '.') }}</td>
                            <td class="p-3 text-right font-mono font-bold text-[#0284c7] tabular-nums">Rp {{ number_format((float) $dl->book_value_after_idr, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6 text-center text-slate-400">Belum ada riwayat penyusutan periodik.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Revaluasi / Penyesuaian Nilai Aset (Naik & Turun) -->
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10 space-y-4">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Revaluasi &amp; Penyesuaian Nilai Aset (Naik / Turun)</h2>
                <p class="text-[11px] text-slate-500">Catat kenaikan nilai pasar (tanah/properti) atau penurunan nilai (impairment) secara otomatis dengan jurnal berpasangan.</p>
            </div>
            <form action="{{ route('accounting.governance.valuations.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                @csrf
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Pilih Aset *</label>
                    <select name="asset_id" required class="w-full h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        @foreach($assets as $a)
                            <option value="{{ $a->id }}">[{{ $a->code }}] {{ $a->name }} (Buku: Rp {{ number_format($a->book_value, 0, ',', '.') }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Mode Input *</label>
                    <select name="valuation_mode" class="w-full h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        <option value="APPRAISAL">Set Nilai Wajar Baru (Appraisal)</option>
                        <option value="DELTA">Selisih Langsung (+/-)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Arah (jika mode Selisih)</label>
                    <select name="direction" class="w-full h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        <option value="UP">Naik / Apresiasi (+)</option>
                        <option value="DOWN">Turun / Impairment (-)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Nominal (IDR) *</label>
                    <input type="number" name="amount_idr" min="1" step="any" required placeholder="Nilai baru / selisih" class="w-full h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Tanggal Efektif *</label>
                    <input type="date" name="valuation_date" value="{{ now()->toDateString() }}" required class="w-full h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Akun Lawan COA (Opsional)</label>
                    <select name="counter_coa_id" class="w-full h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        <option value="">-- Otomatis (3-2200 / 5-4200) --</option>
                        @foreach(($valuationCoas ?? collect()) as $coa)
                            <option value="{{ $coa->id }}">[{{ $coa->code }}] {{ $coa->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Alasan / Dasar Penilaian *</label>
                    <input type="text" name="reason" required placeholder="Appraisal pasar / Impairment" class="w-full h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <button type="submit" class="btn-apple-filled !h-9 w-full justify-center cursor-pointer">Catat Penyesuaian Nilai</button>
                </div>
            </form>

            <div class="overflow-x-auto border-t border-black/5 pt-3">
                <table class="w-full text-left">
                    <thead class="bg-black/[0.02] text-[11px] font-bold uppercase text-slate-500">
                        <tr><th class="p-3">Tanggal</th><th class="p-3">Aset</th><th class="p-3">Arah</th><th class="p-3 text-right">Selisih Nilai</th><th class="p-3 text-right">Nilai Buku Akhir</th><th class="p-3">Alasan &amp; Ref</th><th class="p-3 text-right">Aksi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05]">
                        @forelse(($valuationLogs ?? collect()) as $vl)
                            <tr>
                                <td class="p-3 font-mono">{{ $vl->valuation_date?->format('Y-m-d') }}</td>
                                <td class="p-3">{{ $vl->asset?->name ?? '-' }}</td>
                                <td class="p-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $vl->direction === 'UP' ? 'bg-emerald-500/15 text-emerald-700' : 'bg-rose-500/15 text-rose-700' }}">
                                        {{ $vl->direction === 'UP' ? 'NAIK (+)' : 'TURUN (-)' }}
                                    </span>
                                </td>
                                <td class="p-3 text-right font-mono tabular-nums {{ $vl->direction === 'UP' ? 'text-emerald-600' : 'text-rose-600' }}">
                                    {{ $vl->direction === 'UP' ? '+' : '-' }}Rp {{ number_format((float) $vl->adjustment_amount_idr, 0, ',', '.') }}
                                </td>
                                <td class="p-3 text-right font-mono font-bold text-[#0284c7] tabular-nums">Rp {{ number_format((float) $vl->book_value_after_idr, 0, ',', '.') }}</td>
                                <td class="p-3">{{ $vl->reason }} @if($vl->appraisal_ref)<span class="font-mono text-[11px] text-slate-400">({{ $vl->appraisal_ref }})</span>@endif</td>
                                <td class="p-3 text-right">
                                    <form action="{{ route('accounting.governance.valuations.reverse', $vl->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Batalkan penyesuaian nilai ini dengan jurnal pembalik?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                        @csrf
                                        <button type="submit" class="text-[11px] font-bold text-rose-600 hover:underline cursor-pointer">Reversal</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-5 text-center text-slate-400">Belum ada riwayat revaluasi atau penyesuaian nilai aset.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: Akta & Pemegang Saham -->
    <div x-show="tab === 'deeds'" x-cloak class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10 space-y-4">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Akta Perusahaan &amp; Riwayat Perubahan</h2>
            <form action="{{ route('accounting.governance.deeds.store') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <input type="text" name="deed_number" required placeholder="No. Akta (cth: Akta No. 12)" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="text" name="deed_title" required placeholder="Judul Akta (Pendirian / Perubahan)" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="date" name="deed_date" required class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="text" name="notary_name" required placeholder="Nama Notaris" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="number" step="any" name="authorized_capital_idr" placeholder="Modal Dasar (Rp)" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="number" step="any" name="paid_up_capital_idr" placeholder="Modal Disetor (Rp)" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <div class="sm:col-span-2"><button type="submit" class="btn-apple-filled !h-9 cursor-pointer">Simpan Akta</button></div>
            </form>
            <div class="divide-y divide-black/[0.05]">
                @forelse($deeds as $d)
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-bold">{{ $d->deed_number }} - {{ $d->deed_title }}</div>
                            <div class="text-[11px] text-slate-500">Notaris: {{ $d->notary_name }} • {{ $d->deed_date?->format('d/m/Y') }} • Modal Disetor: Rp {{ number_format((float) $d->paid_up_capital_idr, 0, ',', '.') }}</div>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="editDeed = {{ \Illuminate\Support\Js::from(['id'=>$d->id,'deed_number'=>$d->deed_number,'deed_title'=>$d->deed_title,'deed_date'=>$d->deed_date?->format('Y-m-d'),'notary_name'=>$d->notary_name,'authorized_capital_idr'=>(float)$d->authorized_capital_idr,'paid_up_capital_idr'=>(float)$d->paid_up_capital_idr]) }}" class="text-[11px] font-bold text-[#0284c7] hover:underline">Edit</button>
                            @if(auth()->user()?->hasAnyPermission(['accounting.manage', 'finance.manage']))
                            <form action="{{ route('accounting.governance.deeds.destroy', $d->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus akta {{ $d->deed_number }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">@csrf @method('DELETE')<button type="submit" class="text-[11px] font-bold text-rose-600 hover:underline">Hapus</button></form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="py-4 text-slate-400 text-center">Belum ada akta tersimpan.</div>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10 space-y-4">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Pemegang Saham &amp; Porsi Kepemilikan</h2>
            <form action="{{ route('accounting.governance.shareholders.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <input type="text" name="shareholder_name" required placeholder="Nama Pemegang Saham" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="text" name="role_title" placeholder="Jabatan (Direktur/Komisaris)" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="number" step="any" name="share_count" required placeholder="Jumlah Lembar Saham" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="number" step="any" name="nominal_per_share_idr" required placeholder="Nominal/Lembar (Rp)" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="number" step="any" max="100" name="ownership_pct" required placeholder="% Kepemilikan" class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <input type="date" name="effective_date" value="{{ now()->toDateString() }}" required class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                <div class="sm:col-span-2"><button type="submit" class="btn-apple-filled !h-9 cursor-pointer">Catat Pemegang Saham</button></div>
            </form>
            <div class="divide-y divide-black/[0.05]">
                @forelse($shareholders as $sh)
                    <div class="py-2.5 flex items-center justify-between">
                        <div>
                            <strong>{{ $sh->shareholder_name }}</strong> ({{ $sh->role_title }}) • <strong class="text-[#0284c7]">{{ $sh->ownership_pct }}%</strong>
                            <div class="text-[11px] text-slate-500">{{ number_format($sh->share_count) }} lbr • Modal: Rp {{ number_format((float) $sh->total_capital_idr, 0, ',', '.') }} • {{ $sh->is_active ? 'Aktif' : 'Histori Nonaktif' }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="editSh = {{ \Illuminate\Support\Js::from(['id'=>$sh->id,'shareholder_name'=>$sh->shareholder_name,'role_title'=>$sh->role_title,'share_count'=>(int)$sh->share_count,'nominal_per_share_idr'=>(float)$sh->nominal_per_share_idr,'ownership_pct'=>(float)$sh->ownership_pct,'effective_date'=>$sh->effective_date?->format('Y-m-d')]) }}" class="text-[11px] font-bold text-[#0284c7] hover:underline">Edit</button>
                            <form action="{{ route('accounting.governance.shareholders.toggle', $sh->id) }}" method="POST">@csrf
                                <button type="submit" class="text-[11px] font-bold text-slate-500 hover:underline cursor-pointer">{{ $sh->is_active ? 'Arsipkan' : 'Aktifkan' }}</button>
                            </form>
                            @if(auth()->user()?->hasAnyPermission(['accounting.manage', 'finance.manage']))
                            <form action="{{ route('accounting.governance.shareholders.destroy', $sh->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus pemegang saham {{ $sh->shareholder_name }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">@csrf @method('DELETE')
                                <button type="submit" class="text-[11px] font-bold text-rose-600 hover:underline cursor-pointer">Hapus</button>
                            </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="py-4 text-slate-400 text-center">Belum ada data pemegang saham.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- TAB 3: Independent Annual Budget -->
    <div x-show="tab === 'budget'" x-cloak class="space-y-4 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3">Annual Budget Manajemen (Terpisah &amp; Independen dari Ledger Finance/Accounting)</h2>
            <form action="{{ route('accounting.governance.budgets.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                @csrf
                <div><label class="block font-semibold mb-1">Tahun *</label><input type="number" step="any" name="budget_year" value="{{ $budgetYear }}" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]"></div>
                <div><label class="block font-semibold mb-1">Divisi *</label><input type="text" name="division" required placeholder="Traffic / Marketing / IT" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]"></div>
                <div><label class="block font-semibold mb-1">Pos Anggaran *</label><input type="text" name="cost_center_name" required placeholder="Operasional Armada / Event" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]"></div>
                <div><label class="block font-semibold mb-1">Pagu Tahunan (Rp) *</label><input type="number" step="any" name="planned_amount_idr" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]"></div>
                <div><button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Simpan Budget</button></div>
            </form>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-black/[0.02] text-[11px] font-bold uppercase text-slate-500">
                    <tr><th class="p-3">Tahun &amp; Divisi</th><th class="p-3">Pos Anggaran</th><th class="p-3 text-right">Pagu</th><th class="p-3 text-right">Realisasi</th><th class="p-3 text-right">Serapan</th><th class="p-3 text-right">Update Realisasi</th></tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05]">
                    @forelse($budgets as $bg)
                        <tr>
                            <td class="p-3 font-bold">{{ $bg->budget_year }} • {{ $bg->division }}</td>
                            <td class="p-3">{{ $bg->cost_center_name }}</td>
                            <td class="p-3 text-right font-mono tabular-nums">Rp {{ number_format((float) $bg->planned_amount_idr, 0, ',', '.') }}</td>
                            <td class="p-3 text-right font-mono tabular-nums">Rp {{ number_format((float) $bg->realized_amount_idr, 0, ',', '.') }}</td>
                            <td class="p-3 text-right font-mono font-bold {{ $bg->utilization_pct > 100 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $bg->utilization_pct }}%</td>
                            <td class="p-3 text-right space-x-1 whitespace-nowrap">
                                <form action="{{ route('accounting.governance.budgets.realization', $bg->id) }}" method="POST" class="inline-flex items-center gap-1">
                                    @csrf
                                    <input type="number" step="any" name="realized_amount_idr" value="{{ (int) $bg->realized_amount_idr }}" class="w-28 h-7 px-2 rounded border text-[11px] font-mono">
                                    <button type="submit" class="px-2 py-1 rounded bg-[#0284c7] text-white text-[11px] font-bold cursor-pointer">Simpan</button>
                                </form>
                                <button type="button" @click="editBg = {{ \Illuminate\Support\Js::from(['id'=>$bg->id,'budget_year'=>(int)$bg->budget_year,'division'=>$bg->division,'cost_center_name'=>$bg->cost_center_name,'planned_amount_idr'=>(float)$bg->planned_amount_idr,'realized_amount_idr'=>(float)$bg->realized_amount_idr,'status'=>$bg->status]) }}" class="px-2 py-1 rounded bg-slate-100 text-slate-700 text-[11px] font-bold">Edit</button>
                                @if(auth()->user()?->hasAnyPermission(['accounting.manage', 'finance.manage']))
                                <form action="{{ route('accounting.governance.budgets.destroy', $bg->id) }}" method="POST" class="inline-block" onsubmit="return confirmSweetAlert(event, 'Hapus budget {{ $bg->cost_center_name }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">@csrf @method('DELETE')<button type="submit" class="px-2 py-1 rounded bg-rose-50 text-rose-600 text-[11px] font-bold">Hapus</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6 text-center text-slate-400">Belum ada annual budget untuk tahun {{ $budgetYear }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modals Edit Akta / Pemegang Saham / Budget -->
    <template x-if="editDeed">
        <div class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/55 backdrop-blur-sm" @click="editDeed = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
                <h3 class="text-sm font-semibold text-black dark:text-white">Edit Akta Perusahaan</h3>
                <form :action="'/accounting/governance/deeds/' + editDeed.id" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">@csrf @method('PUT')
                    <input type="text" name="deed_number" x-model="editDeed.deed_number" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="text" name="deed_title" x-model="editDeed.deed_title" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="date" name="deed_date" x-model="editDeed.deed_date" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="text" name="notary_name" x-model="editDeed.notary_name" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="number" step="any" name="authorized_capital_idr" x-model="editDeed.authorized_capital_idr" class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="number" step="any" name="paid_up_capital_idr" x-model="editDeed.paid_up_capital_idr" class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <div class="sm:col-span-2 flex justify-end gap-2 pt-2"><button type="button" @click="editDeed = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>

    <template x-if="editSh">
        <div class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/55 backdrop-blur-sm" @click="editSh = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
                <h3 class="text-sm font-semibold text-black dark:text-white">Edit Pemegang Saham</h3>
                <form :action="'/accounting/governance/shareholders/' + editSh.id" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">@csrf @method('PUT')
                    <input type="text" name="shareholder_name" x-model="editSh.shareholder_name" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="text" name="role_title" x-model="editSh.role_title" class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="number" step="any" name="share_count" x-model="editSh.share_count" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="number" step="any" name="nominal_per_share_idr" x-model="editSh.nominal_per_share_idr" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="number" step="any" name="ownership_pct" x-model="editSh.ownership_pct" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="date" name="effective_date" x-model="editSh.effective_date" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <div class="sm:col-span-2 flex justify-end gap-2 pt-2"><button type="button" @click="editSh = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>

    <template x-if="editBg">
        <div class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/55 backdrop-blur-sm" @click="editBg = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
                <h3 class="text-sm font-semibold text-black dark:text-white">Edit Annual Budget</h3>
                <form :action="'/accounting/governance/budgets/' + editBg.id" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">@csrf @method('PUT')
                    <input type="number" step="any" name="budget_year" x-model="editBg.budget_year" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="text" name="division" x-model="editBg.division" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="text" name="cost_center_name" x-model="editBg.cost_center_name" required class="sm:col-span-2 h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="number" step="any" name="planned_amount_idr" x-model="editBg.planned_amount_idr" required class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="number" step="any" name="realized_amount_idr" x-model="editBg.realized_amount_idr" class="h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                    <div class="sm:col-span-2 flex justify-end gap-2 pt-2"><button type="button" @click="editBg = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>
</div>
@endsection
