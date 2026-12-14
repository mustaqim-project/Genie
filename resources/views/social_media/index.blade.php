@extends('layouts.app')

@section('title', 'Social Media Hub - ' . (\App\Models\SystemSetting::get('company_profile')['brand_name'] ?? 'GENIE ERP'))

@section('content')
<script>
window.socialComposerManager = function socialComposerManager() {
    return {
        openComposerModal: false,
        selectedAccounts: [
            @foreach($accounts as $acc)
                '{{ $acc->id }}',
            @endforeach
        ],
        allAccountIds: [
            @foreach($accounts as $acc)
                '{{ $acc->id }}',
            @endforeach
        ],
        selectedFormat: 'photo',
        aspectRatio: '4:5',
        mediaFitMode: 'cover',
        previewPlatform: 'linkedin',
        captionText: '🚢 Update Jadwal Kapal Langsung (Direct Service) Pelayaran Shanghai - Tanjung Priok.\n\nTersedia space kontainer FCL 20ft & 40ft HC dengan transit time 7 hari. Hubungi tim kepabeanan dan freight forwarder kami untuk booking slot minggu ini!\n\n#CustomsClearance #FreightForwarding #BeaCukai #EksporImpor #Logistics',
        isScheduled: false,
        scheduledAt: '',
        isDragging: false,
        filePreviewUrl: null,
        fileName: '',
        fileSize: '',
        fileType: 'image',

        get currentPlatformLimit() {
            const limits = {
                linkedin: 3000,
                instagram: 2200,
                facebook: 5000,
                tiktok: 2200
            };
            return limits[this.previewPlatform] || 3000;
        },

        get isCaptionExceeded() {
            return this.captionText.length > this.currentPlatformLimit;
        },

        toggleSelectAll() {
            if (this.selectedAccounts.length === this.allAccountIds.length) {
                this.selectedAccounts = [];
            } else {
                this.selectedAccounts = [...this.allAccountIds];
            }
        },

        addHashtag(tag) {
            if (!this.captionText.includes(tag)) {
                this.captionText = this.captionText.trim() + ' ' + tag;
            }
        },

        handleFileSelect(event) {
            const file = event.target.files[0];
            if (file) {
                this.processFile(file);
            }
        },

        handleFileDrop(event) {
            this.isDragging = false;
            const file = event.dataTransfer.files[0];
            if (file) {
                const input = document.getElementById('media_file_input');
                if (input) {
                    const dataTransfer = new DataTransfer();
                    dataTransfer.items.add(file);
                    input.files = dataTransfer.files;
                }
                this.processFile(file);
            }
        },

        processFile(file) {
            this.fileName = file.name;
            this.fileSize = (file.size / (1024 * 1024)).toFixed(2) + ' MB';
            this.fileType = file.type.startsWith('video/') ? 'video' : 'image';
            this.filePreviewUrl = URL.createObjectURL(file);
            if (this.fileType === 'video') {
                this.selectedFormat = 'video';
                this.aspectRatio = '16:9';
            }
        },

        clearUploadedFile() {
            this.filePreviewUrl = null;
            this.fileName = '';
            this.fileSize = '';
            const input = document.getElementById('media_file_input');
            if (input) input.value = '';
        }
    };
};

document.addEventListener('alpine:init', () => {
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('socialComposerManager', window.socialComposerManager);
    }
});
if (window.Alpine && typeof window.Alpine.data === 'function') {
    window.Alpine.data('socialComposerManager', window.socialComposerManager);
}
</script>

