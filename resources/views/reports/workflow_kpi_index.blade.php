@extends('layouts.app')

@section('title', 'Operational KPI & SLA Performance')

@section('content')
@php
    $canDivisionReport = auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['dashboard.financial', 'finance.view', 'accounting.view']);
@endphp
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Operational KPI & SLA Performance"
        subtitle="Pantau lead time penyelesaian setiap langkah kerja, kepatuhan target SLA, dan rasio revisi per tahap maupun per PIC (Customs & DO)."
        badge="SLA & KPI"
        badge-tone="sky"
        :breadcrumbs="$canDivisionReport
            ? [['label' => 'Division Reports', 'url' => route('reports.division.index')], ['label' => 'Operational KPI']]
            : [['label' => 'Operations'], ['label' => 'Operational KPI']]"
    >
        <x-slot name="actions">
            @if(auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['dashboard.financial', 'finance.view', 'accounting.view']))
            <a href="{{ route('reports.division.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Division Reports</span>
            </a>
            @endif
            @if(!empty($selectedShipment))
            <a href="{{ route('core.document.show', $selectedShipment->id) }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="package" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Proyek {{ $selectedShipment->project_no }}</span>
            </a>
            @endif
            <a href="{{ route('reports.workflow-kpi.export', request()->query()) }}" class="btn-apple-filled !h-9 !px-3.5 !text-xs">
                <i data-lucide="download" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Ekspor CSV KPI</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- Filter Bar -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-4 space-y-2.5">
        <form method="GET" action="{{ route('reports.workflow-kpi.index') }}" class="flex flex-wrap items-center gap-3 text-xs">
            <div class="flex flex-wrap items-center gap-2">
                <label for="kpi_date_from" class="font-semibold text-slate-600 dark:text-slate-300">Periode:</label>
                <input id="kpi_date_from" type="date" name="date_from" value="{{ $dateFrom }}" aria-label="Tanggal mulai" class="input-apple !h-9 !text-xs">
                <span class="text-slate-500 dark:text-slate-400">s/d</span>
                <input id="kpi_date_to" type="date" name="date_to" value="{{ $dateTo }}" aria-label="Tanggal selesai" class="input-apple !h-9 !text-xs">
            </div>
            <select name="track" aria-label="Filter Track Workflow" class="input-apple !h-9 !text-xs">
                <option value="ALL" {{ $track === 'ALL' ? 'selected' : '' }}>Semua Track (Drafter &amp; DO)</option>
                <option value="DRAFTER" {{ $track === 'DRAFTER' ? 'selected' : '' }}>Tim Dok (Drafter - 11 Step)</option>
                <option value="DO" {{ $track === 'DO' ? 'selected' : '' }}>Tim DO (9 Step)</option>
            </select>
            <select name="user_id" aria-label="Filter PIC atau Staf" class="input-apple !h-9 !text-xs">
                <option value="">-- Semua PIC / Staf --</option>
                @foreach($users as $u)
                    <option value="{{ $u->id }}" {{ $selectedUserId === $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                @endforeach
            </select>
            <select name="shipment_id" aria-label="Filter Proyek" class="input-apple !h-9 !text-xs max-w-[230px]">
                <option value="">-- Semua Proyek --</option>
                @foreach($shipments ?? [] as $shpOpt)
                    <option value="{{ $shpOpt->id }}" {{ ($selectedShipmentId ?? null) === $shpOpt->id ? 'selected' : '' }}>
                        {{ $shpOpt->project_no }}{{ $shpOpt->nomor_bl_awb ? ' (' . $shpOpt->nomor_bl_awb . ')' : '' }}
                    </option>
                @endforeach
            </select>
            <button type="submit" class="btn-apple-filled !h-9 !px-3.5 !text-xs cursor-pointer">Terapkan</button>
            @if(!empty($selectedShipmentId))
                <a href="{{ route('reports.workflow-kpi.index') }}" class="text-xs text-[#0284c7] dark:text-[#38bdf8] hover:underline">Reset Filter Proyek</a>
            @endif
        </form>
        @if(!empty($selectedShipment))
            <div class="text-[11px] text-[#0284c7] dark:text-[#38bdf8] font-medium">
                Menampilkan KPI khusus proyek <strong class="font-mono">{{ $selectedShipment->project_no }}</strong> ({{ $selectedShipment->client?->name ?? '-' }}).
            </div>
        @endif
    </div>

    <!-- Summary Metric Strip -->
    @php $ov = $metrics['overview']; @endphp
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Step Diselesaikan</div>
                <div class="text-2xl font-bold font-mono tabular-nums text-slate-900 dark:text-white mt-1">{{ $ov['completed'] }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">{{ $ov['in_progress'] }} sedang berjalan</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Kepatuhan SLA (On-Time Rate)</div>
                <div class="text-2xl font-bold font-mono tabular-nums {{ $ov['completed'] == 0 ? 'text-slate-900 dark:text-white' : ($ov['on_time_rate'] >= 85 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400') }} mt-1">{{ $ov['on_time_rate'] }}%</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">{{ $ov['on_time'] }} On-Time · {{ $ov['late'] }} Terlambat</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Rata-Rata Durasi Step</div>
                <div class="text-2xl font-bold font-mono tabular-nums {{ $ov['avg_duration_minutes'] > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-slate-900 dark:text-white' }} mt-1">{{ $ov['avg_duration_minutes'] }} <span class="text-xs font-normal">mnt</span></div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Lead time aktual per langkah</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Revisi / Iterasi</div>
                <div class="text-2xl font-bold font-mono tabular-nums {{ $ov['total_revisions'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }} mt-1">{{ $ov['total_revisions'] }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Revisi draft, dok, &amp; perpanjang</div>
            </div>
        </div>
    </div>

    <!-- Step Breakdown Tables -->
    @foreach([
        'DRAFTER' => 'Tim Dok (Drafter) - 11 Langkah',
        'DO' => 'Tim Dok (DO / Slim) - 9 Langkah',
    ] as $trkKey => $trkTitle)
        @if($track === 'ALL' || $track === $trkKey)
            <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
                <div class="px-5 py-3.5 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ $trkTitle }}</h2>
                    <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400 tabular-nums">{{ count($metrics['by_track'][$trkKey] ?? []) }} Step</span>
                </div>
                <div class="table-responsive">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                            <tr>
                                <th class="py-3 px-4 w-14">Step</th>
                                <th class="py-3 px-4">Langkah Operasional</th>
                                <th class="py-3 px-4 text-right">Target SLA</th>
                                <th class="py-3 px-4 text-right">Selesai</th>
                                <th class="py-3 px-4 text-right">Aktif / Wait</th>
                                <th class="py-3 px-4 text-right">On-Time Rate</th>
                                <th class="py-3 px-4 text-right">Avg Durasi</th>
                                <th class="py-3 px-4 text-right">Revisi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-slate-800 dark:text-slate-100">
                            @foreach($metrics['by_track'][$trkKey] ?? [] as $row)
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors">
                                    <td class="py-3 px-4 font-mono font-bold text-slate-500 dark:text-slate-400 tabular-nums">#{{ $row['step_number'] }}</td>
                                    <td class="py-3 px-4">
                                        <div class="font-semibold text-slate-900 dark:text-white">{{ $row['step_title'] }}</div>
                                        <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400">{{ $row['step_code'] }}</div>
                                    </td>
                                    <td class="py-3 px-4 text-right font-mono tabular-nums">{{ $row['target_sla_minutes'] }} mnt</td>
                                    <td class="py-3 px-4 text-right font-mono font-bold tabular-nums">{{ $row['completed'] }}</td>
                                    <td class="py-3 px-4 text-right font-mono tabular-nums">{{ $row['in_progress'] + $row['waiting_external'] }}</td>
                                    <td class="py-3 px-4 text-right font-mono font-bold tabular-nums {{ $row['completed'] == 0 ? 'text-slate-500 dark:text-slate-400' : ($row['on_time_rate'] >= 85 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400') }}">
                                        {{ $row['on_time_rate'] }}%
                                        @if($row['late'] > 0)
                                            <span class="text-[11px] font-normal text-rose-500 dark:text-rose-400">({{ $row['late'] }} late)</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-right font-mono tabular-nums">{{ $row['avg_duration_minutes'] }} mnt</td>
                                    <td class="py-3 px-4 text-right font-mono tabular-nums">{{ $row['total_revisions'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endforeach

    <!-- KPI Per PIC -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="px-5 py-3.5 border-b border-black/[0.06] dark:border-white/[0.08]">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">KPI Per Pelaksana (PIC / Staf)</h2>
        </div>
        <div class="table-responsive">
            <table class="w-full text-left text-xs border-collapse">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="py-3 px-4">Nama Staf</th>
                        <th class="py-3 px-4 text-right">Step Selesai</th>
                        <th class="py-3 px-4 text-right">Sedang Berjalan</th>
                        <th class="py-3 px-4 text-right">On-Time Rate</th>
                        <th class="py-3 px-4 text-right">Avg Durasi</th>
                        <th class="py-3 px-4 text-right">Total Revisi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-slate-800 dark:text-slate-100">
                    @forelse($metrics['by_user'] as $uRow)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors">
                            <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">{{ $uRow['user_name'] }}</td>
                            <td class="py-3 px-4 text-right font-mono font-bold tabular-nums">{{ $uRow['completed'] }}</td>
                            <td class="py-3 px-4 text-right font-mono tabular-nums">{{ $uRow['in_progress'] }}</td>
                            <td class="py-3 px-4 text-right font-mono font-bold tabular-nums {{ $uRow['completed'] == 0 ? 'text-slate-500 dark:text-slate-400' : ($uRow['on_time_rate'] >= 85 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400') }}">{{ $uRow['on_time_rate'] }}%</td>
                            <td class="py-3 px-4 text-right font-mono tabular-nums">{{ $uRow['avg_duration_minutes'] }} mnt</td>
                            <td class="py-3 px-4 text-right font-mono tabular-nums">{{ $uRow['total_revisions'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-500 dark:text-slate-400">Belum ada log langkah yang terekam pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
