@extends('layouts.app')

@section('title', 'Preview & Review ' . $docKind . ' — ' . $shipment->project_no)

@section('content')
<div class="max-w-[1920px] mx-auto px-3 sm:px-5 space-y-4 pt-3 pb-28 lg:pb-10">

    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400 mb-1">
                <a href="{{ route('core.document.show', $shipment->id) }}" class="hover:text-[#0284c7] inline-flex items-center gap-1">
                    <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
                    <span>Kembali ke Detail Proyek {{ $shipment->project_no }}</span>
                </a>
            </div>
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white tracking-tight">
                Preview &amp; Review Dokumen {{ $docKind }}
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Proyek {{ $shipment->project_no }} • Klien: {{ $shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? '-' }} • B/L: {{ $shipment->nomor_bl_awb ?? '-' }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Send Review Email to Customer -->
            <form action="{{ route('core.document.review.send-email', $shipment->id) }}" method="POST" class="inline-flex items-center gap-1.5">
                @csrf
                <input type="email" name="recipient_email" value="{{ $shipment->client?->email }}" placeholder="Email customer..."
                       class="h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#1C1C1E] text-xs w-52">
                <button type="submit" class="btn-apple-filled px-3.5 py-2 text-xs inline-flex items-center gap-1.5 cursor-pointer">
                    <i data-lucide="mail" class="w-3.5 h-3.5"></i>
                    <span>Kirim Link Review ke Customer</span>
                </button>
            </form>

            <!-- Create New Revision -->
            <form action="{{ route('core.document.review.revision', $shipment->id) }}" method="POST" class="inline">
                @csrf
                <button type="submit" class="btn-apple-gray px-3.5 py-2 text-xs inline-flex items-center gap-1.5 cursor-pointer">
                    <i data-lucide="git-branch" class="w-3.5 h-3.5"></i>
                    <span>Naikkan Revisi (Rev-{{ (int) ($shipment->doc_review_revision ?? 1) + 1 }})</span>
                </button>
            </form>

            @if($shipment->ceisaDocument)
                <a href="{{ $docKind === 'PEB' ? route('pdf.peb', $shipment->ceisaDocument->id) : route('pdf.pib', $shipment->ceisaDocument->id) }}"
                   target="_blank"
                   class="btn-apple-tinted px-3.5 py-2 text-xs inline-flex items-center gap-1.5">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                    <span>Cetak PDF {{ $docKind }}</span>
                </a>
            @endif
        </div>
    </div>

    @include('core.partials._pib_peb_split_review', [
        'shipment' => $shipment,
        'structuredDraft' => $structuredDraft ?? [
            'docKind' => $docKind,
            'sections' => $sections,
            'taxes' => $taxes,
            'commentsBySlot' => $commentsBySlot,
            'checklistGroups' => [],
            'checklistState' => $shipment->doc_review_checklist ?? [],
        ],
        'isPortal' => false,
        'commentAction' => route('core.document.review.comment', $shipment->id),
        'approveAction' => (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.approve', 'document.verify', 'workflow.rollback_stage']))
            ? route('core.document.review.approve', $shipment->id)
            : null,
    ])

</div>
@endsection