<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="socialComposerManager()" @keydown.escape.window="openComposerModal = false">

    <x-module-header
        title="Social Media Hub"
        subtitle="Publikasi konten korporat terpadu untuk LinkedIn, Instagram, Facebook, dan TikTok."
        badge="Multi-Channel"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Commercial & CRM', 'url' => route('crm.index')],
            ['label' => 'Social Media Hub'],
        ]"
    >
        <x-slot name="actions">
            @canany(['crm.inbox.manage', 'crm.manage'])
            <button type="button" @click="openComposerModal = true" class="btn-apple-filled cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Buat Postingan Baru</span>
            </button>
            @endcanany

            <x-action-menu label="Lainnya" size="md" :width="210" title="Navigasi Media Sosial">
                <a href="{{ route('inbox.index') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="message-circle" class="w-4 h-4 text-pink-600 dark:text-pink-400 shrink-0" aria-hidden="true"></i>
                    <span>Omnichannel Inbox</span>
                </a>
                @canany(['setting.view', 'setting.manage'])
                <a href="{{ route('setting.index', ['tab' => 'social']) }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="settings" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0" aria-hidden="true"></i>
                    <span>Kelola Akun</span>
                </a>
                @endcanany
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <!-- UNIFIED SEAMLESS METRIC STRIP -->
    <section aria-label="Ringkasan statistik media sosial"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Total Pengikut</div>
                <div class="text-[24px] font-semibold text-black dark:text-white tabular-nums mt-1">{{ number_format($stats['total_followers']) }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">Lintas Kanal Resmi</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Kanal Terhubung</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ ($stats['total_accounts'] ?? 0) > 0 ? 'text-[#0284c7] dark:text-[#0A84FF]' : 'text-black dark:text-white' }}">{{ $stats['total_accounts'] }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">LinkedIn, IG, FB, TikTok</div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Postingan Terbit</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ ($stats['published_posts'] ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-black dark:text-white' }}">{{ $stats['published_posts'] }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">Edukasi Kepabeanan &amp; Jadwal</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Postingan Terjadwal</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ ($stats['scheduled_posts'] ?? 0) > 0 ? 'text-purple-600 dark:text-purple-400' : 'text-black dark:text-white' }}">{{ $stats['scheduled_posts'] }}</div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">Siap Tayang Otomatis</div>
            </div>
        </div>
    </section>

    <!-- FILTER BAR & FEED SECTION -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-slate-900 dark:text-white text-[15px]">Arsip Feed &amp; Konten Terjadwal</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Kelola penayangan konten jadwal kapal, portofolio cargo handling, dan informasi bea cukai.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="flex flex-wrap items-center gap-1.5">
                    <a href="{{ route('social-media.index', ['status' => 'all', 'platform' => $platform]) }}"
                        class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors {{ $status === 'all' ? 'bg-[#0284c7] text-white' : 'bg-black/[0.04] dark:bg-white/[0.07] text-slate-700 dark:text-slate-300 hover:bg-black/[0.08] dark:hover:bg-white/[0.12]' }}">
                        Semua ({{ $stats['total_posts'] }})
                    </a>
                    <a href="{{ route('social-media.index', ['status' => 'published', 'platform' => $platform]) }}"
                        class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors {{ $status === 'published' ? 'bg-emerald-600 text-white' : 'bg-black/[0.04] dark:bg-white/[0.07] text-slate-700 dark:text-slate-300 hover:bg-black/[0.08] dark:hover:bg-white/[0.12]' }}">
                        Terbit ({{ $stats['published_posts'] }})
                    </a>
                    <a href="{{ route('social-media.index', ['status' => 'scheduled', 'platform' => $platform]) }}"
                        class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors {{ $status === 'scheduled' ? 'bg-purple-600 text-white' : 'bg-black/[0.04] dark:bg-white/[0.07] text-slate-700 dark:text-slate-300 hover:bg-black/[0.08] dark:hover:bg-white/[0.12]' }}">
                        Terjadwal ({{ $stats['scheduled_posts'] }})
                    </a>
                </div>

                <div class="flex items-center gap-2">
                    <label for="social-platform-filter" class="sr-only">Filter Kanal</label>
                    <select id="social-platform-filter" onchange="window.location.href=this.value" class="min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl border border-black/10 dark:border-white/15 text-xs font-medium bg-white dark:bg-[#2C2C2E] text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                        <option value="{{ route('social-media.index', ['status' => $status, 'platform' => 'all']) }}" {{ $platform === 'all' ? 'selected' : '' }}>Semua Kanal</option>
                        <option value="{{ route('social-media.index', ['status' => $status, 'platform' => 'linkedin']) }}" {{ $platform === 'linkedin' ? 'selected' : '' }}>LinkedIn</option>
                        <option value="{{ route('social-media.index', ['status' => $status, 'platform' => 'instagram']) }}" {{ $platform === 'instagram' ? 'selected' : '' }}>Instagram</option>
                        <option value="{{ route('social-media.index', ['status' => $status, 'platform' => 'facebook']) }}" {{ $platform === 'facebook' ? 'selected' : '' }}>Facebook</option>
                        <option value="{{ route('social-media.index', ['status' => $status, 'platform' => 'tiktok']) }}" {{ $platform === 'tiktok' ? 'selected' : '' }}>TikTok</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 p-4 sm:p-5">
            @forelse($posts as $post)
                <div class="rounded-2xl bg-black/[0.015] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] p-4 flex flex-col justify-between space-y-3">
                    <div>
                        <!-- Header Card -->
                        <div class="flex items-center justify-between mb-3">
                            <span class="px-2.5 py-0.5 rounded-lg text-[11px] font-semibold uppercase
                                {{ $post->platform === 'linkedin' ? 'bg-blue-500/12 text-blue-700 dark:text-blue-300' : '' }}
                                {{ $post->platform === 'instagram' ? 'bg-pink-500/12 text-pink-700 dark:text-pink-300' : '' }}
                                {{ $post->platform === 'facebook' ? 'bg-indigo-500/12 text-indigo-700 dark:text-indigo-300' : '' }}
                                {{ $post->platform === 'tiktok' ? 'bg-slate-900 dark:bg-white text-white dark:text-slate-900' : '' }}
                                {{ !in_array($post->platform, ['linkedin','instagram','facebook','tiktok']) ? 'bg-black/[0.06] dark:bg-white/[0.1] text-slate-700 dark:text-slate-300' : '' }}">
                                {{ $post->platform }}
                            </span>

                            @if($post->status === 'published')
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 inline-flex items-center gap-1.5">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    <span>Terbit</span>
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-purple-500/12 text-purple-700 dark:text-purple-300 inline-flex items-center gap-1.5">
                                    <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                                    <span>Terjadwal</span>
                                </span>
                            @endif
                        </div>

                        <!-- Media Preview jika ada -->
                        @if(!empty($post->media_urls) && isset($post->media_urls[0]))
                            <div class="rounded-xl overflow-hidden mb-3 bg-black/[0.04] dark:bg-white/[0.05] border border-black/[0.06] dark:border-white/[0.08] aspect-video flex items-center justify-center">
                                @if(str_contains(strtolower($post->media_urls[0]), '.mp4') || str_contains(strtolower($post->media_urls[0]), '.mov'))
                                    <video src="{{ $post->media_urls[0] }}" controls class="w-full h-full object-cover"></video>
                                @else
                                    <img src="{{ $post->media_urls[0] }}" alt="Media" class="w-full h-full object-cover">
                                @endif
                            </div>
                        @endif

                        <!-- Caption Content -->
                        <p class="text-xs text-slate-800 dark:text-slate-200 line-clamp-3 leading-relaxed whitespace-pre-line">{{ $post->content }}</p>
                    </div>

                    <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                        <div class="font-mono tabular-nums">
                            {{ $post->published_at ? $post->published_at->format('d M Y H:i') : ($post->scheduled_at ? $post->scheduled_at->format('d M H:i') : '-') }}
                        </div>

                        <div class="flex items-center gap-1.5">
                            @if($post->status === 'scheduled')
                                @canany(['crm.inbox.manage', 'crm.manage'])
                                <form action="{{ route('social-media.posts.publish-now', $post->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Publikasikan postingan ini ke kanal sekarang juga?', { isDanger: false, confirmText: 'Ya, Tayangkan', icon: 'question' })">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-500/20 font-semibold text-[11px] transition-colors cursor-pointer">
                                        Tayangkan
                                    </button>
                                </form>
                                @endcanany
                            @endif

                            @canany(['crm.inbox.manage', 'crm.manage'])
                            <x-action-menu :width="170" title="Opsi Postingan">
                                <form action="{{ route('social-media.posts.destroy', $post->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Apakah Anda yakin ingin menghapus postingan ini?', { isDanger: true, confirmText: 'Ya, Hapus' })">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" role="menuitem" class="action-menu-item action-menu-item-danger">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                        <span>Hapus Postingan</span>
                                    </button>
                                </form>
                            </x-action-menu>
                            @endcanany
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-span-full p-12 text-center text-slate-500 dark:text-slate-400 text-xs">
                    Belum ada konten publikasi yang dibuat. Klik "Buat Postingan Baru" di atas untuk memulai.
                </div>
            @endforelse
        </div>

        <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.08]">
            {{ $posts->links() }}
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- 5. UNIFIED COMPOSER MODAL SHEET                                -->
    <!-- ============================================================== -->
    <div x-show="openComposerModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="social-composer-title">
        <div @click="openComposerModal = false" class="fixed inset-0 bg-black/55"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-xxl rounded-t-[28px] sm:rounded-3xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-6 sm:p-8 space-y-6 my-0 pb-24 sm:pb-8">

            <!-- Modal Header -->
            <div class="flex items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 rounded-2xl bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF] flex items-center justify-center shrink-0">
                        <i data-lucide="pen-line" class="w-5 h-5" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 id="social-composer-title" class="text-base sm:text-lg font-bold text-slate-900 dark:text-white">Komposer Multi-Channel Media Sosial</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Tulis caption, pilih multi-kanal, unggah media, dan pratinjau tampilan mobile.</p>
                    </div>
                </div>
                <button type="button" @click="openComposerModal = false" aria-label="Tutup komposer media sosial" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] flex items-center justify-center rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <!-- Form Content with Bento 2-Column Architecture -->
            <form action="{{ route('social-media.posts.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
                @csrf
                <input type="hidden" name="media_format" :value="selectedFormat">
                <input type="hidden" name="aspect_ratio" :value="aspectRatio">
                <input type="hidden" name="media_fit" :value="mediaFitMode">

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                    <!-- LEFT COLUMN: FORM CONTROLS (Col-span 7) -->
                    <div class="lg:col-span-7 space-y-5">
                        <!-- 1. Multi-Channel Target Selector (Checkboxes) -->
                        <div class="space-y-4">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-semibold text-slate-800 dark:text-white">
                                    Target Saluran Penyiaran <span class="text-rose-500">*</span>
                                </span>
                                <button type="button" @click="toggleSelectAll()" aria-label="Pilih atau batal pilih semua saluran" class="text-[11px] font-semibold text-[#0284c7] dark:text-[#0A84FF] hover:underline cursor-pointer">
                                    <span x-text="selectedAccounts.length === allAccountIds.length ? 'Batal Pilih Semua' : 'Pilih Semua Saluran'">Pilih Semua Saluran</span>
                                </button>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                @forelse($accounts as $acc)
                                    <label class="p-3 rounded-xl border cursor-pointer transition-colors flex items-center justify-between"
                                        :class="selectedAccounts.includes('{{ $acc->id }}') ? 'bg-sky-500/10 border-[#0284c7] text-slate-900 dark:text-white font-semibold' : 'border-black/10 dark:border-white/10 text-slate-700 dark:text-slate-300 hover:bg-black/[0.02] dark:hover:bg-white/[0.03]'">
                                        <div class="flex items-center space-x-2.5 min-w-0">
                                            <input type="checkbox" name="target_accounts[]" value="{{ $acc->id }}"
                                                x-model="selectedAccounts" class="rounded text-[#0284c7] focus:ring-[#0284c7]">
                                            <div class="min-w-0">
                                                <div class="text-xs truncate">{{ $acc->account_name }}</div>
                                                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tracking-normal">{{ $acc->platform }} / @<span>{{ $acc->username }}</span></div>
                                            </div>
                                        </div>
                                        <span class="text-[11px] font-mono tabular-nums px-1.5 py-0.5 rounded bg-black/[0.04] dark:bg-white/[0.08] text-slate-600 dark:text-slate-300 font-semibold shrink-0 ml-1">
                                            {{ number_format($acc->followers_count) }}
                                        </span>
                                    </label>
                                @empty
                                    <div class="col-span-full p-3 rounded-xl border border-dashed border-black/15 dark:border-white/15 text-xs text-slate-500 dark:text-slate-400 text-center">
                                        Belum ada akun medsos resmi terhubung. Hubungkan melalui menu <a href="{{ route('setting.index', ['tab' => 'social']) }}" class="text-[#0284c7] dark:text-[#0A84FF] underline font-semibold">Pengaturan</a>.
                                    </div>
                                @endforelse
                            </div>
                        </div>

                        <!-- 2. Format & Aspect Ratio Selector -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <span class="block text-xs font-semibold text-slate-800 dark:text-white mb-1.5">Tipe Format Konten</span>
                                <div class="grid grid-cols-3 gap-1.5">
                                    <button type="button" @click="selectedFormat = 'photo'"
                                        :class="selectedFormat === 'photo' ? 'bg-[#0284c7] text-white font-semibold' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-700 dark:text-slate-300'"
                                        class="py-2 px-1 rounded-xl text-xs transition-colors text-center cursor-pointer">
                                        Foto
                                    </button>
                                    <button type="button" @click="selectedFormat = 'video'"
                                        :class="selectedFormat === 'video' ? 'bg-purple-600 text-white font-semibold' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-700 dark:text-slate-300'"
                                        class="py-2 px-1 rounded-xl text-xs transition-colors text-center cursor-pointer">
                                        Video
                                    </button>
                                    <button type="button" @click="selectedFormat = 'text'"
                                        :class="selectedFormat === 'text' ? 'bg-slate-800 dark:bg-white text-white dark:text-slate-900 font-semibold' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-700 dark:text-slate-300'"
                                        class="py-2 px-1 rounded-xl text-xs transition-colors text-center cursor-pointer">
                                        Teks
                                    </button>
                                </div>
                            </div>

                            <div x-show="selectedFormat !== 'text'">
                                <span class="block text-xs font-semibold text-slate-800 dark:text-white mb-1.5">Rasio Tampilan</span>
                                <div class="grid grid-cols-4 gap-1.5">
                                    <button type="button" @click="aspectRatio = '1:1'"
                                        :class="aspectRatio === '1:1' ? 'bg-slate-900 dark:bg-white text-white dark:text-slate-900 font-semibold' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-700 dark:text-slate-300'"
                                        class="py-2 px-1 rounded-xl text-xs font-mono transition-colors text-center cursor-pointer">
                                        1:1
                                    </button>
                                    <button type="button" @click="aspectRatio = '4:5'"
                                        :class="aspectRatio === '4:5' ? 'bg-slate-900 dark:bg-white text-white dark:text-slate-900 font-semibold' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-700 dark:text-slate-300'"
                                        class="py-2 px-1 rounded-xl text-xs font-mono transition-colors text-center cursor-pointer">
                                        4:5
                                    </button>
                                    <button type="button" @click="aspectRatio = '16:9'"
                                        :class="aspectRatio === '16:9' ? 'bg-slate-900 dark:bg-white text-white dark:text-slate-900 font-semibold' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-700 dark:text-slate-300'"
                                        class="py-2 px-1 rounded-xl text-xs font-mono transition-colors text-center cursor-pointer">
                                        16:9
                                    </button>
                                    <button type="button" @click="aspectRatio = '9:16'"
                                        :class="aspectRatio === '9:16' ? 'bg-slate-900 dark:bg-white text-white dark:text-slate-900 font-semibold' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-700 dark:text-slate-300'"
                                        class="py-2 px-1 rounded-xl text-xs font-mono transition-colors text-center cursor-pointer">
                                        9:16
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Drag & Drop Media Upload Zone -->
                        <div x-show="selectedFormat !== 'text'" class="space-y-2">
                            <label for="media_file_input" class="block text-xs font-semibold text-slate-800 dark:text-white">
                                Unggah Media Lampiran (Foto / Video)
                            </label>

                            <div
                                @dragover.prevent="isDragging = true"
                                @dragleave.prevent="isDragging = false"
                                @drop.prevent="handleFileDrop($event)"
                                class="relative border border-dashed rounded-2xl p-5 text-center transition-colors"
                                :class="isDragging ? 'border-[#0284c7] bg-sky-500/10' : 'border-black/15 dark:border-white/15 bg-black/[0.015] dark:bg-white/[0.02]'">

                                <input type="file" name="media_file" id="media_file_input"
                                    @change="handleFileSelect($event)"
                                    accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime"
                                    class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">

                                <template x-if="!filePreviewUrl">
                                    <div class="space-y-1.5 pointer-events-none">
                                        <div class="w-10 h-10 rounded-xl bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF] border border-black/[0.06] dark:border-white/[0.08] flex items-center justify-center mx-auto">
                                            <i data-lucide="image" class="w-5 h-5" aria-hidden="true"></i>
                                        </div>
                                        <div class="text-xs font-semibold text-slate-800 dark:text-slate-200">
                                            Seret &amp; lepas file, atau <span class="text-[#0284c7] dark:text-[#0A84FF]">pilih dari perangkat</span>
                                        </div>
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400">JPG, PNG, WEBP, MP4, MOV (Maks. 25MB)</p>
                                    </div>
                                </template>

                                <template x-if="filePreviewUrl">
                                    <div class="flex items-center justify-between p-3 bg-white dark:bg-[#2C2C2E] rounded-xl border border-black/[0.08] dark:border-white/[0.1] z-20 relative">
                                        <div class="flex items-center space-x-3 min-w-0">
                                            <div class="w-12 h-12 rounded-xl bg-slate-100 dark:bg-black/30 overflow-hidden shrink-0 border border-black/10 dark:border-white/10 flex items-center justify-center">
                                                <template x-if="fileType === 'video'">
                                                    <i data-lucide="video" class="w-5 h-5 text-purple-600 dark:text-purple-400"></i>
                                                </template>
                                                <template x-if="fileType !== 'video'">
                                                    <img :src="filePreviewUrl" alt="Preview" class="w-full h-full object-cover">
                                                </template>
                                            </div>
                                            <div class="text-left min-w-0">
                                                <div class="font-semibold text-xs text-slate-900 dark:text-white truncate" x-text="fileName"></div>
                                                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono" x-text="fileSize"></div>
                                            </div>
                                        </div>
                                        <button type="button" @click.stop="clearUploadedFile()" class="px-2.5 py-1.5 rounded-lg bg-rose-500/12 text-rose-700 dark:text-rose-300 hover:bg-rose-500/20 font-semibold text-xs cursor-pointer">
                                            Hapus
                                        </button>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- 4. Caption Area with Character Counter & Hashtag Chips -->
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label for="social-caption-input" class="text-xs font-semibold text-slate-800 dark:text-white">Isi Konten &amp; Caption</label>
                                <span class="text-[11px] font-mono tabular-nums font-semibold"
                                    :class="isCaptionExceeded ? 'text-rose-600 dark:text-rose-400 font-bold' : 'text-slate-500 dark:text-slate-400'">
                                    <span x-text="captionText.length"></span> / <span x-text="currentPlatformLimit"></span> karakter
                                </span>
                            </div>

                            <textarea id="social-caption-input" name="content" rows="6" required x-model="captionText"
                                placeholder="Tuliskan berita jadwal kapal, panduan kepabeanan impor/ekspor, atau informasi layanan..."
                                class="w-full px-4 py-3 rounded-xl border bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs leading-relaxed focus:ring-2 focus:ring-[#0284c7] focus:outline-none"
                                :class="isCaptionExceeded ? 'border-rose-400 ring-2 ring-rose-200 dark:ring-rose-900/50' : 'border-black/10 dark:border-white/15'"></textarea>

                            <template x-if="isCaptionExceeded">
                                <p class="text-[11px] text-rose-600 dark:text-rose-400 font-semibold mt-1 flex items-center gap-1.5">
                                    <i data-lucide="alert-triangle" class="w-3.5 h-3.5 shrink-0"></i>
                                    <span>Panjang teks melebihi limit karakter untuk saluran target (<span x-text="currentPlatformLimit"></span> karakter).</span>
                                </p>
                            </template>

                            <!-- Quick Hashtag Inserters -->
                            <div class="mt-2.5 flex flex-wrap gap-1.5 items-center">
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 font-medium mr-1">Tag:</span>
                                <button type="button" @click="addHashtag('#FreightForwarding')" class="px-2.5 py-1 rounded-lg bg-black/[0.04] dark:bg-white/[0.07] hover:bg-black/[0.08] text-[11px] font-mono font-medium text-slate-700 dark:text-slate-300 cursor-pointer">#FreightForwarding</button>
                                <button type="button" @click="addHashtag('#CustomsClearance')" class="px-2.5 py-1 rounded-lg bg-black/[0.04] dark:bg-white/[0.07] hover:bg-black/[0.08] text-[11px] font-mono font-medium text-slate-700 dark:text-slate-300 cursor-pointer">#CustomsClearance</button>
                                <button type="button" @click="addHashtag('#AgungTransLogistics')" class="px-2.5 py-1 rounded-lg bg-black/[0.04] dark:bg-white/[0.07] hover:bg-black/[0.08] text-[11px] font-mono font-medium text-slate-700 dark:text-slate-300 cursor-pointer">#AgungTransLogistics</button>
                                <button type="button" @click="addHashtag('#SailingSchedule')" class="px-2.5 py-1 rounded-lg bg-black/[0.04] dark:bg-white/[0.07] hover:bg-black/[0.08] text-[11px] font-mono font-medium text-slate-700 dark:text-slate-300 cursor-pointer">#SailingSchedule</button>
                                <button type="button" @click="addHashtag('#EksporImpor')" class="px-2.5 py-1 rounded-lg bg-black/[0.04] dark:bg-white/[0.07] hover:bg-black/[0.08] text-[11px] font-mono font-medium text-slate-700 dark:text-slate-300 cursor-pointer">#EksporImpor</button>
                            </div>
                        </div>

                        <!-- 5. Opsi Jadwal Tayang (Schedule) -->
                        <div class="p-3.5 rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] space-y-2">
                            <label class="flex items-center space-x-2.5 cursor-pointer text-xs font-semibold text-slate-800 dark:text-slate-200">
                                <input type="checkbox" name="is_scheduled" value="1" x-model="isScheduled" class="rounded text-[#0284c7] focus:ring-[#0284c7]">
                                <span>Jadwalkan Waktu Tayang</span>
                            </label>

                            <div x-show="isScheduled" x-cloak class="pt-2">
                                <label for="social-scheduled-at" class="block text-[11px] text-slate-600 dark:text-slate-400 mb-1">Tanggal &amp; Jam Publikasi</label>
                                <input id="social-scheduled-at" type="datetime-local" name="scheduled_at" x-model="scheduledAt"
                                    class="px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/15 text-xs font-mono bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                            </div>
                        </div>
                    </div>

                    <!-- RIGHT COLUMN: INTERACTIVE DEVICE MOCKUP PREVIEW (Col-span 5) -->
                    <div class="lg:col-span-5 bg-black/[0.02] dark:bg-white/[0.03] p-5 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-3 sticky top-4">
                        <div class="flex items-center justify-between text-xs font-semibold text-slate-700 dark:text-slate-200">
                            <span>Pratinjau Perangkat</span>
                            <!-- Platform Preview Switcher Tabs -->
                            <div class="flex items-center space-x-1 bg-white dark:bg-[#2C2C2E] p-1 rounded-xl border border-black/10 dark:border-white/10">
                                <button type="button" @click="previewPlatform = 'linkedin'"
                                    :class="previewPlatform === 'linkedin' ? 'bg-blue-600 text-white font-bold' : 'text-slate-600 dark:text-slate-300 hover:bg-black/5 dark:hover:bg-white/10'"
                                    class="px-2 py-0.5 rounded-lg text-[11px] transition-colors cursor-pointer">
                                    LI
                                </button>
                                <button type="button" @click="previewPlatform = 'instagram'"
                                    :class="previewPlatform === 'instagram' ? 'bg-pink-600 text-white font-bold' : 'text-slate-600 dark:text-slate-300 hover:bg-black/5 dark:hover:bg-white/10'"
                                    class="px-2 py-0.5 rounded-lg text-[11px] transition-colors cursor-pointer">
                                    IG
                                </button>
                                <button type="button" @click="previewPlatform = 'facebook'"
                                    :class="previewPlatform === 'facebook' ? 'bg-indigo-600 text-white font-bold' : 'text-slate-600 dark:text-slate-300 hover:bg-black/5 dark:hover:bg-white/10'"
                                    class="px-2 py-0.5 rounded-lg text-[11px] transition-colors cursor-pointer">
                                    FB
                                </button>
                                <button type="button" @click="previewPlatform = 'tiktok'"
                                    :class="previewPlatform === 'tiktok' ? 'bg-slate-900 dark:bg-white text-white dark:text-slate-900 font-bold' : 'text-slate-600 dark:text-slate-300 hover:bg-black/5 dark:hover:bg-white/10'"
                                    class="px-2 py-0.5 rounded-lg text-[11px] transition-colors cursor-pointer">
                                    TT
                                </button>
                            </div>
                        </div>

                        <!-- Realistic Smartphone Outer Shell -->
                        <div class="bg-slate-900 p-2.5 rounded-[36px] border-4 border-slate-800 max-w-[340px] mx-auto">
                            <div class="w-20 h-4 bg-slate-950 rounded-full mx-auto mb-2 flex items-center justify-center">
                                <div class="w-2 h-2 rounded-full bg-slate-800 mr-2"></div>
                                <div class="w-8 h-1 bg-slate-800 rounded-full"></div>
                            </div>

                            <!-- Screen Canvas -->
                            <div class="bg-white dark:bg-[#1C1C1E] rounded-[28px] overflow-hidden text-xs">
                                <div class="p-3 flex items-center space-x-2.5 border-b border-black/[0.06] dark:border-white/[0.08] bg-white dark:bg-[#1C1C1E]">
                                    <div class="w-8 h-8 rounded-full bg-[#0284c7] text-white flex items-center justify-center font-bold text-xs shrink-0">
                                        AG
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="font-semibold text-slate-900 dark:text-white text-xs flex items-center space-x-1">
                                            <span class="truncate">PT Agung Trans Logistics</span>
                                            <i data-lucide="badge-check" class="w-3.5 h-3.5 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                                        </div>
                                        <div class="text-[11px] text-slate-400 font-mono">
                                            <span x-text="previewPlatform.toUpperCase()"></span> <span class="mx-1">/</span> Baru saja
                                        </div>
                                    </div>
                                </div>

                                <div x-show="selectedFormat !== 'text'"
                                    class="bg-slate-100 dark:bg-black/30 w-full overflow-hidden flex items-center justify-center relative"
                                    :class="{
                                        'aspect-square': aspectRatio === '1:1',
                                        'aspect-[4/5]': aspectRatio === '4:5',
                                        'aspect-video': aspectRatio === '16:9',
                                        'aspect-[9/16]': aspectRatio === '9:16'
                                    }">
                                    <template x-if="filePreviewUrl && fileType !== 'video'">
                                        <img :src="filePreviewUrl" alt="Preview Media" class="w-full h-full" :class="mediaFitMode === 'cover' ? 'object-cover' : 'object-contain'">
                                    </template>
                                    <template x-if="filePreviewUrl && fileType === 'video'">
                                        <video :src="filePreviewUrl" controls class="w-full h-full" :class="mediaFitMode === 'cover' ? 'object-cover' : 'object-contain'"></video>
                                    </template>
                                    <template x-if="!filePreviewUrl">
                                        <div class="p-6 text-center text-slate-400 text-[11px]">
                                            <i data-lucide="image" class="w-7 h-7 mx-auto mb-1 opacity-50" aria-hidden="true"></i>
                                            <span>Unggah media untuk melihat tampilan</span>
                                        </div>
                                    </template>
                                </div>

                                <div class="p-3 space-y-1.5 bg-white dark:bg-[#1C1C1E]">
                                    <p class="text-xs text-slate-800 dark:text-slate-200 whitespace-pre-line leading-relaxed break-words" x-text="captionText"></p>
                                </div>

                                <div class="p-2.5 bg-black/[0.02] dark:bg-white/[0.03] border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between text-slate-500 dark:text-slate-400 text-[11px] font-semibold">
                                    <template x-if="previewPlatform === 'linkedin'">
                                        <div class="w-full flex items-center justify-around text-[11px]">
                                            <span class="inline-flex items-center gap-1"><i data-lucide="thumbs-up" class="w-3 h-3"></i> Suka</span>
                                            <span class="inline-flex items-center gap-1"><i data-lucide="message-square" class="w-3 h-3"></i> Komentar</span>
                                            <span class="inline-flex items-center gap-1"><i data-lucide="repeat-2" class="w-3 h-3"></i> Repost</span>
                                            <span class="inline-flex items-center gap-1"><i data-lucide="send" class="w-3 h-3"></i> Kirim</span>
                                        </div>
                                    </template>
                                    <template x-if="previewPlatform === 'instagram'">
                                        <div class="w-full flex items-center justify-between px-1">
                                            <div class="flex items-center space-x-3">
                                                <span class="inline-flex items-center gap-1"><i data-lucide="heart" class="w-3 h-3"></i> 34</span>
                                                <span class="inline-flex items-center gap-1"><i data-lucide="message-circle" class="w-3 h-3"></i> 4</span>
                                                <span class="inline-flex items-center gap-1"><i data-lucide="send" class="w-3 h-3"></i></span>
                                            </div>
                                            <i data-lucide="bookmark" class="w-3 h-3"></i>
                                        </div>
                                    </template>
                                    <template x-if="previewPlatform === 'tiktok'">
                                        <div class="w-full flex items-center justify-around text-[11px] text-slate-700 dark:text-slate-300">
                                            <span class="inline-flex items-center gap-1"><i data-lucide="heart" class="w-3 h-3"></i> 1.2K</span>
                                            <span class="inline-flex items-center gap-1"><i data-lucide="message-circle" class="w-3 h-3"></i> 42</span>
                                            <span class="inline-flex items-center gap-1"><i data-lucide="share-2" class="w-3 h-3"></i> Bagikan</span>
                                        </div>
                                    </template>
                                    <template x-if="previewPlatform === 'facebook'">
                                        <div class="w-full flex items-center justify-around text-[11px]">
                                            <span class="inline-flex items-center gap-1"><i data-lucide="thumbs-up" class="w-3 h-3"></i> Suka</span>
                                            <span class="inline-flex items-center gap-1"><i data-lucide="message-square" class="w-3 h-3"></i> Komentar</span>
                                            <span class="inline-flex items-center gap-1"><i data-lucide="share-2" class="w-3 h-3"></i> Bagikan</span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-end space-x-3">
                    <button type="button" @click="openComposerModal = false" class="btn-apple-gray cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" :disabled="isCaptionExceeded || selectedAccounts.length === 0"
                        class="btn-apple-filled disabled:opacity-50 cursor-pointer">
                        <span x-text="isScheduled ? 'Jadwalkan Postingan' : 'Publikasikan Sekarang'">Publikasikan Sekarang</span>
                        <i data-lucide="arrow-right" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
