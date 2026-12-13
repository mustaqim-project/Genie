@if(!empty($shipment) && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.view', 'document.edit'])))
@php
    $isPortalActive = method_exists($shipment, 'isPortalActive') ? (bool) $shipment->isPortalActive() : false;
    $rawPortalToken = is_string($shipment->portal_token ?? null) ? trim($shipment->portal_token) : '';
    $portalUrl = '';
    if ($rawPortalToken !== '' && preg_match('/^[A-Za-z0-9._\-]+$/', $rawPortalToken) && \Illuminate\Support\Facades\Route::has('portal.track')) {
        $portalUrl = route('portal.track', $rawPortalToken);
    }
    $generateUrl = \Illuminate\Support\Facades\Route::has('core.document.generate-portal')
        ? route('core.document.generate-portal', $shipment->id)
        : '';
    $expiresAtFormatted = 'Belum diatur';
    if (!empty($shipment->portal_expires_at)) {
        if ($shipment->portal_expires_at instanceof \Carbon\CarbonInterface) {
            $expiresAtFormatted = $shipment->portal_expires_at->format('d/m/Y H:i') . ' WIB';
        } elseif (is_string($shipment->portal_expires_at)) {
            $expiresAtFormatted = $shipment->portal_expires_at;
        }
    }
    $portalPayload = [
        'shipmentId' => $shipment->id,
        'projectNo' => $shipment->project_no ?? '-',
        'clientName' => $shipment->client?->name ?? 'Klien',
        'clientPhone' => $shipment->client?->pic_phone ?? ($shipment->client?->phone ?? ''),
        'nomorBl' => $shipment->nomor_bl_awb ?? '-',
        'portalToken' => $rawPortalToken,
        'portalUrl' => $portalUrl,
        'portalStatus' => $shipment->portal_status ?? 'NOT_CONFIGURED',
        'isActive' => $isPortalActive,
        'expiresAt' => $expiresAtFormatted,
        'durationDays' => (int) ($shipment->portal_duration_days ?? 7),
        'generateUrl' => $generateUrl,
    ];
    $btnSizeClass = ($size ?? 'md') === 'sm' ? 'w-8 h-8 rounded-lg' : 'w-9 h-9 rounded-xl';
@endphp
<button type="button"
        onclick="window.openSharedPortalModalFromBtn(this)"
        data-portal-payload='@json($portalPayload)'
        class="{{ $btnSizeClass }} border inline-flex items-center justify-center transition-colors cursor-pointer relative {{ $isPortalActive ? 'border-[#0284c7]/40 bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38BDF8]' : 'border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/10' }}"
        title="Bagikan Tautan Pelacakan Portal Klien &amp; Atur Timer"
        aria-label="Share ke Client ({{ $shipment->project_no }})">
    <i data-lucide="share-2" class="w-4 h-4"></i>
    @if($isPortalActive)
        <span data-portal-active-dot="1" class="absolute top-1 right-1 w-2 h-2 rounded-full bg-[#34C759]"></span>
    @endif
</button>
@endif
