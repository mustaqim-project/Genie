@extends('layouts.app')

@section('title', 'WhatsApp Business (WABA)')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
        activeTab: '{{ $currentTab }}',
        openBroadcastModal: false,
        openTemplateModal: false,
        editWaTpl: null,
        openTestModal: false,
        broadcastTitle: '',
        broadcastCategory: 'UTILITY',
        broadcastTarget: 'all',
        broadcastMessage: 'Halo Rekan Importir/Eksportir, berikut adalah pembaruan jadwal kapal langsung (Direct Service) rute Shanghai - Tanjung Priok dan informasi kesiapan respon dokumen kepabeanan CEISA 4.0.',
        broadcastMediaUrl: '',
        applyTemplate(body, category) {
            this.broadcastMessage = body;
            if (category) this.broadcastCategory = category;
        }
     }"
     @keydown.escape.window="openTestModal = false; openBroadcastModal = false; openTemplateModal = false; editWaTpl = null">

    <x-module-header
        title="WhatsApp Business"
        subtitle="Siaran broadcast jadwal kapal, pengumuman regulasi pabean, dan template resmi Meta."
        badge="Meta WABA"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'Commercial & CRM', 'url' => route('crm.index')],
            ['label' => 'WhatsApp Business'],
        ]"
    >
        <x-slot name="actions">
            @canany(['crm.inbox.manage', 'crm.manage'])
            <button type="button" @click="openBroadcastModal = true"
                class="btn-apple-filled !bg-emerald-600 hover:!bg-emerald-700 cursor-pointer">
                <i data-lucide="megaphone" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Kirim Siaran</span>
            </button>
            @endcanany

            <x-action-menu label="Lainnya" size="md" :width="210" title="Opsi WhatsApp Business">
                <a href="{{ route('inbox.index', ['channel' => 'whatsapp']) }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="message-square" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true"></i>
                    <span>Buka Live Chat</span>
                </a>
                @canany(['crm.inbox.manage', 'crm.manage'])
                <button type="button" role="menuitem" @click="openTestModal = true" class="action-menu-item">
                    <i data-lucide="smartphone" class="w-4 h-4 text-slate-500 dark:text-slate-400 shrink-0" aria-hidden="true"></i>
                    <span>Uji Kirim WA</span>
                </button>
                @endcanany
                @canany(['setting.view', 'setting.manage'])
                <a href="{{ route('setting.index', ['tab' => 'waba']) }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="settings" class="w-4 h-4 text-slate-500 dark:text-slate-400 shrink-0" aria-hidden="true"></i>
                    <span>Kredensial Meta WABA</span>
                </a>
                @endcanany
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <!-- UNIFIED SEAMLESS METRIC STRIP -->
    <section aria-label="Ringkasan statistik WhatsApp Business"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-4 sm:p-5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12px] font-medium text-black/55 dark:text-white/55">Meta WABA Status</span>
                    <span class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400">{{ $stats['quality_rating'] }}</span>
                </div>
                <div class="text-lg sm:text-xl font-semibold font-mono tabular-nums text-black dark:text-white mt-1 truncate">{{ $stats['phone'] }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">
                    Tier: {{ $stats['messaging_limit'] }} &middot; Online
                </div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Pesan Siaran Terkirim</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ ($stats['total_sent'] ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-black dark:text-white' }}">{{ number_format($stats['total_sent']) }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate tabular-nums">
                    {{ $stats['total_campaigns'] }} kampanye &middot; {{ $stats['success_rate'] }}% berhasil
                </div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Target Kontak Klien</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ $clients->count() > 0 ? 'text-[#0284c7] dark:text-[#0A84FF]' : 'text-black dark:text-white' }}">{{ $clients->count() }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">Klien terverifikasi</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Template Meta Resmi</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ $templates->count() > 0 ? 'text-purple-600 dark:text-purple-400' : 'text-black dark:text-white' }}">{{ $templates->count() }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">Meta Approved</div>
            </div>
        </div>
    </section>

    <!-- NAVIGATION TABS -->
    <div class="inline-flex flex-wrap items-center gap-1 p-1 bg-black/[0.05] dark:bg-white/[0.06] rounded-xl overflow-x-auto max-w-full">
        <button type="button" @click="activeTab = 'broadcasts'"
            :class="activeTab === 'broadcasts' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-semibold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium'"
            class="min-h-[44px] sm:min-h-[36px] px-4 py-2 rounded-lg text-xs transition-colors whitespace-nowrap inline-flex items-center gap-2 cursor-pointer">
            <i data-lucide="megaphone" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true"></i>
            <span>Riwayat Siaran (Broadcast)</span>
        </button>

        <button type="button" @click="activeTab = 'templates'"
            :class="activeTab === 'templates' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-semibold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium'"
            class="min-h-[44px] sm:min-h-[36px] px-4 py-2 rounded-lg text-xs transition-colors whitespace-nowrap inline-flex items-center gap-2 cursor-pointer">
            <i data-lucide="file-text" class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true"></i>
            <span>Template Pesan Resmi Meta</span>
        </button>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: RIWAYAT SIARAN (BROADCASTS)                             -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'broadcasts'" class="space-y-6">
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-5 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h2 class="font-semibold text-slate-900 dark:text-white text-[15px]">Riwayat Kampanye Siaran WhatsApp</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Daftar blast massal jadwal kapal, tarif ekspor-impor, dan pengumuman kepabeanan resmi.</p>
            </div>

            <div class="table-responsive overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
                    <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-black/55 dark:text-white/55 text-[11px] border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Judul Kampanye</th>
                            <th class="px-5 py-3 font-semibold">Kategori &amp; Target</th>
                            <th class="px-5 py-3 font-semibold">Penerima &amp; Terkirim</th>
                            <th class="px-5 py-3 font-semibold">Status</th>
                            <th class="px-5 py-3 font-semibold">Waktu Kirim</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($broadcasts as $b)
                            <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                                <td class="px-5 py-3.5">
                                    <div class="font-semibold text-slate-900 dark:text-white text-xs">{{ $b->title }}</div>
                                    <p class="text-slate-500 dark:text-slate-400 text-[11px] line-clamp-1 mt-0.5">{{ $b->message }}</p>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="font-medium text-slate-800 dark:text-slate-200">{{ $b->category }}</span>
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400 block mt-0.5">Target: {{ strtoupper($b->target_type) }}</span>
                                </td>
                                <td class="px-5 py-3.5 font-mono tabular-nums">
                                    <span class="font-semibold text-emerald-600 dark:text-emerald-400">{{ $b->total_sent }}</span> / {{ $b->total_recipients }}
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400 block">({{ $b->success_rate }}% sukses)</span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/12 text-emerald-700 dark:text-emerald-300">
                                        {{ strtoupper($b->status) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 font-mono tabular-nums text-slate-500 dark:text-slate-400 text-[11px]">
                                    {{ $b->sent_at ? $b->sent_at->format('d M Y H:i') : '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-8 text-center text-slate-500 dark:text-slate-400">Belum ada riwayat siaran broadcast. Klik "Kirim Siaran" untuk membuat kampanye pertama.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                {{ $broadcasts->links() }}
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: TEMPLATE RESMI META WABA                                -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'templates'" x-cloak class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h2 class="font-semibold text-slate-900 dark:text-white text-[15px]">Template Pesan WhatsApp Resmi (Meta Approved)</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Template notifikasi pabean dengan parameter dinamis (Nomor Aju PIB/PEB, SPPB, NPE, Kode Billing MPN).</p>
            </div>
            @canany(['crm.inbox.manage', 'crm.manage'])
            <button type="button" @click="openTemplateModal = true"
                class="btn-apple-filled !bg-purple-600 hover:!bg-purple-700 cursor-pointer shrink-0">
                <i data-lucide="plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Daftarkan Template Baru</span>
            </button>
            @endcanany
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @forelse($templates as $tmpl)
                <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="px-2 py-0.5 rounded text-[11px] font-mono font-semibold bg-purple-500/12 text-purple-700 dark:text-purple-300">
                                {{ $tmpl->category ?: 'UTILITY' }}
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 inline-flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                <span>{{ $tmpl->meta_status ?: 'APPROVED' }}</span>
                            </span>
                        </div>
                        <h3 class="font-semibold text-slate-900 dark:text-white text-xs mb-1 font-mono">{{ $tmpl->name }}</h3>
                        <div class="text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-2">{{ $tmpl->header_text }}</div>

                        <div class="p-3.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/25 border border-emerald-200/60 dark:border-emerald-800/40 text-slate-800 dark:text-slate-200 text-[11px] leading-relaxed whitespace-pre-line">
                            {{ $tmpl->body }}
                            @if($tmpl->footer_text)
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-2 border-t border-emerald-200/50 dark:border-emerald-800/40 pt-1 font-mono">
                                    {{ $tmpl->footer_text }}
                                </div>
                            @endif
                        </div>

                        @if(!empty($tmpl->buttons))
                            <div class="mt-2 space-y-1">
                                @foreach($tmpl->buttons as $btn)
                                    <div class="p-1.5 rounded-lg bg-black/[0.02] dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/[0.08] text-center text-[11px] font-semibold text-[#0284c7] dark:text-[#0A84FF]">
                                        {{ $btn['text'] ?? 'Aksi' }}
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="mt-4 pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                        <span>Bahasa: {{ strtoupper($tmpl->language) }}</span>
                        @canany(['crm.inbox.manage', 'crm.manage'])
                        <x-action-menu :width="175" title="Opsi Template">
                            <button type="button" role="menuitem" @click="editWaTpl = {{ \Illuminate\Support\Js::from(['id'=>$tmpl->id,'name'=>$tmpl->name,'category'=>$tmpl->category ?: 'UTILITY','header_text'=>$tmpl->header_text ?? '','body'=>$tmpl->body,'footer_text'=>$tmpl->footer_text ?? '']) }}" class="action-menu-item">
                                <i data-lucide="edit-3" class="w-3.5 h-3.5 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                                <span>Edit Template</span>
                            </button>
                            <form action="{{ route('whatsapp.templates.destroy', $tmpl->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus template WA {{ $tmpl->name }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                @csrf @method('DELETE')
                                <button type="submit" role="menuitem" class="action-menu-item action-menu-item-danger">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                    <span>Hapus Template</span>
                                </button>
                            </form>
                        </x-action-menu>
                        @endcanany
                    </div>
                </div>
            @empty
                <div class="col-span-full p-12 text-center text-slate-500 dark:text-slate-400 text-xs bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08]">
                    Belum ada template terdaftar. Klik "Daftarkan Template Baru" untuk menambahkan template resmi.
                </div>
            @endforelse
        </div>
    </div>

    <!-- MODAL: UJI KIRIM PESAN -->
    <div x-show="openTestModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="wa-test-modal-title">
        <div @click="openTestModal = false" class="fixed inset-0 bg-black/55"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] p-5 sm:p-6 shadow-2xl border border-black/10 dark:border-white/10 space-y-4 pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 id="wa-test-modal-title" class="font-bold text-slate-900 dark:text-white text-sm">Uji Kirim Pesan WhatsApp Resmi</h3>
                <button type="button" @click="openTestModal = false" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] rounded-lg flex items-center justify-center text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Uji WA">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('whatsapp.test') }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label for="wa-test-phone" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor WhatsApp Tujuan (Format: 08xx / 628xx)</label>
                    <input id="wa-test-phone" type="text" name="test_phone" required placeholder="Contoh: 081234567890"
                        class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono focus:ring-2 focus:ring-emerald-500">
                </div>

                <div>
                    <label for="wa-test-msg" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pesan Uji Coba</label>
                    <textarea id="wa-test-msg" name="test_message" rows="3" required
                        class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500">Halo, ini adalah pesan uji coba resmi dari sistem ERP PT Agung Trans Logistics via Meta WABA Cloud API.</textarea>
                </div>

                <div class="pt-2 flex justify-end space-x-2">
                    <button type="button" @click="openTestModal = false" class="btn-apple-gray cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled !bg-emerald-600 hover:!bg-emerald-700 cursor-pointer">Kirim Sekarang</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: BUAT SIARAN MASSAL -->
    <div x-show="openBroadcastModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="wa-broadcast-modal-title">
        <div @click="openBroadcastModal = false" class="fixed inset-0 bg-black/55"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-xl bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-3xl p-5 sm:p-8 shadow-2xl border border-black/10 dark:border-white/10 space-y-6 my-0 pb-24 sm:pb-8">
            <div class="flex items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 rounded-2xl bg-emerald-600 text-white flex items-center justify-center shrink-0">
                        <i data-lucide="message-circle" class="w-5 h-5" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 id="wa-broadcast-modal-title" class="text-base sm:text-lg font-bold text-slate-900 dark:text-white">Buat Kampanye Siaran WhatsApp</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Kirim jadwal pelayaran, tarif kontainer, atau surat edaran pabean resmi ke database importir &amp; eksportir.</p>
                    </div>
                </div>
                <button type="button" @click="openBroadcastModal = false" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] rounded-lg flex items-center justify-center text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Broadcast">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('whatsapp.broadcasts.store') }}" method="POST" class="space-y-6">
                @csrf
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <!-- LEFT COLUMN: CONTROLS (Col-span 7) -->
                    <div class="lg:col-span-7 space-y-4">
                        <div>
                            <label for="wa-bc-title" class="block font-semibold text-slate-700 dark:text-slate-300 text-xs mb-1">Judul Kampanye Siaran <span class="text-rose-500">*</span></label>
                            <input id="wa-bc-title" type="text" name="title" required x-model="broadcastTitle" placeholder="Contoh: Update Sailing Schedule Rute Shanghai Week 44"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="wa-bc-cat" class="block font-semibold text-slate-700 dark:text-slate-300 text-xs mb-1">Kategori Meta</label>
                                <select id="wa-bc-cat" name="category" x-model="broadcastCategory" class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 text-xs focus:ring-2 focus:ring-emerald-500 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                                    <option value="UTILITY">UTILITY (Jadwal &amp; Pabean)</option>
                                    <option value="MARKETING">MARKETING (Promosi &amp; Tarif)</option>
                                    <option value="ANNOUNCEMENT">ANNOUNCEMENT (Edaran)</option>
                                </select>
                            </div>

                            <div>
                                <label for="wa-bc-target" class="block font-semibold text-slate-700 dark:text-slate-300 text-xs mb-1">Target Segmen Klien</label>
                                <select id="wa-bc-target" name="target_type" x-model="broadcastTarget" class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 text-xs focus:ring-2 focus:ring-emerald-500 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                                    <option value="all">Semua Klien Terdaftar ({{ $clients->count() }})</option>
                                    <option value="importers">Klien Importir Saja</option>
                                    <option value="exporters">Klien Eksportir Saja</option>
                                </select>
                            </div>
                        </div>

                        @if($templates->isNotEmpty())
                            <div>
                                <span class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Gunakan Template Resmi Meta:</span>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($templates->take(4) as $t)
                                        <button type="button"
                                            @click="applyTemplate(@js($t->body), '{{ $t->category }}')"
                                            class="px-2.5 py-1 rounded-lg bg-emerald-500/12 hover:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 text-[11px] font-mono font-semibold border border-emerald-500/20 transition-colors cursor-pointer">
                                            + {{ $t->name }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div>
                            <label for="wa-bc-msg" class="block font-semibold text-slate-700 dark:text-slate-300 text-xs mb-1">Isi Pesan WhatsApp WABA <span class="text-rose-500">*</span></label>
                            <textarea id="wa-bc-msg" name="message" rows="5" required x-model="broadcastMessage"
                                placeholder="Tuliskan isi pesan siaran resmi..."
                                class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs leading-relaxed focus:ring-2 focus:ring-emerald-500 focus:outline-none"></textarea>
                        </div>

                        <div>
                            <label for="wa-bc-media" class="block font-semibold text-slate-700 dark:text-slate-300 text-xs mb-1">Lampiran Media / Dokumen (URL Opsional)</label>
                            <input id="wa-bc-media" type="url" name="media_url" x-model="broadcastMediaUrl" placeholder="https://..."
                                class="w-full px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-emerald-500">
                        </div>
                    </div>

                    <!-- RIGHT COLUMN: LIVE WHATSAPP BUBBLE PREVIEW (Col-span 5) -->
                    <div class="lg:col-span-5 bg-[#EFEAE2] dark:bg-white/[0.04] p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-3 sticky top-2">
                        <div class="flex items-center justify-between text-xs font-semibold text-slate-700 dark:text-slate-200">
                            <span>Pratinjau Pesan WhatsApp</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">Live Bubble</span>
                        </div>

                        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl rounded-tr-none p-3.5 border border-black/5 dark:border-white/10 text-xs text-slate-800 dark:text-slate-200 space-y-2">
                            <div class="flex items-center space-x-1.5 pb-2 border-b border-black/[0.06] dark:border-white/[0.08] text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">
                                <i data-lucide="badge-check" class="w-3.5 h-3.5 text-emerald-500 shrink-0" aria-hidden="true"></i>
                                <span>PT AGUNG TRANS LOGISTICS</span>
                            </div>

                            <div x-show="broadcastMediaUrl" class="rounded-xl overflow-hidden max-h-36 bg-slate-100 dark:bg-black/30">
                                <img :src="broadcastMediaUrl" alt="Media Attachment" class="w-full h-36 object-cover">
                            </div>

                            <p class="whitespace-pre-line leading-relaxed text-[11px]" x-text="broadcastMessage"></p>

                            <div class="flex items-center justify-end space-x-1 text-[11px] text-slate-400 font-mono pt-1">
                                <span>{{ now()->format('H:i') }}</span>
                                <i data-lucide="check-check" class="w-3.5 h-3.5 text-sky-500" aria-hidden="true"></i>
                            </div>
                        </div>

                        <div class="p-3 bg-white dark:bg-[#1C1C1E] rounded-xl border border-black/[0.06] dark:border-white/[0.08] text-center">
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 font-medium">Estimasi Penerima Siaran</div>
                            <div class="text-sm font-semibold text-emerald-700 dark:text-emerald-400 font-mono tabular-nums mt-0.5">
                                {{ $clients->count() }} Kontak Importir/Eksportir Terdaftar
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-end space-x-3">
                    <button type="button" @click="openBroadcastModal = false" class="btn-apple-gray cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="btn-apple-filled !bg-emerald-600 hover:!bg-emerald-700 cursor-pointer">
                        <span>Luncurkan Siaran Sekarang</span>
                        <i data-lucide="arrow-right" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: DAFTARKAN TEMPLATE BARU -->
    <div x-show="openTemplateModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="wa-tpl-modal-title">
        <div @click="openTemplateModal = false" class="fixed inset-0 bg-black/55"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] p-5 sm:p-6 shadow-2xl border border-black/10 dark:border-white/10 space-y-4 pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 id="wa-tpl-modal-title" class="font-bold text-slate-900 dark:text-white text-sm">Daftarkan Template Pesan Meta Baru</h3>
                <button type="button" @click="openTemplateModal = false" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] rounded-lg flex items-center justify-center text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Template">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('whatsapp.templates.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label for="wa-tpl-name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Template (Huruf kecil &amp; underscore)</label>
                    <input id="wa-tpl-name" type="text" name="name" required placeholder="contoh: sppb_fast_track_notice"
                        class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono focus:ring-2 focus:ring-purple-500">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="wa-tpl-cat" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori Meta</label>
                        <select id="wa-tpl-cat" name="category" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-purple-500">
                            <option value="UTILITY">UTILITY (Pemberitahuan Pabean)</option>
                            <option value="MARKETING">MARKETING (Promosi &amp; Penawaran)</option>
                            <option value="AUTHENTICATION">AUTHENTICATION (OTP &amp; Keamanan)</option>
                        </select>
                    </div>

                    <div>
                        <label for="wa-tpl-header" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Header Pesan (Opsional)</label>
                        <input id="wa-tpl-header" type="text" name="header_text" placeholder="Contoh: Surat Jalan Terbit"
                            class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-purple-500">
                    </div>
                </div>

                <div>
                    <label for="wa-tpl-body" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Isi Body Pesan (Gunakan @{{1}}, @{{2}} untuk variabel)</label>
                    <textarea id="wa-tpl-body" name="body" rows="4" required placeholder="Halo @{{1}}, shipment Anda dengan No Aju @{{2}} telah..."
                        class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-purple-500"></textarea>
                </div>

                <div>
                    <label for="wa-tpl-footer" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Footer Teks</label>
                    <input id="wa-tpl-footer" type="text" name="footer_text" value="PT Agung Trans Logistics"
                        class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:ring-2 focus:ring-purple-500">
                </div>

                <div class="pt-2 flex justify-end space-x-2">
                    <button type="button" @click="openTemplateModal = false" class="btn-apple-gray cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled !bg-purple-600 hover:!bg-purple-700 cursor-pointer">Daftarkan Template</button>
                </div>
            </form>
        </div>
    </div>

    <template x-if="editWaTpl">
        <div class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="wa-edit-tpl-title">
            <div class="fixed inset-0 bg-black/55" @click="editWaTpl = null"></div>
            <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-3 text-xs shadow-2xl">
                <div class="flex items-center justify-between">
                    <h3 id="wa-edit-tpl-title" class="text-sm font-semibold text-slate-900 dark:text-white">Edit Template WhatsApp</h3>
                    <button type="button" @click="editWaTpl = null" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] flex items-center justify-center rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Edit Template">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
                <form :action="'/whatsapp/templates/' + editWaTpl.id" method="POST" class="space-y-3">@csrf @method('PUT')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label for="wa-edit-name" class="sr-only">Nama Template</label>
                            <input id="wa-edit-name" type="text" name="name" x-model="editWaTpl.name" required class="input-apple !h-9 !text-xs font-mono w-full">
                        </div>
                        <div>
                            <label for="wa-edit-cat" class="sr-only">Kategori</label>
                            <select id="wa-edit-cat" name="category" x-model="editWaTpl.category" class="input-apple !h-9 !text-xs w-full">
                                <option value="UTILITY">UTILITY</option>
                                <option value="MARKETING">MARKETING</option>
                                <option value="AUTHENTICATION">AUTHENTICATION</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="wa-edit-header" class="sr-only">Header</label>
                        <input id="wa-edit-header" type="text" name="header_text" x-model="editWaTpl.header_text" placeholder="Header" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label for="wa-edit-body" class="sr-only">Isi Pesan</label>
                        <textarea id="wa-edit-body" name="body" rows="4" x-model="editWaTpl.body" required class="input-apple !py-1.5 !text-xs w-full"></textarea>
                    </div>
                    <div>
                        <label for="wa-edit-footer" class="sr-only">Footer</label>
                        <input id="wa-edit-footer" type="text" name="footer_text" x-model="editWaTpl.footer_text" placeholder="Footer" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div class="flex justify-end gap-2"><button type="button" @click="editWaTpl = null" class="btn-apple-gray cursor-pointer">Batal</button><button type="submit" class="btn-apple-filled cursor-pointer">Simpan Template</button></div>
                </form>
            </div>
        </div>
    </template>

</div>
@endsection
