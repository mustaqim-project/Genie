@extends('layouts.app')

@section('title', 'Omnichannel Inbox')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="{
    channelFilter: @js($channelFilter),
    statusFilter: @js($statusFilter),
    selectedType: 'wa',
    selectedWaId: @js((string) ($waConversations->first()?->id ?? '')),
    selectedSocialId: @js((string) ($socialInteractions->first()?->id ?? ''))
}">

    <!-- 1. HEADER -->
    <x-module-header
        title="Omnichannel Inbox"
        subtitle="Satu pintu respon komunikasi pelanggan: chat WhatsApp Business (WABA) dan pesan atau komentar media sosial resmi."
        badge="Live Omnichannel"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'CRM & Pemasaran', 'url' => route('crm.index')],
            ['label' => 'Omnichannel Inbox'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('email-center.index') }}" class="btn-apple-gray min-h-[44px] sm:min-h-[38px]">
                <i data-lucide="mail" class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true"></i>
                <span>Email Center</span>
            </a>
            <a href="{{ route('whatsapp.index') }}" class="btn-apple-filled !bg-emerald-600 hover:!bg-emerald-700 min-h-[44px] sm:min-h-[38px]">
                <i data-lucide="megaphone" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>WhatsApp Gateway</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- 2. CHANNEL & STATUS FILTERS -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-1.5 bg-black/[0.04] dark:bg-white/[0.06] rounded-2xl">
        <!-- Platform Filter Pills -->
        <div class="flex items-center space-x-1 overflow-x-auto no-scrollbar">
            <a href="{{ route('inbox.index', ['channel' => 'all', 'status' => $statusFilter]) }}"
                class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-colors whitespace-nowrap {{ $channelFilter === 'all' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white' }}">
                Semua Kanal ({{ $stats['total_inbox'] }})
            </a>
            <a href="{{ route('inbox.index', ['channel' => 'whatsapp', 'status' => $statusFilter]) }}"
                class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-colors whitespace-nowrap {{ $channelFilter === 'whatsapp' ? 'bg-emerald-600 text-white font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white' }}">
                WhatsApp WABA ({{ $stats['active_wa_chats'] }})
            </a>
            <a href="{{ route('inbox.index', ['channel' => 'linkedin', 'status' => $statusFilter]) }}"
                class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-colors whitespace-nowrap {{ $channelFilter === 'linkedin' ? 'bg-blue-600 text-white font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white' }}">
                LinkedIn
            </a>
            <a href="{{ route('inbox.index', ['channel' => 'instagram', 'status' => $statusFilter]) }}"
                class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-colors whitespace-nowrap {{ $channelFilter === 'instagram' ? 'bg-pink-600 text-white font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white' }}">
                Instagram
            </a>
            <a href="{{ route('inbox.index', ['channel' => 'facebook', 'status' => $statusFilter]) }}"
                class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-colors whitespace-nowrap {{ $channelFilter === 'facebook' ? 'bg-indigo-600 text-white font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white' }}">
                Facebook
            </a>
        </div>

        <!-- Status Filter Pills -->
        <div class="flex items-center space-x-1 self-end sm:self-auto">
            <a href="{{ route('inbox.index', ['channel' => $channelFilter, 'status' => 'all']) }}"
                class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3 py-1 rounded-xl text-xs font-medium {{ $statusFilter === 'all' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white' }}">
                Semua Status
            </a>
            <a href="{{ route('inbox.index', ['channel' => $channelFilter, 'status' => 'unread']) }}"
                class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3 py-1 rounded-xl text-xs font-medium {{ $statusFilter === 'unread' ? 'bg-rose-600 text-white font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white' }}">
                Perlu Dibalas ({{ $stats['unread_social'] }})
            </a>
        </div>
    </div>

    <!-- 3. DUAL-COLUMN INBOX STREAM -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 min-h-[600px]">
        <!-- Col Kiri: Master List (Chat WhatsApp & Interaksi Medsos) -->
        <div class="lg:col-span-5 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] flex flex-col overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
                <span class="text-xs font-bold tracking-normal text-slate-500 dark:text-slate-400">Daftar Percakapan &amp; Interaksi</span>
                <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 tabular-nums">{{ $stats['total_inbox'] }} Percakapan Masuk</span>
            </div>

            <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] overflow-y-auto flex-1 max-h-[560px]">
                <!-- Stream WhatsApp Conversations -->
                @if($channelFilter === 'all' || $channelFilter === 'whatsapp')
                    @foreach($waConversations as $conv)
                        <button type="button" @click="selectedType = 'wa'; selectedWaId = '{{ $conv->id }}'"
                            :class="selectedType === 'wa' && selectedWaId === '{{ $conv->id }}' ? 'bg-emerald-50/70 dark:bg-emerald-950/30 border-l-4 border-emerald-500' : 'hover:bg-slate-50 dark:hover:bg-white/[0.03]'"
                            class="w-full min-h-[44px] p-4 text-left transition-colors flex items-start space-x-3 cursor-pointer">
                            <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white font-bold flex items-center justify-center text-xs shrink-0">
                                WA
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-slate-900 dark:text-white text-xs truncate">{{ $conv->contact?->name }}</span>
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums shrink-0">{{ $conv->last_message_at ? $conv->last_message_at->diffForHumans(null, true) : '-' }}</span>
                                </div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5">
                                    {{ $conv->messages->last()?->body ?: 'Percakapan baru' }}
                                </p>
                                <div class="flex items-center gap-2 mt-1.5 text-[11px]">
                                    <span class="font-semibold text-emerald-700 dark:text-emerald-400">WhatsApp WABA</span>
                                    <span class="text-slate-300 dark:text-slate-600">&bull;</span>
                                    <span class="text-slate-500 dark:text-slate-400 font-mono">{{ $conv->contact?->client?->code ?: 'KLIEN' }}</span>
                                </div>
                            </div>
                        </button>
                    @endforeach
                @endif

                <!-- Stream Social Media Interactions -->
                @if($channelFilter !== 'whatsapp')
                    @foreach($socialInteractions as $item)
                        <button type="button" @click="selectedType = 'social'; selectedSocialId = '{{ $item->id }}'"
                            :class="selectedType === 'social' && selectedSocialId === '{{ $item->id }}' ? 'bg-blue-50/70 dark:bg-sky-950/30 border-l-4 border-blue-500' : 'hover:bg-slate-50 dark:hover:bg-white/[0.03]'"
                            class="w-full min-h-[44px] p-4 text-left transition-colors flex items-start space-x-3 cursor-pointer">
                            <div class="w-10 h-10 rounded-xl text-white font-bold flex items-center justify-center text-xs shrink-0
                                {{ $item->platform === 'linkedin' ? 'bg-blue-600' : '' }}
                                {{ $item->platform === 'instagram' ? 'bg-pink-600' : '' }}
                                {{ $item->platform === 'facebook' ? 'bg-indigo-600' : '' }}
                                {{ $item->platform === 'tiktok' ? 'bg-slate-800' : '' }}">
                                {{ strtoupper(substr($item->platform, 0, 2)) }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-slate-900 dark:text-white text-xs truncate">{{ $item->from_name }}</span>
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums shrink-0">{{ $item->created_time ? $item->created_time->diffForHumans(null, true) : '-' }}</span>
                                </div>
                                <p class="text-[11px] text-slate-600 dark:text-slate-300 truncate mt-0.5">"{{ $item->message }}"</p>
                                <div class="flex items-center gap-2 mt-1.5 text-[11px]">
                                    <span class="font-semibold uppercase {{ $item->platform === 'linkedin' ? 'text-blue-700 dark:text-blue-400' : 'text-pink-700 dark:text-pink-400' }}">
                                        {{ $item->platform }} / {{ strtoupper($item->type) }}
                                    </span>
                                    @if($item->status === 'unread')
                                        <span class="inline-flex items-center gap-1 text-rose-600 dark:text-rose-400 font-semibold">
                                            <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                                            <span>Belum dibalas</span>
                                        </span>
                                    @else
                                        <span class="text-emerald-600 dark:text-emerald-400 font-medium">Sudah dibalas</span>
                                    @endif
                                </div>
                            </div>
                        </button>
                    @endforeach
                @endif
            </div>
        </div>

        <!-- Col Kanan: Detail Percakapan & Respon Langsung -->
        <div class="lg:col-span-7 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] flex flex-col overflow-hidden">
            <!-- Mode 1: WhatsApp Conversation Active -->
            <div x-show="selectedType === 'wa'" class="flex-1 flex flex-col h-full">
                @php
                    $activeConv = $waConversations->first();
                @endphp
                <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] bg-slate-50/50 dark:bg-white/[0.02] flex items-center justify-between gap-3">
                    <div class="flex items-center space-x-3 min-w-0">
                        <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold text-sm shrink-0">
                            WA
                        </div>
                        <div class="min-w-0">
                            <div class="font-bold text-slate-900 dark:text-white text-sm truncate">{{ $activeConv?->contact?->name ?: 'Klien WhatsApp' }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">No: {{ $activeConv?->contact?->phone ?: '-' }} &bull; Sesi Meta WABA Aktif</div>
                        </div>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 shrink-0">WhatsApp Resmi</span>
                </div>

                <div class="p-5 flex-1 overflow-y-auto space-y-3.5 bg-slate-50/30 dark:bg-black/20 max-h-[440px]">
                    @if($activeConv && $activeConv->messages->isNotEmpty())
                        @foreach($activeConv->messages as $msg)
                            @if($msg->direction === 'INBOUND')
                                <div class="flex items-start space-x-2.5 max-w-[80%]">
                                    <div class="w-7 h-7 rounded-full bg-slate-200 dark:bg-white/15 text-slate-700 dark:text-slate-200 font-bold text-[11px] flex items-center justify-center shrink-0">
                                        KL
                                    </div>
                                    <div class="p-3.5 rounded-2xl rounded-tl-sm bg-white dark:bg-[#2C2C2E] border border-black/[0.06] dark:border-white/[0.08] text-xs text-slate-800 dark:text-slate-100">
                                        <p class="whitespace-pre-line leading-relaxed">{{ $msg->body }}</p>
                                        <span class="text-[11px] text-slate-400 dark:text-slate-500 font-mono tabular-nums mt-1.5 block text-right">
                                            {{ $msg->created_at ? $msg->created_at->format('H:i') : '' }}
                                        </span>
                                    </div>
                                </div>
                            @else
                                <div class="flex items-start space-x-2.5 max-w-[80%] ml-auto justify-end">
                                    <div class="p-3.5 rounded-2xl rounded-tr-sm bg-emerald-600 text-white text-xs">
                                        <p class="whitespace-pre-line leading-relaxed">{{ $msg->body }}</p>
                                        <div class="flex items-center justify-end space-x-1 mt-1.5 text-[11px] text-emerald-100 font-mono tabular-nums">
                                            <span>{{ $msg->created_at ? $msg->created_at->format('H:i') : '' }}</span>
                                            <i data-lucide="check-check" class="w-3.5 h-3.5 text-white" aria-hidden="true"></i>
                                        </div>
                                    </div>
                                    <div class="w-7 h-7 rounded-full bg-emerald-700 text-white font-bold text-[11px] flex items-center justify-center shrink-0">
                                        AG
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    @else
                        <div class="py-12 text-center text-xs text-slate-500 dark:text-slate-400">
                            Belum ada pesan WhatsApp pada percakapan terpilih.
                        </div>
                    @endif
                </div>

                <!-- Input Balasan WhatsApp -->
                @canany(['crm.inbox.manage', 'crm.manage'])
                <div class="p-3.5 border-t border-black/[0.06] dark:border-white/[0.08] bg-white dark:bg-[#1C1C1E]">
                    <form action="{{ route('inbox.whatsapp.send') }}" method="POST" class="flex items-center space-x-2">
                        @csrf
                        <input type="hidden" name="conversation_id" :value="selectedWaId">
                        <input type="text" name="message" aria-label="Ketik balasan resmi WhatsApp perusahaan" required placeholder="Ketik balasan resmi WhatsApp perusahaan..."
                            class="flex-1 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <button type="submit"
                            class="min-h-[44px] sm:min-h-[40px] px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl transition-colors flex items-center space-x-1.5 shrink-0 cursor-pointer">
                            <span>Kirim</span>
                            <i data-lucide="send" class="w-3.5 h-3.5" aria-hidden="true"></i>
                        </button>
                    </form>
                </div>
                @endcanany
            </div>

            <!-- Mode 2: Social Media Interaction Active -->
            <div x-show="selectedType === 'social'" class="flex-1 p-6 flex flex-col justify-between">
                @php
                    $firstSocial = $socialInteractions->first();
                @endphp
                @if($firstSocial)
                    <div class="space-y-4">
                        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                            <div>
                                <span class="text-[11px] font-bold uppercase
                                    {{ $firstSocial->platform === 'linkedin' ? 'text-blue-700 dark:text-blue-400' : 'text-pink-700 dark:text-pink-400' }}">
                                    {{ $firstSocial->platform }} / {{ strtoupper($firstSocial->type) }}
                                </span>
                                <h3 class="font-bold text-slate-900 dark:text-white text-base mt-1">{{ $firstSocial->from_name }}</h3>
                                <div class="text-xs text-slate-500 dark:text-slate-400">{{ $firstSocial->from_handle }}</div>
                            </div>
                            <span class="text-xs text-slate-500 dark:text-slate-400 font-mono tabular-nums">{{ $firstSocial->created_time ? $firstSocial->created_time->format('d M Y H:i') : '-' }}</span>
                        </div>

                        <div class="p-4 rounded-2xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/[0.08] text-xs text-slate-800 dark:text-slate-200 leading-relaxed">
                            <span class="text-[11px] font-bold tracking-normal text-slate-500 dark:text-slate-400 block mb-1">Pertanyaan / Pesan Masuk:</span>
                            "{{ $firstSocial->message }}"
                        </div>

                        @if($firstSocial->reply_message)
                            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/50 text-xs text-emerald-900 dark:text-emerald-200 leading-relaxed">
                                <span class="text-[11px] font-bold tracking-normal text-emerald-600 dark:text-emerald-400 block mb-1">Tanggapan Resmi yang Terkirim:</span>
                                {{ $firstSocial->reply_message }}
                            </div>
                        @endif
                    </div>

                    @canany(['crm.inbox.manage', 'crm.manage'])
                    <form action="{{ route('inbox.social.reply', $firstSocial->id) }}" method="POST" class="pt-4 border-t border-black/[0.06] dark:border-white/[0.08] space-y-3">
                        @csrf
                        <label for="social_reply_message" class="block text-xs font-bold text-slate-800 dark:text-slate-200">Tulis Balasan Langsung ke {{ ucfirst($firstSocial->platform) }}</label>
                        <div class="flex items-center space-x-2">
                            <input id="social_reply_message" type="text" name="reply_message" required placeholder="Tuliskan respon resmi yang ramah dan profesional..."
                                class="flex-1 min-h-[44px] sm:min-h-[40px] px-4 py-2 text-xs rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <button type="submit"
                                class="min-h-[44px] sm:min-h-[40px] px-5 py-2 bg-[#0284c7] hover:bg-[#0369a1] text-white font-bold text-xs rounded-xl transition-colors shrink-0 cursor-pointer">
                                Kirim Balasan
                            </button>
                        </div>
                    </form>
                    @endcanany
                @else
                    <div class="p-12 text-center text-slate-500 dark:text-slate-400 text-xs">
                        Pilih interaksi di kolom kiri untuk meninjau dan membalas.
                    </div>
                @endif
            </div>
        </div>
    </div>

</div>
@endsection
