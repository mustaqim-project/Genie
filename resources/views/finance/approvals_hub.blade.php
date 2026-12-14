@extends('layouts.app')

@section('title', 'Expense & Disbursement Approvals')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Otorisasi &amp; Pencairan"
        subtitle="Proses pengajuan expense operasional, pembayaran DO, verifikasi transfer klien, dan rekap payroll."
        :breadcrumbs="[
            ['label' => 'Finance & Treasury', 'url' => route('finance.index')],
            ['label' => 'Otorisasi & Pencairan'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('finance.reports') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                <span>Laporan Finance</span>
            </a>
            <a href="{{ route('finance.cash-bank.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="landmark" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Cash &amp; Bank</span>
            </a>
        </x-slot>
    </x-module-header>

    @php
        $expPendingCount = $expenseRequests->where('status', 'PENDING')->count();
        $expApprovedSum = (float) $expenseRequests->where('status', 'APPROVED')->sum('amount_idr');
        $doPendingCount = $doPayments->where('status', '!=', 'PAID')->count();
        $payrollPendingCount = $payrollRuns->where('status', '!=', 'DISBURSED')->count();
    @endphp
    <section aria-label="Ringkasan Otorisasi &amp; Pencairan"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Expense Menunggu Approval</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ $expPendingCount > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($expPendingCount) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Pengajuan operasional baru</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Siap Dicairkan (Approved)</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ $expApprovedSum > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-slate-900 dark:text-white' }}">Rp {{ number_format($expApprovedSum, 0, ',', '.') }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Menunggu transfer kas/bank</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Pembayaran DO Pending</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ $doPendingCount > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($doPendingCount) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Pelayaran &amp; perpanjangan DO</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Payroll HRD Pending</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ $payrollPendingCount > 0 ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($payrollPendingCount) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Menunggu rekap pembayaran</div>
            </div>
        </div>
    </section>

    <!-- 1. Form Pengajuan Expense Baru -->
    @canany(['finance.manage', 'finance.pay', 'traffic.process', 'do.process', 'document.create'])
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/[0.08]">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3">Ajukan Expense Operasional Baru (Traffic / DO / Dokumen)</h2>
        <form action="{{ route('finance.expenses.store') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs items-end">
            @csrf
            <div>
                <label for="exp_div" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Divisi Pengaju *</label>
                <select id="exp_div" name="requester_division" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    <option value="TRAFFIC">Traffic</option>
                    <option value="DO">DO Pelayaran</option>
                    <option value="DOCUMENT">Dokumen</option>
                    <option value="GENERAL">Umum</option>
                </select>
            </div>
            <div>
                <label for="exp_shp" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Proyek (Opsional)</label>
                <select id="exp_shp" name="shipment_id" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    <option value="">-- Non-Proyek --</option>
                    @foreach($shipments as $s)
                        <option value="{{ $s->id }}">{{ $s->project_no }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="exp_cat" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori Biaya *</label>
                <input id="exp_cat" type="text" name="category" required placeholder="THC / LOLO / Gudang / Ops" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
            </div>
            <div>
                <label for="exp_desc" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Keterangan *</label>
                <input id="exp_desc" type="text" name="description" required placeholder="Uraian pengeluaran" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
            </div>
            <div>
                <label for="exp_amt" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nominal (Rp) *</label>
                <input id="exp_amt" type="number" step="any" min="1" name="amount_idr" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono tabular-nums">
            </div>
            <div>
                <button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Ajukan Expense</button>
            </div>
        </form>
    </div>
    @endcanany

    <!-- 2. Antrian Expense Request -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] font-bold text-sm text-slate-900 dark:text-white">Antrian Pengajuan Expense Operasional</div>
        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="p-3">No. Request</th>
                        <th class="p-3">Divisi &amp; Proyek</th>
                        <th class="p-3">Kategori &amp; Deskripsi</th>
                        <th class="p-3 text-right">Nominal</th>
                        <th class="p-3">Status</th>
                        <th class="p-3 text-right">Aksi Finance</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($expenseRequests as $exp)
                        <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02]">
                            <td class="p-3 font-mono font-bold text-slate-900 dark:text-white">{{ $exp->request_no }}</td>
                            <td class="p-3 text-slate-700 dark:text-slate-300">{{ $exp->requester_division }} @if($exp->shipment) &bull; <span class="font-mono text-[#0284c7] dark:text-[#38bdf8]">{{ $exp->shipment->project_no }}</span> @endif</td>
                            <td class="p-3 text-slate-800 dark:text-slate-200">
                                <div><strong>{{ $exp->category }}</strong> - {{ $exp->description }}</div>
                                @if(!empty($exp->payee_name) || !empty($exp->payee_account))
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 font-mono">
                                        {{ $exp->payee_name ?: '-' }} @if(!empty($exp->payee_account)) &bull; {{ $exp->payee_account }} @endif
                                    </div>
                                @endif
                                @if(!empty($exp->attachment_path) || !empty($exp->payment_proof_path))
                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px] font-mono">
                                        @if(!empty($exp->attachment_path))
                                            <a href="{{ route('finance.expenses.file', ['id' => $exp->id, 'type' => 'attachment']) }}" target="_blank" rel="noopener noreferrer"
                                               class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] dark:text-sky-300 hover:underline font-semibold">
                                                <span>Lampiran &darr;</span>
                                            </a>
                                        @endif
                                        @if(!empty($exp->payment_proof_path))
                                            <a href="{{ route('finance.expenses.file', ['id' => $exp->id, 'type' => 'proof']) }}" target="_blank" rel="noopener noreferrer"
                                               class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 hover:underline font-semibold">
                                                <span>Bukti Bayar &darr;</span>
                                            </a>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="p-3 text-right font-mono font-bold tabular-nums text-slate-900 dark:text-white">Rp {{ number_format((float) $exp->amount_idr, 0, ',', '.') }}</td>
                            <td class="p-3">
                                @php
                                    $expBadge = match ($exp->status) {
                                        'PAID' => 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300',
                                        'APPROVED' => 'bg-sky-100 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300',
                                        'REJECTED' => 'bg-rose-100 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300',
                                        default => 'bg-amber-100 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300',
                                    };
                                @endphp
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $expBadge }}">{{ $exp->status }}</span>
                            </td>
                            <td class="p-3 text-right space-x-1">
                                @canany(['finance.manage', 'finance.pay', 'finance.ap_approve'])
                                @if($exp->status === 'PENDING')
                                    <form action="{{ route('finance.expenses.approve', $exp->id) }}" method="POST" class="inline">@csrf
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-semibold cursor-pointer">Setujui</button>
                                    </form>
                                    <form action="{{ route('finance.expenses.reject', $exp->id) }}" method="POST" class="inline" onsubmit="return confirmSweetAlert(event, 'Tolak pengajuan expense {{ $exp->request_no }}?', { isDanger: true, confirmText: 'Ya, Tolak' });">@csrf
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-semibold cursor-pointer">Tolak</button>
                                    </form>
                                @elseif($exp->status === 'APPROVED')
                                    <form action="{{ route('finance.expenses.pay', $exp->id) }}" method="POST" enctype="multipart/form-data" class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        @csrf
                                        <select name="account_id" aria-label="Pilih rekening pembayaran" required class="h-8 px-2 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[11px]">
                                            @foreach($accounts as $acc)
                                                <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                                            @endforeach
                                        </select>
                                        <input type="file" name="proof_file" accept=".pdf,.jpg,.jpeg,.png" {{ empty($exp->payment_proof_path) ? 'required' : '' }} title="Wajib upload bukti bayar" aria-label="Unggah bukti bayar" class="text-[11px] w-36 text-slate-600 dark:text-slate-300">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-[#0284c7] text-white text-[11px] font-bold cursor-pointer">Bayar &amp; Upload Bukti</button>
                                    </form>
                                @endif
                                @endcanany
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6 text-center text-slate-500 dark:text-slate-400">Belum ada pengajuan expense.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- 3. Pengajuan Pembayaran DO & Penggajian HRD -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] font-bold text-sm text-slate-900 dark:text-white">Pembayaran DO (Finance &amp; Verifikasi Transfer Client)</div>
            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-xs">
                @forelse($doPayments as $dp)
                    <div class="p-3.5 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-mono font-bold flex flex-wrap items-center gap-1.5 text-slate-900 dark:text-white tabular-nums">
                                <span>{{ $dp->request_no }} &bull; Rp {{ number_format((float) $dp->amount_idr, 0, ',', '.') }}</span>
                                @if($dp->is_extension)
                                    <span class="px-1.5 py-0.5 rounded bg-purple-100 dark:bg-purple-950/50 text-purple-700 dark:text-purple-300 text-[11px] font-bold">PERPANJANG DO</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                {{ $dp->payment_option === 'CLIENT_PAY' ? 'Opsi 2: Client Direct' : 'Opsi 1: Bayar Finance' }} &bull; Status: <strong>{{ $dp->status }}</strong>
                            </div>
                            @if($dp->payment_option === 'CLIENT_PAY' || !empty($dp->paid_by_remark))
                                <div class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300 text-[11px] font-bold">
                                    <span>{{ $dp->paid_by_remark ?: 'DO DIBAYAR LANGSUNG OLEH CUSTOMER' }}</span>
                                </div>
                            @endif
                            @if(!empty($dp->invoice_file_path) || !empty($dp->proof_file_path))
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px] font-mono">
                                    @if(!empty($dp->invoice_file_path))
                                        <a href="{{ route('finance.do-payments.file', ['id' => $dp->id, 'type' => 'invoice']) }}" target="_blank" rel="noopener noreferrer"
                                           class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] dark:text-sky-300 hover:underline font-semibold">
                                            <span>Invoice DO &darr;</span>
                                        </a>
                                    @endif
                                    @if(!empty($dp->proof_file_path))
                                        <a href="{{ route('finance.do-payments.file', ['id' => $dp->id, 'type' => 'proof']) }}" target="_blank" rel="noopener noreferrer"
                                           class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 hover:underline font-semibold">
                                            <span>Bukti Transfer &darr;</span>
                                        </a>
                                    @endif
                                </div>
                            @endif
                        </div>
                        @if($dp->status !== 'PAID')
                            @canany(['finance.manage', 'finance.pay', 'finance.ap_approve'])
                            <form action="{{ route('finance.do-payments.pay', $dp->id) }}" method="POST" enctype="multipart/form-data" class="flex flex-wrap items-center gap-1.5">
                                @csrf
                                @if($dp->payment_option === 'FINANCE_PAY')
                                    <select name="account_id" aria-label="Pilih rekening pembayaran DO" class="h-8 px-2 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[11px]">
                                        @foreach($accounts as $acc)
                                            <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <input type="file" name="proof_file" accept=".pdf,.jpg,.jpeg,.png" {{ empty($dp->proof_file_path) ? 'required' : '' }} title="Wajib upload bukti bayar DO" aria-label="Unggah bukti bayar DO" class="text-[11px] w-36 text-slate-600 dark:text-slate-300">
                                <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white text-[11px] font-bold cursor-pointer">Verifikasi &amp; Paid</button>
                            </form>
                            @endcanany
                        @endif
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-500 dark:text-slate-400">Belum ada pengajuan DO.</div>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] font-bold text-sm text-slate-900 dark:text-white">Pengajuan Penggajian HRD &rarr; Finance (Rekap Sudah Dibayar)</div>
            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-xs">
                @forelse($payrollRuns as $pr)
                    <div class="p-3.5 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-mono font-bold text-slate-900 dark:text-white">Periode {{ $pr->period }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">Total Net: Rp {{ number_format((float) $pr->total_net, 0, ',', '.') }} &bull; Status: <strong>{{ $pr->status }}</strong></div>
                        </div>
                        @if($pr->status !== 'DISBURSED')
                            @canany(['finance.manage', 'finance.pay', 'finance.ap_approve'])
                            <form action="{{ route('finance.payroll-runs.recap-paid', $pr->id) }}" method="POST" enctype="multipart/form-data" class="flex items-center gap-1.5">
                                @csrf
                                <input type="file" name="proof_file" aria-label="Unggah bukti bayar payroll" class="text-[11px] w-28 text-slate-600 dark:text-slate-300">
                                <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-[#0284c7] text-white text-[11px] font-bold cursor-pointer">Rekap Sudah Dibayar</button>
                            </form>
                            @endcanany
                        @else
                            <span class="px-2 py-0.5 rounded bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 text-[11px] font-bold">SUDAH DIBAYAR</span>
                        @endif
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-500 dark:text-slate-400">Belum ada pengajuan payroll HRD.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
