@extends('layouts.app')

@section('title', 'Preview & Review ' . $docKind . ' - ' . $shipment->project_no)

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        :title="'Preview & Review Dokumen ' . $docKind"
        :subtitle="'Proyek ' . $shipment->project_no . ' · Klien: ' . ($shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? '-') . ' · B/L: ' . ($shipment->nomor_bl_awb ?? '-')"
        :badge="'Rev-' . ((int) ($shipment->doc_review_revision ?? 1))"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Tim Dokumen', 'url' => route('core.document.index')],
            ['label' => $shipment->project_no, 'url' => route('core.document.show', $shipment->id)],
            ['label' => 'Preview & Review ' . $docKind],
        ]"
    >
        <x-slot name="actions">
            @canany(['document.create', 'document.edit', 'document.verify', 'document.approve'])
            <form action="{{ route('core.document.review.send-email', $shipment->id) }}" method="POST" class="inline-flex flex-wrap items-center gap-2 w-full sm:w-auto">
                @csrf
                <label for="review-recipient-email" class="sr-only">Email customer penerima approval</label>
                <input id="review-recipient-email" type="email" name="recipient_email" value="{{ $shipment->client?->email }}" placeholder="Email customer..."
                       class="min-h-[44px] sm:min-h-[36px] h-9 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs text-black dark:text-white flex-1 sm:w-44">
                <button type="submit" class="btn-apple-filled !h-9 !px-3.5 !text-xs">
                    <i data-lucide="mail" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Kirim Approval (+ PDF)</span>
                </button>
            </form>
            @endcanany

            <x-action-menu label="Lainnya" size="md" :width="240">
                @canany(['document.create', 'document.edit', 'document.verify', 'document.approve'])
                <form action="{{ route('core.document.review.checked', $shipment->id) }}" method="POST">
                    @csrf
                    <button type="submit" role="menuitem" class="action-menu-item text-emerald-600 dark:text-emerald-400">
                        <i data-lucide="check-check" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Tandai Cek Generate OK</span>
                    </button>
                </form>
                @endcanany
                @if($shipment->ceisaDocument)
                    @canany(['document.edit', 'document.edit_after_ceisa'])
                    <a href="{{ $docKind === 'PEB' ? route('bc30.edit', $shipment->ceisaDocument->id) : route('bc20.edit', $shipment->ceisaDocument->id) }}"
                       role="menuitem"
                       class="action-menu-item">
                        <i data-lucide="file-pen-line" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                        <span>Buka Wizard Edit {{ $docKind === 'PEB' ? 'BC 3.0' : 'BC 2.0' }}</span>
                    </a>
                    @endcanany
                    <a href="{{ $docKind === 'PEB' ? route('pdf.peb', $shipment->ceisaDocument->id) : route('pdf.pib', $shipment->ceisaDocument->id) }}"
                       target="_blank" rel="noopener noreferrer"
                       role="menuitem"
                       class="action-menu-item">
                        <i data-lucide="printer" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                        <span>Cetak PDF {{ $docKind }}</span>
                    </a>
                @endif
                @canany(['document.create', 'document.edit', 'document.verify', 'document.approve'])
                <form action="{{ route('core.document.review.revision', $shipment->id) }}" method="POST">
                    @csrf
                    <button type="submit" role="menuitem" class="action-menu-item">
                        <i data-lucide="git-branch" class="w-3.5 h-3.5 text-amber-500 shrink-0"></i>
                        <span>Naikkan Revisi (Rev-{{ (int) ($shipment->doc_review_revision ?? 1) + 1 }})</span>
                    </button>
                </form>
                @endcanany
            </x-action-menu>
        </x-slot>
    </x-module-header>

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
        'commentAction' => (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.create', 'document.edit', 'document.verify', 'document.approve']))
            ? route('core.document.review.comment', $shipment->id)
            : null,
        'approveAction' => (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.approve', 'workflow.rollback_stage']))
            ? route('core.document.review.approve', $shipment->id)
            : null,
    ])

</div>
@endsection
