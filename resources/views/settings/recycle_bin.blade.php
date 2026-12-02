@extends('layouts.app')

@section('title', 'Recycle Bin & Restore Data')

@section('content')
<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="Recycle Bin & Pemulihan Data (Soft Delete Restore)"
        subtitle="Arsip data master & draf operasional yang dihapus lembut. Transaksi kepabeanan resmi dan jurnal akuntansi tetap dipertahankan secara forensik."
        badge="Forensic Vault"
        badge-tone="amber"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Pengaturan', 'url' => route('setting.index')],
            ['label' => 'Recycle Bin'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('setting.index') }}" class="btn-apple-gray">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <span>Kembali ke Pengaturan</span>
            </a>
        </x-slot>
    </x-module-header>

    <div class="flex flex-wrap gap-2">
        <a href="{{ route('settings.recycle-bin.index') }}" class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ $filter === 'ALL' ? 'bg-sky-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300' }}">Semua Entitas</a>
        @foreach($entityMap as $key => $cfg)
            <a href="{{ route('settings.recycle-bin.index', ['entity' => $key]) }}" class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ $filter === $key ? 'bg-sky-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300' }}">{{ $cfg['label'] }}</a>
        @endforeach
    </div>

    <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-3">Modul / Entitas</th>
                    <th class="px-4 py-3">Nama / Nomor Referensi</th>
                    <th class="px-4 py-3">ID Rekam</th>
                    <th class="px-4 py-3">Waktu Dihapus</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse($deletedItems as $item)
                <tr>
                    <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ $item['entity_label'] }}</td>
                    <td class="px-4 py-3">{{ $item['title'] }}</td>
                    <td class="px-4 py-3 font-mono text-[11px] text-slate-500">{{ $item['id'] }}</td>
                    <td class="px-4 py-3 font-mono tabular-nums text-slate-500">{{ $item['deleted_at']?->format('d/m/Y H:i') }}</td>
                    <td class="px-4 py-3 text-right">
                        <form action="{{ route('settings.recycle-bin.restore', [$item['entity_key'], $item['id']]) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-semibold">Pulihkan (Restore)</button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Recycle Bin kosong untuk filter yang dipilih.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
