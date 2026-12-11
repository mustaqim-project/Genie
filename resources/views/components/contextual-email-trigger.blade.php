@props([
    'accountCode',
    'linkedModule' => null,
    'linkableType' => '',
    'linkableId' => '',
    'to' => '',
    'subject' => '',
    'body' => '',
    'label' => 'Email Center',
    'compact' => false,
])

@php
    $moduleCode = $linkedModule ?: $accountCode;
    $inboxUrl = route('email-center.index', ['account' => $accountCode, 'folder' => 'inbox']);
    $composeUrl = route('email-center.index', array_filter([
        'account' => $accountCode,
        'compose' => 1,
        'linked_module' => $moduleCode,
        'linkable_type' => $linkableType,
        'linkable_id' => $linkableId,
        'to' => $to,
        'subject' => $subject,
        'body' => $body,
    ], fn ($v) => $v !== null && $v !== ''));
    $unreadInboxCount = 0;
    try {
        $accId = \App\Models\EmailAccount::where('code', strtolower((string) $accountCode))->value('id');
        if ($accId) {
            $unreadInboxCount = \App\Models\EmailMessage::where('email_account_id', $accId)
                ->where('folder', 'inbox')
                ->where('is_read', false)
                ->count();
        }
    } catch (\Throwable) {
        $unreadInboxCount = 0;
    }
@endphp

<div x-data="{
        openHistory: false,
        loading: false,
        items: [],
        async loadHistory() {
            this.openHistory = true;
            this.loading = true;
            try {
                const ds = this.$el.dataset;
                const params = new URLSearchParams({
                    account_code: ds.accountCode || '',
                    linked_module: ds.linkedModule || '',
                    linkable_id: ds.linkableId || '',
                });
                const res = await fetch('/email-center/thread-history?' + params.toString(), {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await res.json();
                this.items = data.emails || [];
            } catch (e) {
                this.items = [];
            } finally {
                this.loading = false;
            }
        }
    }"
    data-account-code="{{ $accountCode }}"
    data-linked-module="{{ $moduleCode }}"
    data-linkable-id="{{ $linkableId }}"
    class="inline-flex items-center gap-1.5">
    <a href="{{ $inboxUrl }}"
       class="{{ $compact ? 'btn-apple-gray !h-7 !px-2.5 !text-[11px]' : 'btn-apple-gray !h-9 !px-3.5 !text-xs' }}"
       title="Buka Kotak Masuk Webmail {{ strtoupper($accountCode) }}">
        <i data-lucide="inbox" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400"></i>
        <span>{{ $label }}</span>
        @if($unreadInboxCount > 0)
            <span class="ml-0.5 px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-mono font-bold leading-none">{{ $unreadInboxCount }}</span>
        @endif
    </a>

    <a href="{{ $composeUrl }}"
       class="{{ $compact ? 'btn-apple-gray !h-7 !px-2 !text-[11px]' : 'btn-apple-gray !h-9 !px-2.5 !text-xs' }}"
       title="Tulis Email Baru via Webmail {{ strtoupper($accountCode) }}">
        <i data-lucide="pen-square" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400"></i>
        <span class="hidden sm:inline">Tulis</span>
    </a>

    <button type="button" @click="loadHistory()"
            class="{{ $compact ? 'btn-apple-gray !h-7 !px-2 !text-[11px]' : 'btn-apple-gray !h-9 !px-2.5 !text-xs' }}"
            title="Lihat Riwayat Thread Email {{ strtoupper($accountCode) }}">
        <i data-lucide="history" class="w-3.5 h-3.5"></i>
    </button>

    <!-- Thread History Drawer / Modal -->
    <div x-show="openHistory" x-cloak class="fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6 text-left">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" @click="openHistory = false"></div>
        <div class="relative z-10 w-full max-w-7xl bg-white dark:bg-[#1C1C1E] rounded-2xl sm:rounded-3xl border border-black/10 dark:border-white/10 shadow-2xl p-5 max-h-[92vh] overflow-y-auto space-y-3">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Riwayat Email ({{ strtoupper($accountCode) }})</h3>
                    <p class="text-[11px] text-slate-500">Korespondensi tercatat di Email Center</p>
                </div>
                <button type="button" @click="openHistory = false" class="btn-apple-gray !p-1.5 rounded-full">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <div x-show="loading" class="py-6 text-center text-xs text-slate-400">Memuat riwayat email...</div>

            <template x-if="!loading && items.length === 0">
                <div class="py-6 text-center text-xs text-slate-400">Belum ada riwayat email tercatat untuk konteks ini.</div>
            </template>

            <div x-show="!loading && items.length > 0" class="space-y-2">
                <template x-for="item in items" :key="item.id">
                    <a :href="'/email-center?account=' + (item.account?.code || $el.closest('[data-account-code]').dataset.accountCode) + '&message=' + item.id"
                       class="block p-3 rounded-xl border border-black/[0.06] dark:border-white/[0.08] hover:border-sky-600 dark:hover:border-sky-400 transition-colors">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-bold text-slate-900 dark:text-white" x-text="item.subject || '(Tanpa Subjek)'"></span>
                            <span class="px-1.5 py-0.5 rounded text-[11px] font-bold uppercase bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300" x-text="item.status"></span>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1 truncate" x-text="item.snippet || item.from_address"></div>
                    </a>
                </template>
            </div>

            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
                <a href="{{ $composeUrl }}" class="btn-apple-filled !h-8 !px-3.5 !text-xs">
                    <i data-lucide="pen-square" class="w-3.5 h-3.5"></i> Tulis Email Kontekstual
                </a>
                <button type="button" @click="openHistory = false" class="btn-apple-gray !h-8 !px-3 !text-xs">Tutup</button>
            </div>
        </div>
    </div>
</div>
