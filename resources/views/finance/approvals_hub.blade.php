@extends('layouts.app')

@section('title', 'Finance — Pusat Approval & Pencairan Operasional')

@section('content')
<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Pusat Approval Keuangan &amp; Pencairan"
        subtitle="Approval Pengajuan Expense (Traffic/DO/Dokumen), Pembayaran DO (Opsi 1 &amp; 2), Verifikasi Transfer Klien, dan Rekap Gaji HRD."
        :breadcrumbs="[
            ['label' => 'Finance', 'url' => route('finance.index')],
            ['label' => 'Pusat Approval Keuangan'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('finance.reports') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                <span>9 Laporan Finance</span>
            </a>
            <a href="{{ route('finance.cash-bank.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="landmark" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Kas &amp; Bank</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- 1. Form Pengajuan Expense Baru -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3">Ajukan Expense Operasional Baru (Traffic / DO / Dokumen)</h2>
        <form action="{{ route('finance.expenses.store') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs items-end">
            @csrf
            <div>
                <label class="block font-semibold mb-1">Divisi Pengaju *</label>
                <select name="requester_division" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                    <option value="TRAFFIC">Traffic</option>
                    <option value="DO">DO Pelayaran</option>
                    <option value="DOCUMENT">Dokumen</option>
                    <option value="GENERAL">Umum</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">Proyek (Opsional)</label>
                <select name="shipment_id" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                    <option value="">-- Non-Proyek --</option>
                    @foreach($shipments as $s)
                        <option value="{{ $s->id }}">{{ $s->project_no }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">Kategori Biaya *</label>
                <input type="text" name="category" required placeholder="THC / LOLO / Gudang / Ops" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1">Keterangan *</label>
                <input type="text" name="description" required placeholder="Uraian pengeluaran" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1">Nominal (Rp) *</label>
                <input type="number" step="1" min="1" name="amount_idr" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Ajukan Expense</button>
            </div>
        </form>
    </div>

    <!-- 2. Antrian Expense Request -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-hidden">
        <div class="p-4 border-b border-black/[0.06] dark:border-white/10 font-bold text-sm">Antrian Pengajuan Expense Operasional</div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-black/[0.02] dark:bg-white/[0.02] text-[10px] font-bold uppercase text-slate-500">
                    <tr>
                        <th class="p-3">No. Request</th>
                        <th class="p-3">Divisi &amp; Proyek</th>
                        <th class="p-3">Kategori &amp; Deskripsi</th>
                        <th class="p-3 text-right">Nominal</th>
                        <th class="p-3">Status</th>
                        <th class="p-3 text-right">Aksi Finance</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.05]">
                    @forelse($expenseRequests as $exp)
                        <tr>
                            <td class="p-3 font-mono font-bold">{{ $exp->request_no }}</td>
                            <td class="p-3">{{ $exp->requester_division }} @if($exp->shipment) • <span class="font-mono text-[#0284c7]">{{ $exp->shipment->project_no }}</span> @endif</td>
                            <td class="p-3"><strong>{{ $exp->category }}</strong> — {{ $exp->description }}</td>
                            <td class="p-3 text-right font-mono font-bold tabular-nums">Rp {{ number_format((float) $exp->amount_idr, 0, ',', '.') }}</td>
                            <td class="p-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-white/10">{{ $exp->status }}</span></td>
                            <td class="p-3 text-right space-x-1">
                                @if($exp->status === 'PENDING')
                                    <form action="{{ route('finance.expenses.approve', $exp->id) }}" method="POST" class="inline">@csrf
                                        <button type="submit" class="px-2.5 py-1 rounded bg-emerald-600 text-white text-[10px] font-bold cursor-pointer">Approve</button>
                                    </form>
                                    <form action="{{ route('finance.expenses.reject', $exp->id) }}" method="POST" class="inline">@csrf
                                        <button type="submit" class="px-2.5 py-1 rounded bg-rose-600 text-white text-[10px] font-bold cursor-pointer">Tolak</button>
                                    </form>
                                @elseif($exp->status === 'APPROVED')
                                    <form action="{{ route('finance.expenses.pay', $exp->id) }}" method="POST" enctype="multipart/form-data" class="inline-flex items-center gap-1">
                                        @csrf
                                        <select name="account_id" required class="h-7 px-2 rounded border text-[10px]">
                                            @foreach($accounts as $acc)
                                                <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                                            @endforeach
                                        </select>
                                        <input type="file" name="proof_file" class="text-[10px] w-32">
                                        <button type="submit" class="px-2.5 py-1 rounded bg-[#0284c7] text-white text-[10px] font-bold cursor-pointer">Bayar &amp; Upload Bukti</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6 text-center text-slate-400">Belum ada pengajuan expense.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- 3. Pengajuan Pembayaran DO & Penggajian HRD -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/10 font-bold text-sm">Pembayaran DO (Finance &amp; Verifikasi Transfer Client)</div>
            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.05] text-xs">
                @forelse($doPayments as $dp)
                    <div class="p-3.5 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-mono font-bold">{{ $dp->request_no }} • Rp {{ number_format((float) $dp->amount_idr, 0, ',', '.') }}</div>
                            <div class="text-[11px] text-slate-500">{{ $dp->payment_option === 'CLIENT_PAY' ? 'Opsi 2: Client Direct' : 'Opsi 1: Bayar Finance' }} • Status: <strong>{{ $dp->status }}</strong></div>
                        </div>
                        @if($dp->status !== 'PAID')
                            <form action="{{ route('finance.do-payments.pay', $dp->id) }}" method="POST" enctype="multipart/form-data" class="flex items-center gap-1">
                                @csrf
                                @if($dp->payment_option === 'FINANCE_PAY')
                                    <select name="account_id" class="h-7 px-2 rounded border text-[10px]">
                                        @foreach($accounts as $acc)
                                            <option value="{{ $acc->id }}">{{ $acc->name }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <button type="submit" class="px-2.5 py-1 rounded bg-emerald-600 text-white text-[10px] font-bold cursor-pointer">Verifikasi &amp; Paid</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-400">Belum ada pengajuan DO.</div>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/10 font-bold text-sm">Pengajuan Penggajian HRD &rarr; Finance (Rekap Sudah Dibayar)</div>
            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.05] text-xs">
                @forelse($payrollRuns as $pr)
                    <div class="p-3.5 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-mono font-bold">Periode {{ $pr->period }}</div>
                            <div class="text-[11px] text-slate-500">Total Net: Rp {{ number_format((float) $pr->total_net, 0, ',', '.') }} • Status: <strong>{{ $pr->status }}</strong></div>
                        </div>
                        @if($pr->status !== 'DISBURSED')
                            <form action="{{ route('finance.payroll-runs.recap-paid', $pr->id) }}" method="POST" enctype="multipart/form-data" class="flex items-center gap-1">
                                @csrf
                                <input type="file" name="proof_file" class="text-[10px] w-28">
                                <button type="submit" class="px-2.5 py-1 rounded bg-[#0284c7] text-white text-[10px] font-bold cursor-pointer">Rekap Sudah Dibayar</button>
                            </form>
                        @else
                            <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[10px] font-bold">SUDAH DIBAYAR</span>
                        @endif
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-400">Belum ada pengajuan payroll HRD.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
