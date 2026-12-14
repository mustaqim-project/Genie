@extends('layouts.app')

@section('title', 'Quotations & Sales Orders (CRM)')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" 
     x-data="{ 
         showCreateModal: false, 
         showEditModal: false,
         editQuo: { id: '', origin_port: '', destination_port: '', total_estimate: 0, valid_until: '', terms: '' },
         showSendMailModal: false, 
         mailTarget: { id: '', no: '', client: '', email: '', previewUrl: '', sendUrl: '' } 
     }"
     @keydown.escape.window="showCreateModal = false; showEditModal = false; showSendMailModal = false">

    <x-module-header
        title="Quotations &amp; Sales Orders"
        subtitle="Penawaran tarif freight, PPJK, trucking inland, dan konversi Sales Order."
        badge="Commercial"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Commercial & CRM', 'url' => route('crm.index')],
            ['label' => 'Quotations & Sales Orders'],
        ]"
    >
        <x-slot name="actions">
            @canany(['crm.quotation.create', 'crm.manage', 'crm.deal'])
            <button type="button" @click="showCreateModal = true"
                    class="btn-apple-filled cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Buat Penawaran Baru</span>
            </button>
            @endcanany
        </x-slot>
    </x-module-header>

    <!-- UNIFIED SEAMLESS METRIC STRIP -->
    <section aria-label="Ringkasan statistik penawaran"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Total Penawaran</div>
                <div class="text-[24px] font-semibold text-black dark:text-white font-mono tabular-nums mt-1">{{ $stats['total'] ?? $quotations->total() }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">Semua arsip quotation</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Draft Disiapkan</div>
                <div class="text-[24px] font-semibold text-black dark:text-white font-mono tabular-nums mt-1">{{ $stats['draft'] ?? 0 }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">Kalkulasi biaya internal</div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Terkirim ke Klien</div>
                <div class="text-[24px] font-semibold font-mono tabular-nums mt-1 {{ ($stats['sent'] ?? 0) > 0 ? 'text-[#0284c7] dark:text-[#0A84FF]' : 'text-black dark:text-white' }}">{{ $stats['sent'] ?? 0 }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">Menunggu konfirmasi prospek</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Deal Disetujui</div>
                <div class="text-[24px] font-semibold font-mono tabular-nums mt-1 {{ ($stats['accepted'] ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-black dark:text-white' }}">{{ $stats['accepted'] ?? 0 }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">Siap buka proyek shipment</div>
            </div>
        </div>
    </section>

    <!-- Data Ledger Table & Integrated Filter -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-[15px] text-slate-900 dark:text-white">Daftar Penawaran Harga Forwarder &amp; PPJK</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">
                    Menampilkan <strong>{{ $quotations->count() }}</strong> dari <strong>{{ $quotations->total() }}</strong> penawaran
                </p>
            </div>
            <form method="GET" action="{{ route('crm.quotations.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <label for="quo-status-filter" class="sr-only">Filter Status Quotation</label>
                <select id="quo-status-filter" name="status" class="min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    <option value="">Semua Status Quotation</option>
                    <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>DRAFT (Kalkulasi)</option>
                    <option value="SENT" {{ request('status') === 'SENT' ? 'selected' : '' }}>SENT (Terkirim)</option>
                    <option value="ACCEPTED" {{ request('status') === 'ACCEPTED' ? 'selected' : '' }}>ACCEPTED (Disetujui / Deal)</option>
                    <option value="REJECTED" {{ request('status') === 'REJECTED' ? 'selected' : '' }}>REJECTED (Batal)</option>
                </select>
                <button type="submit" class="btn-apple-gray !h-11 sm:!h-[36px] !px-4 cursor-pointer">
                    Filter
                </button>
                @if(request('status'))
                    <a href="{{ route('crm.quotations.index') }}" class="btn-apple-plain !h-11 sm:!h-[36px] !px-3">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <div class="table-responsive overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-black/55 dark:text-white/55 font-semibold border-b border-black/[0.06] dark:border-white/[0.08] text-[11px]">
                    <tr>
                        <th class="py-3 px-4">No. Quotation &amp; Tgl</th>
                        <th class="py-3 px-4">Klien Prospek</th>
                        <th class="py-3 px-4">Rute Pengiriman</th>
                        <th class="py-3 px-4 text-right">Total Estimasi (IDR)</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($quotations as $quo)
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3.5 px-4 font-mono">
                                <span class="font-bold text-slate-900 dark:text-white">{{ $quo->quotation_number ?? $quo->quotation_no }}</span>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5 tabular-nums">Tgl: {{ $quo->issue_date ? $quo->issue_date->format('d/m/Y') : ($quo->created_at ? $quo->created_at->format('d/m/Y') : '-') }}</div>
                            </td>
                            <td class="py-3.5 px-4 font-medium text-slate-800 dark:text-slate-200">
                                <div class="font-bold text-slate-900 dark:text-white">{{ $quo->client->name ?? '-' }}</div>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 font-mono tabular-nums">NPWP: {{ $quo->client->npwp ?? '-' }}</div>
                            </td>
                            <td class="py-3.5 px-4 text-slate-700 dark:text-slate-300">
                                <div class="font-medium text-slate-800 dark:text-white">{{ $quo->origin_port ?? 'Shanghai' }} &rarr; {{ $quo->destination_port ?? 'Tanjung Priok' }}</div>
                                @if($quo->valid_until)
                                    <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5 tabular-nums">Berlaku s/d: {{ \Carbon\Carbon::parse($quo->valid_until)->format('d/m/Y') }}</div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right font-mono font-bold text-slate-900 dark:text-white text-sm tabular-nums">
                                Rp {{ number_format($quo->total_estimate ?? $quo->total_idr ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold font-mono
                                    {{ $quo->status === 'ACCEPTED' ? 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800' : ($quo->status === 'SENT' ? 'bg-sky-100 dark:bg-sky-950/50 text-sky-800 dark:text-sky-300 border border-sky-200 dark:border-sky-800' : 'bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300') }}">
                                    {{ $quo->status }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if($quo->discount_approval_status === 'PENDING_APPROVAL')
                                        @canany(['crm.manage', 'crm.deal', 'approval.manage'])
                                        <form action="{{ route('crm.quotations.approve-discount', $quo->id) }}" method="POST" class="inline-block">
                                            @csrf
                                            <input type="hidden" name="action" value="APPROVE">
                                            <button type="submit" class="btn-apple-filled !py-1 !px-2.5 !text-[11px] !bg-amber-600 hover:!bg-amber-700 inline-flex items-center gap-1" title="Setujui Diskon > 10% (Direksi)">
                                                <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
                                                <span>Approve Diskon</span>
                                            </button>
                                        </form>
                                        @endcanany
                                    @elseif($quo->status === 'SENT')
                                        @canany(['crm.quotation.edit', 'crm.manage', 'crm.deal'])
                                        <form action="{{ route('crm.quotations.status', $quo->id) }}" method="POST" class="inline-block">
                                            @csrf
                                            <input type="hidden" name="status" value="ACCEPTED">
                                            <button type="submit" class="btn-apple-filled !py-1 !px-2.5 !text-[11px] !bg-emerald-600 hover:!bg-emerald-700 inline-flex items-center gap-1">
                                                <i data-lucide="check" class="w-3.5 h-3.5"></i>
                                                <span>Deal</span>
                                            </button>
                                        </form>
                                        @endcanany
                                    @elseif(in_array($quo->status, ['ACCEPTED', 'APPROVED']))
                                        @canany(['crm.quotation.edit', 'crm.manage', 'crm.deal'])
                                        <form action="{{ route('crm.quotations.convert-to-invoice', $quo->id) }}" method="POST" class="inline-block" data-confirm="Konversi Penawaran Harga ini menjadi Invoice Penagihan Klien?">
                                            @csrf
                                            <button type="submit" class="btn-apple-filled !py-1 !px-2.5 !text-[11px] !bg-blue-600 hover:!bg-blue-700 inline-flex items-center gap-1" title="Konversi Otomatis ke Invoice Klien">
                                                <i data-lucide="receipt" class="w-3.5 h-3.5"></i>
                                                <span>Jadikan Invoice</span>
                                            </button>
                                        </form>
                                        @endcanany
                                    @elseif(!in_array($quo->status, ['REJECTED', 'EXPIRED'], true))
                                        @canany(['crm.quotation.edit', 'crm.manage', 'crm.deal'])
                                        <form action="{{ route('crm.quotations.convert-to-so', $quo->id) }}" method="POST" class="inline-block">
                                            @csrf
                                            <button type="submit"
                                                    class="btn-apple-filled !py-1 !px-2.5 !text-[11px] !bg-indigo-600 hover:!bg-indigo-700 inline-flex items-center gap-1"
                                                    title="Konversi ke Sales Order">
                                                <i data-lucide="file-check" class="w-3.5 h-3.5"></i>
                                                <span>Jadikan SO</span>
                                            </button>
                                        </form>
                                        @endcanany
                                    @endif

                                    <a href="{{ route('pdf.quotation', $quo->id) }}" target="_blank" rel="noopener noreferrer"
                                       class="btn-apple-gray !py-1 !px-2.5 !text-[11px]">
                                        <i data-lucide="printer" class="w-3.5 h-3.5 text-slate-500 dark:text-slate-400"></i>
                                        <span>PDF</span>
                                    </a>

                                    <x-action-menu :width="230" title="Opsi Penawaran">
                                        @canany(['crm.quotation.edit', 'crm.manage', 'crm.deal'])
                                        <button type="button"
                                                @click="showSendMailModal = true; mailTarget = { id: '{{ $quo->id }}', no: '{{ $quo->quotation_no ?? ('QUO-'.$quo->id) }}', client: '{{ addslashes($quo->client?->name ?? '') }}', email: '{{ addslashes($quo->client?->email ?? '') }}', previewUrl: '{{ route('emails.preview.quotation', $quo->id) }}', sendUrl: '{{ route('crm.quotations.send-email', $quo->id) }}' }; open = false"
                                                class="action-menu-item text-amber-600 dark:text-amber-400">
                                            <i data-lucide="send" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Kirim Email Penawaran</span>
                                        </button>
                                        @endcanany
                                        <a href="{{ route('emails.preview.quotation', $quo->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item text-sky-600 dark:text-sky-400">
                                            <i data-lucide="eye" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Preview Email</span>
                                        </a>

                                        @canany(['crm.quotation.edit', 'crm.manage', 'crm.deal'])
                                        @if($quo->discount_approval_status === 'PENDING_APPROVAL' && $quo->status === 'SENT')
                                            <form action="{{ route('crm.quotations.status', $quo->id) }}" method="POST">
                                                @csrf
                                                <input type="hidden" name="status" value="ACCEPTED">
                                                <button type="submit" class="action-menu-item text-emerald-600 dark:text-emerald-400">
                                                    <i data-lucide="check" class="w-3.5 h-3.5 shrink-0"></i>
                                                    <span>Tandai Deal</span>
                                                </button>
                                            </form>
                                        @endif

                                        @if(!in_array($quo->status, ['REJECTED', 'EXPIRED'], true))
                                            <div class="action-menu-divider"></div>
                                            @if($quo->discount_approval_status === 'PENDING_APPROVAL' || $quo->status === 'SENT' || in_array($quo->status, ['ACCEPTED', 'APPROVED']))
                                                <form action="{{ route('crm.quotations.convert-to-so', $quo->id) }}" method="POST">
                                                    @csrf
                                                    <button type="submit"
                                                            class="action-menu-item text-indigo-600 dark:text-indigo-400 {{ $quo->discount_approval_status === 'PENDING_APPROVAL' ? 'opacity-70' : '' }}">
                                                        <i data-lucide="file-check" class="w-3.5 h-3.5 shrink-0"></i>
                                                        <span>Jadikan Sales Order (SO)</span>
                                                    </button>
                                                </form>
                                            @endif
                                            <button type="button"
                                                    onclick="openConvertToProjectModal('{{ route('crm.quotations.convert-to-project', $quo->id) }}', '{{ $quo->quotation_no ?? $quo->quotation_number }}')"
                                                    @click="open = false"
                                                    class="action-menu-item text-teal-600 dark:text-teal-400">
                                                <i data-lucide="folder-plus" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Buka Project Shipment</span>
                                            </button>
                                        @endif

                                        @if($quo->status === 'SENT')
                                            <form action="{{ route('crm.quotations.convert-to-invoice', $quo->id) }}" method="POST" data-confirm="Konversi Penawaran Harga ini menjadi Invoice Penagihan Klien?">
                                                @csrf
                                                <button type="submit" class="action-menu-item text-blue-600 dark:text-blue-400">
                                                    <i data-lucide="receipt" class="w-3.5 h-3.5 shrink-0"></i>
                                                    <span>Jadikan Invoice</span>
                                                </button>
                                            </form>
                                        @endif

                                        @if($quo->status !== 'ACCEPTED')
                                            <div class="action-menu-divider"></div>
                                            <button type="button"
                                                    @click="editQuo = {{ \Illuminate\Support\Js::from([
                                                        'id' => $quo->id,
                                                        'origin_port' => $quo->pelabuhan_asal ?? '',
                                                        'destination_port' => $quo->pelabuhan_tujuan ?? '',
                                                        'total_estimate' => (float) ($quo->subtotal_idr ?? 0),
                                                        'valid_until' => $quo->valid_until ? \Carbon\Carbon::parse($quo->valid_until)->format('Y-m-d') : '',
                                                        'terms' => $quo->syarat_ketentuan ?? '',
                                                    ]) }}; showEditModal = true; open = false"
                                                    class="action-menu-item">
                                                <i data-lucide="edit-3" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                                <span>Edit Penawaran</span>
                                            </button>
                                        @endif
                                        @endcanany
                                        @if($quo->status !== 'ACCEPTED')
                                            @canany(['crm.quotation.delete', 'crm.manage', 'crm.deal'])
                                                <form action="{{ route('crm.quotations.destroy', $quo->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus penawaran {{ $quo->quotation_no }} ke Recycle Bin?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="action-menu-item-danger">
                                                        <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                                                        <span>Hapus</span>
                                                    </button>
                                                </form>
                                            @endcanany
                                        @endif
                                    </x-action-menu>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                <div class="max-w-xs mx-auto flex flex-col items-center">
                                    <div class="w-10 h-10 rounded-xl bg-slate-100 dark:bg-white/10 flex items-center justify-center text-slate-400 dark:text-slate-500 mb-2">
                                        <i data-lucide="file-question" class="w-5 h-5"></i>
                                    </div>
                                    <p class="text-xs font-semibold text-slate-800 dark:text-slate-200">Belum Ada Penawaran Harga</p>
                                    <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">Klik tombol "Buat Penawaran Baru" di atas untuk menerbitkan penawaran harga pertama Anda.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.08]">
            {{ $quotations->links() }}
        </div>
    </div>

    <!-- Modal Form Buat Quotation -->
    <div x-show="showCreateModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         aria-labelledby="quo-create-title"
         x-cloak>
        <div x-show="showCreateModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/55"
             @click="showCreateModal = false"
             aria-hidden="true"></div>

        <div x-show="showCreateModal"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-3xl border border-black/10 dark:border-white/10 shadow-2xl p-6 pb-24 sm:pb-6 text-xs">
            
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto -mt-2 mb-4"></div>

            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08] mb-4">
                <div>
                    <h3 id="quo-create-title" class="text-sm font-bold text-slate-900 dark:text-white">Buat Surat Penawaran Harga Baru</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Penetapan tarif freight &amp; jasa pengurusan kepabeanan</p>
                </div>
                <button type="button" @click="showCreateModal = false" aria-label="Tutup modal buat penawaran" class="btn-apple-gray !p-2 rounded-full cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('crm.quotations.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="quo-create-client" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pilih Klien / Prospek <span class="text-rose-500">*</span></label>
                    <select id="quo-create-client" name="client_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                        <option value="">-- Pilih Klien --</option>
                        @foreach($clients as $c)
                            <option value="{{ $c->id }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="quo-create-origin" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pelabuhan Asal <span class="text-rose-500">*</span></label>
                        <input id="quo-create-origin" type="text" name="origin_port" list="quo-ports-list" required placeholder="Cari pelabuhan asal..." class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                    <div>
                        <label for="quo-create-dest" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pelabuhan Tujuan <span class="text-rose-500">*</span></label>
                        <input id="quo-create-dest" type="text" name="destination_port" list="quo-ports-list" required placeholder="Cari pelabuhan tujuan..." class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                </div>
                <datalist id="quo-ports-list">
                    @foreach($ports ?? [] as $portCode => $portLabel)
                        <option value="{{ $portLabel }} ({{ $portCode }})"></option>
                    @endforeach
                </datalist>

                <div>
                    <label for="quo-create-total" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Estimasi Total Penawaran (IDR) <span class="text-rose-500">*</span></label>
                    <input id="quo-create-total" type="number" step="any" name="total_estimate" required placeholder="Contoh: 26800000" class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none font-mono tabular-nums">
                </div>

                <div>
                    <label for="quo-create-valid" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Masa Berlaku Penawaran Sampai</label>
                    <input id="quo-create-valid" type="date" name="valid_until" value="{{ now()->addDays(30)->format('Y-m-d') }}" class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>

                <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-end space-x-2">
                    <button type="button" @click="showCreateModal = false" class="btn-apple-gray cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled cursor-pointer">Terbitkan Quotation</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Kirim Email Penawaran Harga (Divisi Marketing) -->
    <div x-show="showSendMailModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         aria-labelledby="quo-mail-title"
         x-cloak>
        <div x-show="showSendMailModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/55"
             @click="showSendMailModal = false"
             aria-hidden="true"></div>

        <div x-show="showSendMailModal"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-3xl border border-black/10 dark:border-white/10 shadow-2xl p-6 pb-24 sm:pb-6 text-xs space-y-4">
            
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto -mt-2 mb-3"></div>

            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-amber-500/15 text-amber-700 dark:text-amber-300 flex items-center justify-center font-bold">
                        <i data-lucide="send" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h3 id="quo-mail-title" class="text-sm font-bold text-slate-900 dark:text-white">Kirim Email Penawaran Harga Resmi</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Dikirim atas nama resmi Divisi Marketing &amp; Sales</p>
                    </div>
                </div>
                <button type="button" @click="showSendMailModal = false" aria-label="Tutup modal kirim email" class="btn-apple-gray !p-1.5 rounded-full cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <!-- Identitas Pengirim Resmi Divisi Marketing -->
            <div class="p-3 rounded-xl bg-amber-50/50 dark:bg-amber-950/20 border border-amber-200/80 dark:border-amber-900/40 text-[11px] space-y-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-semibold text-amber-900 dark:text-amber-300 flex items-center gap-1.5">
                        <i data-lucide="badge-check" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400"></i>
                        <span>Divisi Pengirim: <strong>Marketing &amp; Sales</strong></span>
                    </span>
                    <span class="px-2 py-0.5 rounded-md font-mono text-[11px] font-bold bg-amber-200/80 dark:bg-amber-900/60 text-amber-900 dark:text-amber-200">
                        {{ \App\Models\SystemSetting::get('email_marketing_from_address', 'marketing@agungtranssolusindo.com') }}
                    </span>
                </div>
                <div class="text-slate-600 dark:text-slate-300">
                    Nama Pengirim: <strong>{{ \App\Models\SystemSetting::get('email_marketing_from_name', 'PT Agung Trans Solusindo - Marketing') }}</strong> &bull; Reply-To: <span class="font-mono">{{ \App\Models\SystemSetting::get('email_marketing_reply_to', 'marketing@agungtranssolusindo.com') }}</span>
                </div>
            </div>

            <form :action="mailTarget.sendUrl" method="POST" class="space-y-3.5">
                @csrf
                <div>
                    <label for="quo-mail-no" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Penawaran</label>
                    <input id="quo-mail-no" type="text" :value="mailTarget.no + ' (' + mailTarget.client + ')'" readonly class="w-full px-3 py-2 rounded-xl bg-black/[0.03] dark:bg-white/5 border border-black/10 dark:border-white/10 text-slate-600 dark:text-slate-300 text-xs font-medium cursor-not-allowed">
                </div>

                <div>
                    <label for="quo-mail-recipient" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Klien Penerima <span class="text-rose-500">*</span></label>
                    <input id="quo-mail-recipient" type="email" name="recipient_email" x-model="mailTarget.email" required placeholder="klien@perusahaan.com" class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none">
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Dapat diubah apabila penawaran ditujukan ke PIC/departemen spesifik klien.</p>
                </div>

                <div>
                    <label for="quo-mail-notes" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Tambahan / Pesan Pengantar (Opsional)</label>
                    <textarea id="quo-mail-notes" name="custom_notes" rows="3" placeholder="Tuliskan catatan khusus atau pesan negosiasi yang akan tampil pada body email..." class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none"></textarea>
                </div>

                <div class="p-2.5 rounded-xl bg-black/[0.025] dark:bg-white/5 border border-black/[0.06] dark:border-white/10 flex items-center justify-between text-[11px] text-slate-600 dark:text-slate-300">
                    <span class="flex items-center gap-1.5">
                        <i data-lucide="file-text" class="w-3.5 h-3.5 text-rose-500"></i>
                        <span>Lampiran Otomatis: <strong>Quotation PDF</strong></span>
                    </span>
                    <a :href="mailTarget.previewUrl" target="_blank" class="text-[#0284c7] dark:text-[#0A84FF] hover:underline font-semibold flex items-center gap-1" rel="noopener noreferrer">
                        <span>Preview Format Email</span>
                        <i data-lucide="external-link" class="w-3 h-3"></i>
                    </a>
                </div>

                <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-end space-x-2">
                    <button type="button" @click="showSendMailModal = false" class="btn-apple-gray cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled !bg-amber-600 hover:!bg-amber-700 inline-flex items-center gap-1.5 text-white cursor-pointer">
                        <i data-lucide="send" class="w-3.5 h-3.5"></i>
                        <span>Kirim Email Penawaran Sekarang</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Quotation -->
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="quo-edit-title">
        <div class="fixed inset-0 bg-black/55" @click="showEditModal = false"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 rounded-t-[28px] sm:rounded-3xl p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 id="quo-edit-title" class="text-sm font-bold text-slate-900 dark:text-white">Edit Surat Penawaran Harga</h3>
                <button type="button" @click="showEditModal = false" aria-label="Tutup modal edit penawaran" class="btn-apple-gray !p-2 rounded-full cursor-pointer"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form :action="'/crm/quotations/' + editQuo.id" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="quo-edit-origin" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pelabuhan Asal *</label>
                        <input id="quo-edit-origin" type="text" name="origin_port" list="quo-ports-list" x-model="editQuo.origin_port" required class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label for="quo-edit-dest" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pelabuhan Tujuan *</label>
                        <input id="quo-edit-dest" type="text" name="destination_port" list="quo-ports-list" x-model="editQuo.destination_port" required class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="quo-edit-total" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Estimasi Total (IDR) *</label>
                        <input id="quo-edit-total" type="number" step="any" name="total_estimate" x-model="editQuo.total_estimate" min="0" required class="input-apple !h-9 !text-xs w-full font-mono tabular-nums">
                    </div>
                    <div>
                        <label for="quo-edit-valid" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berlaku Sampai</label>
                        <input id="quo-edit-valid" type="date" name="valid_until" x-model="editQuo.valid_until" class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>
                <div>
                    <label for="quo-edit-terms" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Syarat &amp; Ketentuan</label>
                    <textarea id="quo-edit-terms" name="terms" rows="2" x-model="editQuo.terms" class="input-apple !py-1.5 !text-xs w-full"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditModal = false" class="btn-apple-gray cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

</div>

<!-- Modal Konversi Quotation ke Project Shipment -->
<div id="modalConvertToProject" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="quo-convert-title">
    <div onclick="document.getElementById('modalConvertToProject').classList.add('hidden')" class="fixed inset-0 bg-black/55"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-3xl border border-black/10 dark:border-white/10 shadow-2xl p-6 pb-24 sm:pb-6 text-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h3 id="quo-convert-title" class="text-sm font-bold text-slate-900 dark:text-white">Buka Project Shipment dari Quotation</h3>
                <p id="convertProjectLabel" class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-0.5"></p>
            </div>
            <button type="button" onclick="document.getElementById('modalConvertToProject').classList.add('hidden')" aria-label="Tutup modal konversi proyek" class="btn-apple-gray !p-2 rounded-full cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="formConvertToProject" action="" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="quo-conv-bl" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor B/L atau AWB <span class="text-rose-500">*</span></label>
                <input id="quo-conv-bl" type="text" name="nomor_bl_awb" required maxlength="50" placeholder="Contoh: MAEU99887766" class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
            </div>
            <div>
                <label for="quo-conv-eta" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Estimasi Kedatangan (ETA) <span class="text-rose-500">*</span></label>
                <input id="quo-conv-eta" type="date" name="eta_date" required value="{{ now()->addDays(5)->toDateString() }}" class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
            </div>
            <div>
                <label for="quo-conv-layanan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Layanan Kepabeanan</label>
                <select id="quo-conv-layanan" name="jenis_layanan" class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    <option value="IMPORT_BC20">Impor - BC 2.0 (PIB)</option>
                    <option value="EKSPORT_BC30">Ekspor - BC 3.0 (PEB)</option>
                </select>
            </div>
            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-end gap-2">
                <button type="button" onclick="document.getElementById('modalConvertToProject').classList.add('hidden')" class="btn-apple-gray cursor-pointer">Batal</button>
                <button type="submit" class="btn-apple-filled !bg-teal-600 hover:!bg-teal-700 cursor-pointer">Buka Project Shipment</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.getElementById('modalConvertToProject')?.classList.add('hidden');
    }
});
function openConvertToProjectModal(actionUrl, quotationNo) {
    var form = document.getElementById('formConvertToProject');
    var modal = document.getElementById('modalConvertToProject');
    if (!form || !modal) return;
    form.action = actionUrl;
    var label = document.getElementById('convertProjectLabel');
    if (label) label.textContent = 'Penawaran: ' + (quotationNo || '-');
    modal.classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}
</script>
@endsection
