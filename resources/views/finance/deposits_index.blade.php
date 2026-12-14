@extends('layouts.app')

@section('title', 'Customer Deposits & Escrow Ledger')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="Customer Deposits & Escrow"
        subtitle="Pemantauan saldo titipan dana talangan pabean (escrow), jaminan kontainer, dan uang muka klien."
        :breadcrumbs="[
            ['label' => 'Finance & Treasury', 'url' => route('finance.index')],
            ['label' => 'Customer Deposits'],
        ]"
    >
        <x-slot name="actions">
            @canany(['finance.deposit.manage', 'finance.invoice', 'finance.manage'])
            <button type="button" onclick="document.getElementById('modal-create-deposit').classList.remove('hidden')" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus-circle" class="w-4 h-4 shrink-0"></i>
                <span>Catat Deposit Baru</span>
            </button>
            @endcanany
        </x-slot>
    </x-module-header>

    {{-- Unified Seamless Metric Strip --}}
    <section aria-label="Ringkasan Deposit Klien"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Saldo Deposit Aktif</span>
                    <i data-lucide="wallet" class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" aria-hidden="true"></i>
                </div>
                <div class="text-2xl font-semibold font-mono tabular-nums {{ ($totalSaldoAktif ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalSaldoAktif, 0, ',', '.') }}
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Dana titipan siap potong invoice / talangan</div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Akumulasi Deposit Masuk</span>
                    <i data-lucide="arrow-down-circle" class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" aria-hidden="true"></i>
                </div>
                <div class="text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">
                    Rp {{ number_format($totalDepositMasuk, 0, ',', '.') }}
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Total transfer dana masuk dari klien</div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="flex items-center justify-between mb-1.5">
                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Deposit Terpakai</span>
                    <i data-lucide="arrow-up-right" class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" aria-hidden="true"></i>
                </div>
                <div class="text-2xl font-semibold font-mono tabular-nums {{ ($totalDepositTerpakai ?? 0) > 0 ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalDepositTerpakai, 0, ',', '.') }}
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Pemotongan invoice pabean &amp; operasional</div>
            </div>
        </div>
    </section>

    <!-- Filter & Table Surface -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h2 class="font-bold text-sm text-slate-900 dark:text-white flex items-center gap-2">
                <i data-lucide="list" class="w-4 h-4 text-[#0284c7]"></i>
                <span>Riwayat Setoran Deposit Klien</span>
            </h2>

            <form method="GET" action="{{ route('finance.deposits.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <select name="client_id" aria-label="Filter klien" onchange="this.form.submit()" class="px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-800 dark:text-white">
                    <option value="">-- Semua Klien --</option>
                    @foreach($clients as $c)
                        <option value="{{ $c->id }}" {{ $clientId == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
                <select name="status" aria-label="Filter status deposit" onchange="this.form.submit()" class="px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-800 dark:text-white">
                    <option value="">-- Semua Status --</option>
                    <option value="CONFIRMED" {{ $status == 'CONFIRMED' ? 'selected' : '' }}>CONFIRMED (Ada Saldo)</option>
                    <option value="DEPLETED" {{ $status == 'DEPLETED' ? 'selected' : '' }}>DEPLETED (Habis)</option>
                </select>
            </form>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-500 dark:text-slate-300 font-semibold border-b border-black/[0.06] dark:border-white/[0.08] text-[11px]">
                    <tr>
                        <th class="py-3 px-4">No. Transaksi</th>
                        <th class="py-3 px-4">Klien Importir / Eksportir</th>
                        <th class="py-3 px-4">Tanggal Masuk</th>
                        <th class="py-3 px-4 text-right">Nominal Masuk</th>
                        <th class="py-3 px-4 text-right">Saldo Tersisa</th>
                        <th class="py-3 px-4">Metode &amp; Ref</th>
                        <th class="py-3 px-4">Rekening Masuk</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($deposits as $d)
                        <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-4 font-mono font-bold text-[#0284c7] dark:text-[#38bdf8]">{{ $d->deposit_no }}</td>
                            <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">
                                {{ $d->client->name ?? '-' }}
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-normal">NPWP: {{ $d->client->npwp ?? '-' }}</div>
                            </td>
                            <td class="py-3 px-4 text-slate-600 dark:text-slate-300 tabular-nums">{{ $d->tanggal->format('d/m/Y') }}</td>
                            <td class="py-3 px-4 text-right font-mono font-bold tabular-nums text-slate-900 dark:text-white">
                                Rp {{ number_format($d->nominal, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-bold tabular-nums {{ $d->saldo_sisa > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400' }}">
                                Rp {{ number_format($d->saldo_sisa, 0, ',', '.') }}
                            </td>
                            <td class="py-3 px-4 text-slate-600 dark:text-slate-300">
                                <div>{{ $d->metode_pembayaran }} {{ $d->bank_name ? "({$d->bank_name})" : '' }}</div>
                                <div class="font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $d->nomor_referensi_bank ?: '-' }}</div>
                            </td>
                            <td class="py-3 px-4 text-slate-700 dark:text-slate-200">
                                @php
                                    $rekeningMasuk = $d->rekening_tujuan ?: (($depositAccountMap ?? [])[(string) $d->id] ?? null);
                                @endphp
                                <div class="font-mono text-[11px] font-semibold text-slate-800 dark:text-slate-100">{{ $rekeningMasuk ?: '-' }}</div>
                            </td>
                            <td class="py-3 px-4 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold font-mono {{ $d->status === 'CONFIRMED' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-slate-500/10 text-slate-600 dark:text-slate-300' }}">
                                    {{ $d->status }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right space-x-1">
                                @if($d->saldo_sisa > 0 && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['finance.deposit.manage', 'finance.invoice', 'finance.manage'])))
                                    <button type="button" onclick="openDeductModal('{{ $d->id }}', '{{ $d->deposit_no }}', '{{ addslashes($d->client->name ?? '-') }}', {{ $d->saldo_sisa }})" class="btn-apple-gray !h-8 !px-2.5 text-[11px] text-[#0284c7] dark:text-[#38bdf8]">
                                        <span>Potong Saldo</span>
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-slate-500 dark:text-slate-400">Belum ada transaksi deposit klien yang dicatat.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3 border-t border-black/[0.06] dark:border-white/[0.08]">
            {{ $deposits->links() }}
        </div>
    </div>
</div>

<!-- Modal Catat Setoran Deposit Baru -->
<div id="modal-create-deposit" role="dialog" aria-modal="true" aria-labelledby="create-deposit-title" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-create-deposit').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/10 mb-4">
            <div>
                <h3 id="create-deposit-title" class="text-base font-bold text-black dark:text-white">Catat Setoran Deposit Klien</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Penerimaan dana titipan pabean / jaminan kontainer</p>
            </div>
            <button type="button" aria-label="Tutup modal setoran deposit" onclick="document.getElementById('modal-create-deposit').classList.add('hidden')" class="btn-apple-gray !p-1.5 rounded-full">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form action="{{ route('finance.deposits.store') }}" method="POST" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <div>
                <label for="dep_client_id" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">Klien <span class="text-rose-500">*</span></label>
                <select id="dep_client_id" name="client_id" required class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    <option value="">-- Pilih Klien --</option>
                    @foreach($clients as $c)
                        <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->code }})</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="dep_tanggal" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">Tanggal Masuk <span class="text-rose-500">*</span></label>
                    <input id="dep_tanggal" type="date" name="tanggal" required value="{{ date('Y-m-d') }}" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                </div>
                <div>
                    <label for="dep_nominal" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">Nominal Deposit (IDR) <span class="text-rose-500">*</span></label>
                    <input id="dep_nominal" type="number" step="any" name="nominal" required placeholder="Contoh: 50000000" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono font-bold text-xs">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="dep_metode" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">Metode Pembayaran <span class="text-rose-500">*</span></label>
                    <select id="dep_metode" name="metode_pembayaran" required class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                        <option value="BANK_TRANSFER">Transfer Bank</option>
                        <option value="CASH">Tunai / Cash</option>
                        <option value="GIRO">Bilyet Giro / Cek</option>
                    </select>
                </div>
                <div>
                    <label for="dep_bank_name" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">Bank Pengirim</label>
                    <input id="dep_bank_name" type="text" name="bank_name" placeholder="Misal: BCA / Mandiri" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                </div>
            </div>
            <div>
                <label for="dep_cash_bank_account" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">Masuk ke Rekening Perusahaan (Kas/Bank)</label>
                <select id="dep_cash_bank_account" name="cash_bank_account_id" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    <option value="">-- Otomatis Pilih Berdasarkan Bank --</option>
                    @foreach(($bankAccounts ?? []) as $acc)
                        <option value="{{ $acc->id }}">
                            {{ $acc->bank ? $acc->bank . ' — ' : '' }}{{ $acc->account_no ? $acc->account_no . ' ' : '' }}({{ $acc->name }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="dep_ref_bank" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">No. Referensi / Berita Transfer</label>
                <input id="dep_ref_bank" type="text" name="nomor_referensi_bank" placeholder="Contoh: TRF-BCA-202611-0091" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
            </div>
            <div>
                <label for="dep_catatan" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">Catatan Peruntukan</label>
                <input id="dep_catatan" type="text" name="catatan" placeholder="Contoh: Titipan dana Bea Masuk &amp; PPN Impor SHP-202611-0001" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
            </div>
            <div class="pt-3 border-t border-black/[0.06] dark:border-white/10 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-create-deposit').classList.add('hidden')" class="btn-apple-gray !h-9 text-xs">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9 text-xs">Simpan Deposit</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Potong Saldo Deposit -->
<div id="modal-deduct-deposit" role="dialog" aria-modal="true" aria-labelledby="deduct-deposit-title" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-deduct-deposit').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/10 mb-4">
            <div>
                <h3 id="deduct-deposit-title" class="text-base font-bold text-black dark:text-white">Potong Saldo Deposit Klien</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400" id="deduct_subtitle">Alokasi pembayaran invoice / biaya</p>
            </div>
            <button type="button" aria-label="Tutup modal potong saldo" onclick="document.getElementById('modal-deduct-deposit').classList.add('hidden')" class="btn-apple-gray !p-1.5 rounded-full">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form action="{{ route('finance.deposits.deduct') }}" method="POST" class="space-y-3">
            @csrf
            <input type="hidden" name="client_deposit_id" id="deduct_deposit_id">
            <div>
                <label for="deduct_max_display" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">Maksimum Saldo Tersedia</label>
                <input type="text" id="deduct_max_display" readonly class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-white/5 font-mono font-bold text-xs text-emerald-600 dark:text-emerald-400 tabular-nums">
            </div>
            <div>
                <label for="deduct_nominal" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">Nominal Pemotongan (IDR) <span class="text-rose-500">*</span></label>
                <input type="number" step="any" name="nominal" id="deduct_nominal" required class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono font-bold text-xs tabular-nums">
            </div>
            <div>
                <label for="deduct_keterangan" class="block font-semibold text-xs text-slate-700 dark:text-slate-300 mb-1">Keterangan Pemotongan <span class="text-rose-500">*</span></label>
                <input id="deduct_keterangan" type="text" name="keterangan" required placeholder="Contoh: Pembayaran Invoice Klien INV-202611-0001" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
            </div>
            <div class="pt-3 border-t border-black/[0.06] dark:border-white/10 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-deduct-deposit').classList.add('hidden')" class="btn-apple-gray !h-9 text-xs">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9 text-xs !bg-indigo-600">Konfirmasi Potong Saldo</button>
            </div>
        </form>
    </div>
</div>

<script>
function openDeductModal(depositId, depositNo, clientName, saldo) {
    document.getElementById('deduct_deposit_id').value = depositId;
    document.getElementById('deduct_subtitle').textContent = `Deposit ${depositNo} - Klien: ${clientName}`;
    document.getElementById('deduct_max_display').value = `Rp ${saldo.toLocaleString('id-ID')}`;
    document.getElementById('deduct_nominal').max = saldo;
    document.getElementById('deduct_nominal').value = saldo;
    document.getElementById('modal-deduct-deposit').classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        document.getElementById('modal-create-deposit')?.classList.add('hidden');
        document.getElementById('modal-deduct-deposit')?.classList.add('hidden');
    }
});
</script>
@endsection
