@extends('layouts.app')

@section('title', 'Recycle Bin & Data Recovery')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="Recycle Bin & Pemulihan Data"
        subtitle="Arsip data master dan draf operasional yang dihapus lembut. Transaksi kepabeanan resmi dan jurnal akuntansi tetap dipertahankan."
        badge="Arsip Forensik"
        badge-tone="amber"
        :breadcrumbs="[
            ['label' => 'Pengaturan Sistem', 'url' => route('setting.index')],
            ['label' => 'Recycle Bin & Pemulihan'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('setting.index') }}" class="btn-apple-gray min-h-[44px] sm:min-h-[38px]">
                <i data-lucide="arrow-left" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Kembali ke Pengaturan</span>
            </a>
        </x-slot>
    </x-module-header>

    <div class="flex flex-wrap gap-2">
        <a href="{{ route('settings.recycle-bin.index') }}" class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors {{ $filter === 'ALL' ? 'bg-[#0284c7] text-white' : 'bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/[0.04]' }}">Semua Entitas</a>
        @foreach($entityMap as $key => $cfg)
            <a href="{{ route('settings.recycle-bin.index', ['entity' => $key]) }}" class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors {{ $filter === $key ? 'bg-[#0284c7] text-white' : 'bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/[0.04]' }}">{{ $cfg['label'] }}</a>
        @endforeach
    </div>

    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50/80 dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 text-[11px] font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-4 py-3">Modul / Entitas</th>
                        <th class="px-4 py-3">Nama / Nomor Referensi</th>
                        <th class="px-4 py-3">ID Rekam</th>
                        <th class="px-4 py-3">Waktu Dihapus</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($deletedItems as $item)
                    <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ $item['entity_label'] }}</td>
                        <td class="px-4 py-3 text-slate-800 dark:text-slate-200">{{ $item['title'] }}</td>
                        <td class="px-4 py-3 font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $item['id'] }}</td>
                        <td class="px-4 py-3 font-mono tabular-nums text-slate-500 dark:text-slate-400">{{ $item['deleted_at']?->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3 text-right">
                            <form action="{{ route('settings.recycle-bin.restore', [$item['entity_key'], $item['id']]) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="btn-apple-filled !h-9 sm:!h-8 !px-3 !text-xs cursor-pointer">Pulihkan (Restore)</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">Recycle Bin kosong untuk filter yang dipilih.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
