<?php

namespace App\Http\Controllers;

use App\Models\ClientShippingAccount;
use App\Models\DoDocument;
use App\Models\DoExtension;
use App\Models\DoPaymentRequest;
use App\Models\EmailAccount;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShipmentStepLog;
use App\Models\ShippingVendor;
use App\Services\Email\EmailCenterService;
use App\Services\Shipment\ShipmentWorkflowService;
use App\Services\Shipment\WorkflowStepKpiService;
use App\Services\Tracking\LiveRadarTrackingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DoWorkflowController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:do.view', only: ['index', 'downloadAllPdf', 'downloadDocument']),
            new Middleware('permission:do.process|do.release|do.manage', except: ['index', 'downloadAllPdf', 'downloadDocument']),
        ];
    }

    protected ShipmentWorkflowService $workflowService;

    public function __construct(ShipmentWorkflowService $workflowService)
    {
        $this->workflowService = $workflowService;
    }

    public function index(Request $request)
    {
        Gate::authorize('do.view');

        $activeStatuses = [
            'DOC_COLLECTING',
            'DOC_READY',
            'HS_DETECTED',
            'DRAFT_REVIEW',
            'CEISA_SUBMITTED',
            'BILLING_ISSUED',
            'DO_PROCESSING',
            'DO_REQUESTED',
            'DO_RELEASED',
            'P07_DO_RELEASE',
            'TRAFFIC_SPPB',
            'SPPB_RELEASED',
            'TRAFFIC_HOLD',
            'INSPECTION_CUSTOMS',
            'STUFFING',
            'GATE_IN_CY',
            'VESSEL_DEPARTED',
            'TRAFFIC_GATE_OUT',
            'GATE_OUT',
            'NPE_ISSUED',
            'DELIVERED_POD',
            'DELIVERED',
            'P06_CUSTOMS_CLEARANCE',
            'P08_TRAFFIC_DELIVERY',
        ];

        $query = Shipment::with(['client.shippingAccounts', 'shippingVendor', 'ceisaDocument', 'doDocuments', 'doPaymentRequests', 'doExtensions', 'stepLogs']);

        if ($request->filled('vendor_id')) {
            $query->where('shipping_vendor_id', $request->vendor_id);
        }

        if ($request->filled('jenis')) {
            $jenis = strtoupper(trim((string) $request->jenis));
            if ($jenis === 'IMPORT') {
                $query->whereIn('jenis_layanan', ['IMPORT_BC20', 'IMPORT_AIR']);
            } elseif ($jenis === 'EXPORT') {
                $query->where('jenis_layanan', 'EKSPORT_BC30');
            }
        }

        $applyDoReleasedScope = static function ($q): void {
            $q->where('status_do', 'DO_RELEASED')
                ->orWhere('status_tahap', 'DO_RELEASED')
                ->orWhere(function ($nq) {
                    $nq->whereNotNull('nomor_do')->where('nomor_do', '!=', '');
                });
        };

        if ($request->filled('valid_do_status')) {
            $validStatus = strtolower(trim((string) $request->valid_do_status));
            if ($validStatus === 'expired') {
                $query->whereNotNull('do_expired_at')
                    ->where('do_expired_at', '<', now())
                    ->whereNull('closed_at')
                    ->whereNotIn('status_tahap', Shipment::DO_FINISHED_STAGES);
            } elseif ($validStatus === 'expiring') {
                $query->whereNotNull('do_expired_at')
                    ->where('do_expired_at', '<=', now()->addDays(5))
                    ->whereNull('closed_at')
                    ->whereNotIn('status_tahap', Shipment::DO_FINISHED_STAGES);
            } elseif ($validStatus === 'missing_date') {
                $query->where($applyDoReleasedScope)
                    ->whereNull('do_expired_at')
                    ->whereNull('closed_at')
                    ->whereNotIn('status_tahap', Shipment::DO_FINISHED_STAGES);
            }
        }

        if ($request->filled('work_status')) {
            Shipment::applyDoWorkStatusFilter($query, $request->input('work_status'));
        }

        $search = trim((string) ($request->input('search') ?: $request->input('q', '')));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('project_no', 'like', $like)
                    ->orWhere('nomor_bl_awb', 'like', $like)
                    ->orWhere('nomor_do', 'like', $like)
                    ->orWhere('nomor_kontainer', 'like', $like)
                    ->orWhere('nama_kapal', 'like', $like)
                    ->orWhere('do_email_recipient', 'like', $like)
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like))
                    ->orWhereHas('shippingVendor', fn ($v) => $v->where('name', 'like', $like)->orWhere('pic_email', 'like', $like));
            });
        }

        if ($request->filled('filter_project')) {
            $projLike = '%' . trim((string) $request->input('filter_project')) . '%';
            $query->where(function ($q) use ($projLike) {
                $q->where('project_no', 'like', $projLike)
                    ->orWhere('nomor_bl_awb', 'like', $projLike)
                    ->orWhere('nomor_kontainer', 'like', $projLike);
            });
        }

        if ($request->filled('filter_client')) {
            $clientLike = '%' . trim((string) $request->input('filter_client')) . '%';
            $query->whereHas('client', fn ($c) => $c->where('name', 'like', $clientLike));
        }

        if ($request->filled('filter_vessel_email')) {
            $vesselLike = '%' . trim((string) $request->input('filter_vessel_email')) . '%';
            $query->where(function ($q) use ($vesselLike) {
                $q->where('nama_kapal', 'like', $vesselLike)
                    ->orWhere('voyage_no', 'like', $vesselLike)
                    ->orWhere('do_email_recipient', 'like', $vesselLike)
                    ->orWhereHas('shippingVendor', fn ($v) => $v->where('name', 'like', $vesselLike)->orWhere('pic_email', 'like', $vesselLike));
            });
        }

        $etaFrom = trim((string) $request->input('eta_from', ''));
        if ($etaFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $etaFrom)) {
            $query->whereDate('eta_date', '>=', $etaFrom);
        }

        $etaTo = trim((string) $request->input('eta_to', ''));
        if ($etaTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $etaTo)) {
            $query->whereDate('eta_date', '<=', $etaTo);
        }

        if ($request->filled('filter_nomor_do')) {
            $noDoLike = '%' . trim((string) $request->input('filter_nomor_do')) . '%';
            $query->where('nomor_do', 'like', $noDoLike);
        }

        if ($request->filled('filter_do_docs')) {
            $docFilter = strtoupper(trim((string) $request->input('filter_do_docs')));
            if ($docFilter === 'HAS_DOCS') {
                $query->whereHas('doDocuments');
            } elseif ($docFilter === 'NO_DOCS') {
                $query->whereDoesntHave('doDocuments');
            } elseif (in_array($docFilter, ['INVOICE_DO', 'VALID_DO', 'EXTENSION_INVOICE', 'EXTENSION_DO', 'OTHER'], true)) {
                $query->whereHas('doDocuments', fn ($d) => $d->where('doc_category', $docFilter));
            }
        }

        if ($request->filled('filter_payment_status')) {
            $payFilter = strtoupper(trim((string) $request->input('filter_payment_status')));
            if ($payFilter === 'NONE') {
                $query->whereDoesntHave('doPaymentRequests');
            } elseif ($payFilter === 'HAS_REQUEST') {
                $query->whereHas('doPaymentRequests');
            } elseif (in_array($payFilter, ['PENDING', 'APPROVED', 'PAID', 'REJECTED'], true)) {
                $query->whereHas('doPaymentRequests', fn ($p) => $p->where('status', $payFilter));
            } elseif ($payFilter === 'CLIENT_PAY') {
                $query->where(function ($q) {
                    $q->where('do_paid_by_customer_remark', true)
                        ->orWhereHas('doPaymentRequests', fn ($p) => $p->where('payment_option', 'CLIENT_PAY'));
                });
            }
        }

        if ($request->filled('status_do')) {
            $statusFilter = strtoupper(trim((string) $request->status_do));
            if ($statusFilter === 'RELEASED') {
                $query->where($applyDoReleasedScope);
            } elseif ($statusFilter === 'REQUESTED') {
                $query->where(function ($q) {
                    $q->whereIn('status_do', ['DO_REQUESTED', 'EMAIL_SENT', 'WAITING_INVOICE', 'WAITING_PAYMENT'])
                        ->orWhereNotNull('do_email_sent_at');
                })->where(function ($q) {
                    $q->whereNull('status_do')->orWhere('status_do', '!=', 'DO_RELEASED');
                });
            } elseif ($statusFilter === 'PENDING') {
                $query->where(function ($q) {
                    $q->whereNull('status_do')
                        ->orWhereIn('status_do', ['PENDING_REQUEST', 'DRAFT']);
                })->whereNull('do_email_sent_at');
            } elseif ($statusFilter === 'SPJM') {
                $query->where(function ($q) {
                    $q->where('spjm_received', true)->orWhere('customs_channel', 'MERAH');
                });
            }
        }

        if ($request->filled('eta_alert')) {
            Shipment::applyEtaAlertFilter($query, $request->query('eta_alert'));
        }

        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $shipments = $query->latest()->paginate($perPage)->withQueryString();
        $vendors = ShippingVendor::where('is_active', true)
            ->orderByRaw("CASE WHEN vendor_type = 'SHIPPING_LINE' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        $monitoringBase = Shipment::with(['client', 'shippingVendor', 'doExtensions'])
            ->whereNull('closed_at')
            ->whereNotIn('status_tahap', Shipment::DO_FINISHED_STAGES);

        $validDoSummary = [
            'expired_count' => (clone $monitoringBase)->whereNotNull('do_expired_at')->where('do_expired_at', '<', now())->count(),
            'critical_count' => (clone $monitoringBase)->whereNotNull('do_expired_at')->where('do_expired_at', '>=', now())->where('do_expired_at', '<=', now()->addDays(2))->count(),
            'warning_count' => (clone $monitoringBase)->whereNotNull('do_expired_at')->where('do_expired_at', '>', now()->addDays(2))->where('do_expired_at', '<=', now()->addDays(5))->count(),
            'missing_date_count' => (clone $monitoringBase)->where($applyDoReleasedScope)->whereNull('do_expired_at')->count(),
        ];

        $expiringDoAlerts = (clone $monitoringBase)
            ->whereNotNull('do_expired_at')
            ->where('do_expired_at', '<=', now()->addDays(5))
            ->orderBy('do_expired_at')
            ->limit(8)
            ->get();

        $etaMonitoring = Shipment::buildEtaAlertMonitoringData($activeStatuses, 8, function ($q) use ($request): void {
            if ($request->filled('vendor_id')) {
                $q->where('shipping_vendor_id', $request->vendor_id);
            }
            if ($request->filled('jenis')) {
                $jenis = strtoupper(trim((string) $request->jenis));
                if ($jenis === 'IMPORT') {
                    $q->whereIn('jenis_layanan', ['IMPORT_BC20', 'IMPORT_AIR']);
                } elseif ($jenis === 'EXPORT') {
                    $q->where('jenis_layanan', 'EKSPORT_BC30');
                }
            }
        });
        $etaAlertSummary = $etaMonitoring['summary'];
        $etaAlertShipments = $etaMonitoring['items'];

        $financeEmail = EmailAccount::where('code', 'finance')->where('is_active', true)->value('email_address');
        $doAccount = EmailAccount::where('code', 'do')->where('is_active', true)->first();
        $companyProfile = \App\Support\CompanyProfile::get();
        $doEmailHeaderDefault = ($companyProfile['name'] ?? 'PT AGUNG TRANS SOLUSINDO')
            . " - Divisi Delivery Order (DO) & Pelayaran\n"
            . ($companyProfile['address'] ?? 'Jakarta');
        $doEmailFooterDefault = $doAccount?->signature_html
            ? trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $doAccount->signature_html))))
            : ("Hormat kami,\nTim Delivery Order (DO) - " . ($companyProfile['name'] ?? 'PT AGUNG TRANS SOLUSINDO')
                . "\nHotline: " . ($companyProfile['phone'] ?? '-') . ' | Email: ' . ($doAccount?->email_address ?? ($companyProfile['email'] ?? '-')));

        $doBaseQuery = Shipment::query();
        $doWorkStatusCounts = [
            'all' => (clone $doBaseQuery)->count(),
            'draft' => (clone $doBaseQuery)->tap(static fn ($q) => Shipment::applyDoWorkStatusFilter($q, Shipment::WORK_STATUS_DRAFT))->count(),
            'proses' => (clone $doBaseQuery)->tap(static fn ($q) => Shipment::applyDoWorkStatusFilter($q, Shipment::WORK_STATUS_PROSES))->count(),
            'selesai' => (clone $doBaseQuery)->tap(static fn ($q) => Shipment::applyDoWorkStatusFilter($q, Shipment::WORK_STATUS_SELESAI))->count(),
        ];

        $doSummary = [
            'total_active' => $doWorkStatusCounts['all'],
            'released_count' => (clone $doBaseQuery)->where($applyDoReleasedScope)->count(),
            'pending_count' => (clone $doBaseQuery)->where(function ($q) {
                $q->whereNull('status_do')->orWhere('status_do', '!=', 'DO_RELEASED');
            })->where('status_tahap', '!=', 'DO_RELEASED')->count(),
            'spjm_count' => (clone $doBaseQuery)->where(function ($q) {
                $q->where('spjm_received', true)->orWhere('customs_channel', 'MERAH');
            })->count(),
            'alert_count' => (int) ($validDoSummary['expired_count'] + $validDoSummary['critical_count'] + $validDoSummary['warning_count']),
            'draft_count' => $doWorkStatusCounts['draft'],
            'proses_count' => $doWorkStatusCounts['proses'],
            'selesai_count' => $doWorkStatusCounts['selesai'],
        ];

        return view('core.do_index', compact(
            'shipments',
            'vendors',
            'financeEmail',
            'expiringDoAlerts',
            'validDoSummary',
            'doSummary',
            'doWorkStatusCounts',
            'etaAlertSummary',
            'etaAlertShipments',
            'doAccount',
            'doEmailHeaderDefault',
            'doEmailFooterDefault'
        ));
    }

    /**
     * Kirim Email DO dengan penerima bebas diedit, multi-CC bebas, subjek & body editable langsung,
     * serta auto-sync B/L dan ETA.
     */
    public function sendVendorEmail(string $id, Request $request, EmailCenterService $emailCenter)
    {
        if (!\Illuminate\Support\Facades\Gate::any(['do.process', 'do.manage'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengirim email DO.');
        }

        $shipment = Shipment::with(['shippingVendor', 'client', 'documents'])->findOrFail($id);

        $validated = $request->validate([
            'recipient_email' => 'nullable|email|max:160',
            'cc_finance' => 'nullable|boolean',
            'cc_email' => 'nullable|email|max:160',
            'cc_emails' => 'nullable|string|max:3000',
            'bcc_emails' => 'nullable|string|max:2000',
            'email_header' => 'nullable|string|max:5000',
            'email_subject' => 'nullable|string|max:255',
            'email_body' => 'nullable|string|max:15000',
            'email_footer' => 'nullable|string|max:5000',
            'bl_number' => 'nullable|string|max:100',
            'eta_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1500',
            'attachments.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,xlsx,xls,csv,txt,zip|max:15360',
        ]);

        $updates = [];
        if (!empty($validated['bl_number'])) {
            $updates['nomor_bl_awb'] = $validated['bl_number'];
        }
        if (!empty($validated['eta_date'])) {
            $updates['eta_date'] = $validated['eta_date'];
        }
        if (!empty($validated['recipient_email'])) {
            $updates['do_email_recipient'] = $validated['recipient_email'];
        }
        if (!empty($updates)) {
            $shipment->update($updates);
            $shipment->refresh();
        }

        $recipient = trim((string) (
            $validated['recipient_email']
            ?? $shipment->do_email_recipient
            ?? $shipment->shippingVendor?->pic_email
            ?? $shipment->shippingVendor?->email
            ?? ''
        ));

        if ($recipient === '') {
            return back()
                ->withErrors(['recipient_email' => 'Alamat email penerima wajib diisi.'])
                ->withInput();
        }

        $ccList = [];
        $defaultCcFinance = !$request->has('cc_emails');
        if ($request->boolean('cc_finance', $defaultCcFinance)) {
            $financeEmail = EmailAccount::where('code', 'finance')->where('is_active', true)->value('email_address');
            if ($financeEmail) {
                $ccList[] = strtolower(trim((string) $financeEmail));
            }
        }
        if (!empty($validated['cc_email'])) {
            $ccList[] = strtolower(trim((string) $validated['cc_email']));
        }
        if (!empty($validated['cc_emails'])) {
            $tokens = preg_split('/[\s,;]+/', trim((string) $validated['cc_emails']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($tokens as $token) {
                if (!filter_var($token, FILTER_VALIDATE_EMAIL)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'cc_emails' => "Alamat email CC tidak valid: {$token}",
                    ]);
                }
                $ccList[] = strtolower($token);
            }
        }

        $recipientLower = strtolower($recipient);
        $ccList = array_values(array_unique(array_filter(
            $ccList,
            fn (string $email): bool => $email !== '' && $email !== $recipientLower
        )));

        $subject = trim((string) ($validated['email_subject'] ?? ''));
        if ($subject === '') {
            $subject = "Permintaan Invoice DO & Konfirmasi ETA - B/L {$shipment->nomor_bl_awb} - " . ($shipment->client?->name ?? 'Klien');
        }

        $customBody = trim((string) ($validated['email_body'] ?? ''));
        $sanitizer = app(\App\Services\Email\HtmlSanitizerService::class);
        if ($customBody !== '') {
            $bodyContent = strip_tags($customBody) !== $customBody
                ? $sanitizer->sanitize($customBody)
                : nl2br(e($customBody));
            $bodyHtml = '<div style="line-height:1.65;">' . $bodyContent . '</div>';
        } else {
            $bodyHtml = '<p>Yth. ' . e($shipment->shippingVendor?->name ?? 'Agen Pelayaran') . ',</p>'
                . '<p>Mohon bantuannya untuk mengirimkan <strong>Invoice tagihan Delivery Order (DO)</strong> serta <strong>konfirmasi update ETA (Estimasi Waktu Tiba / Sandar) terbaru</strong> untuk pengapalan berikut:</p>'
                . '<ul><li><strong>No. B/L:</strong> ' . e($shipment->nomor_bl_awb ?? '-') . '</li>'
                . '<li><strong>Kapal / Voyage:</strong> ' . e($shipment->vessel_name ?? '-') . '</li>'
                . '<li><strong>ETA Tercatat:</strong> ' . e($shipment->eta_date?->format('d/m/Y H:i') ?? '-') . '</li>'
                . '<li><strong>Importir:</strong> ' . e($shipment->client?->name ?? '-') . '</li></ul>'
                . '<p>Mohon rincian invoice resmi beserta nomor rekening pelayaran serta jadwal ETA terbaru kapal agar kami dapat segera memproses pelunasan sebelum masa Free Time berakhir.</p>'
                . (!empty($validated['notes']) ? '<p><strong>Catatan:</strong> ' . nl2br(e($validated['notes'])) . '</p>' : '');
        }

        // Kirim tepat 1 email resmi via Email Center (jika akun DO aktif & recipient tersedia), fallback ke workflowService jika perlu
        $doAccount = EmailAccount::where('code', 'do')->where('is_active', true)->first();
        $rawAttachments = $request->boolean('attach_do_letter', false)
            ? $this->buildDoRequestPdfAttachments($shipment, 'Surat_Permohonan_DO_')
            : [];
        $uploadedFiles = array_values(array_filter((array) $request->file('attachments', []), fn ($f) => $f instanceof \Illuminate\Http\UploadedFile && $f->isValid()));
        $bccList = $emailCenter->normalizeEmailList($validated['bcc_emails'] ?? '');
        $customHeader = trim((string) ($validated['email_header'] ?? ''));
        $customFooter = trim((string) ($validated['email_footer'] ?? ''));

        $emailSent = false;
        $emailError = null;
        if ($doAccount && $recipient !== '') {
            try {
                $emailCenter->compose($request->user(), $doAccount, [
                    'to' => [$recipient],
                    'cc' => $ccList,
                    'bcc' => $bccList,
                    'subject' => $subject,
                    'email_header' => $customHeader,
                    'body_html' => $bodyHtml,
                    'body_text' => $customBody !== '' ? $sanitizer->toPlainText($bodyHtml) : null,
                    'email_footer' => $customFooter,
                    'shipment_id' => $shipment->id,
                    'append_signature' => $customFooter === '',
                    'raw_attachments' => $rawAttachments,
                ], $uploadedFiles);
                $shipment->update([
                    'status_do' => 'EMAIL_SENT',
                    'status_tahap' => 'DO_PROCESSING',
                    'do_requested_at' => $shipment->do_requested_at ?? now(),
                    'do_email_sent_at' => now(),
                ]);
                $emailSent = true;
            } catch (\Throwable $e) {
                Log::warning('DO Email Center compose fallback: ' . $e->getMessage());
                $fallbackRes = $this->workflowService->sendVendorEmailForDo(
                    $shipment,
                    $recipient,
                    $validated['notes'] ?? null,
                    [
                        'cc' => $ccList,
                        'header' => $customHeader,
                        'subject' => $subject,
                        'body' => $customBody !== '' ? $customBody : null,
                        'footer' => $customFooter,
                        'attachments' => $uploadedFiles,
                    ]
                );
                $emailSent = (bool) ($fallbackRes['email_sent'] ?? false);
                $emailError = $fallbackRes['email_error'] ?? $e->getMessage();
            }
        } else {
            $fallbackRes = $this->workflowService->sendVendorEmailForDo(
                $shipment,
                $recipient,
                $validated['notes'] ?? null,
                [
                    'cc' => $ccList,
                    'header' => $customHeader,
                    'subject' => $subject,
                    'body' => $customBody !== '' ? $customBody : null,
                    'footer' => $customFooter,
                    'attachments' => $uploadedFiles,
                ]
            );
            $emailSent = (bool) ($fallbackRes['email_sent'] ?? false);
            $emailError = $fallbackRes['email_error'] ?? null;
        }

        try {
            $kpi = app(WorkflowStepKpiService::class);
            $actorId = $request->user()?->id ? (string) $request->user()->id : null;
            $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_01_INTAKE_DRAFT', $actorId, 'Data draft & B/L terkonfirmasi.');
            if ($emailSent) {
                $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_03_REQUEST_INV_DO', $actorId, "Permintaan Invoice DO dikirim ke {$recipient}.");
                $kpi->startStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_04_UPLOAD_INV_DO', $actorId, 'Menunggu Invoice DO dari pelayaran.', ShipmentStepLog::STATUS_WAITING_EXTERNAL);
            } else {
                $kpi->startStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_03_REQUEST_INV_DO', $actorId, 'Permintaan DO dicatat (email gagal terkirim: ' . ($emailError ?: 'SMTP error') . ').');
            }
        } catch (\Throwable) {
        }

        $ccNote = !empty($ccList) ? ' (CC: ' . implode(', ', $ccList) . ')' : '';

        if ($emailSent) {
            return back()->with('success', "Email DO dikirim ke {$recipient}{$ccNote} untuk B/L {$shipment->nomor_bl_awb}. Status diperbarui ke DO_PROCESSING.");
        }

        return back()->with('warning', "Permintaan DO untuk B/L {$shipment->nomor_bl_awb} dicatat, NAMUN email ke {$recipient} gagal dikirim (" . ($emailError ?: 'cek konfigurasi SMTP/EmailAccount DO') . ').');
    }

    /**
     * Step 2 Tim DO: Cek / Simpan Akun Pelayaran Customer (Shipping Line Portal Account per Customer).
     */
    public function storeShippingAccountCheck(string $id, Request $request)
    {
        if (!\Illuminate\Support\Facades\Gate::any(['do.process', 'do.manage'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk verifikasi akun pelayaran.');
        }

        $validated = $request->validate([
            'account_status' => 'required|in:AVAILABLE,MISSING_NEED_REG,NOT_REQUIRED',
            'shipping_line_name' => 'required|string|max:120',
            'account_code' => 'nullable|string|max:80',
            'account_email' => 'nullable|email|max:150',
            'notes' => 'nullable|string|max:500',
        ]);

        $shipment = Shipment::with(['client', 'shippingVendor'])->findOrFail($id);
        $actorId = $request->user()?->id;

        if ($shipment->client_id) {
            ClientShippingAccount::updateOrCreate(
                [
                    'client_id' => $shipment->client_id,
                    'shipping_line_name' => trim($validated['shipping_line_name']),
                ],
                [
                    'shipping_vendor_id' => $shipment->shipping_vendor_id,
                    'account_code' => $validated['account_code'] ?? null,
                    'account_email' => $validated['account_email'] ?? null,
                    'account_status' => $validated['account_status'] === 'MISSING_NEED_REG' ? 'PENDING_REG' : 'ACTIVE',
                    'verified_at' => $validated['account_status'] === 'AVAILABLE' ? now() : null,
                    'verified_by_user_id' => $actorId,
                    'notes' => $validated['notes'] ?? null,
                ]
            );
        }

        $shipment->update([
            'do_shipping_account_status' => $validated['account_status'],
            'do_shipping_account_checked_at' => now(),
            'do_shipping_account_checked_by_id' => $actorId,
        ]);

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DO_SHIPPING_ACCOUNT_CHECKED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DO_PROCESSING',
            'actor_id' => $actorId,
            'note' => "Cek Akun Pelayaran [{$validated['shipping_line_name']}]: {$validated['account_status']}"
                . (!empty($validated['account_code']) ? " (ID: {$validated['account_code']})" : ''),
            'created_at' => now(),
        ]);

        try {
            $kpi = app(WorkflowStepKpiService::class);
            $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_01_INTAKE_DRAFT', $actorId ? (string) $actorId : null);
            $kpi->completeStep(
                $shipment,
                ShipmentStepLog::TRACK_DO,
                'DO_02_CHECK_SHIPPING_ACCOUNT',
                $actorId ? (string) $actorId : null,
                "Akun Pelayaran {$validated['shipping_line_name']}: {$validated['account_status']}."
            );
        } catch (\Throwable) {
        }

        return back()->with('success', "Status akun pelayaran customer [{$validated['shipping_line_name']}] diperbarui: {$validated['account_status']}.");
    }

    /**
     * Edit ETA Kapal langsung oleh Tim DO (sekalian recalculate Free Time Demurrage).
     */
    public function updateEta(string $id, Request $request)
    {
        if (!\Illuminate\Support\Facades\Gate::any(['do.process', 'do.manage'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk memperbarui ETA.');
        }

        $validated = $request->validate([
            'eta_date' => 'required|date',
            'notes' => 'nullable|string|max:255',
        ]);

        $shipment = Shipment::findOrFail($id);
        $oldEta = $shipment->eta_date;
        $newEta = \Carbon\Carbon::parse($validated['eta_date']);
        $updates = ['eta_date' => $newEta];

        if ($shipment->free_time_expired_at && $oldEta) {
            $freeDaysOffset = $oldEta->diffInDays($shipment->free_time_expired_at, false);
            $newFreeTime = $newEta->copy()->addDays($freeDaysOffset);
            $updates['free_time_expired_at'] = $newFreeTime;
        } elseif (!$shipment->free_time_expired_at) {
            $defaultFreeDays = (int) (\App\Models\SystemSetting::get('demurrage_threshold_config', [])['default_free_time_days'] ?? 5);
            $newFreeTime = $newEta->copy()->addDays($defaultFreeDays);
            $updates['free_time_expired_at'] = $newFreeTime;
        }

        $shipment->update($updates);

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DO_ETA_UPDATED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DO_PROCESSING',
            'actor_id' => $request->user()?->id,
            'note' => 'ETA diperbarui ke ' . $shipment->eta_date?->format('d/m/Y H:i')
                . ($shipment->free_time_expired_at ? ' (Free Time s/d ' . $shipment->free_time_expired_at->format('d/m/Y') . ')' : '')
                . (!empty($validated['notes']) ? " - {$validated['notes']}" : ''),
            'created_at' => now(),
        ]);

        try {
            app(\App\Services\Todo\DailyRoleTodoService::class)->syncHighEtaAlertsToTodos(now(), $request->user());
        } catch (\Throwable) {
        }

        return back()->with('success', "ETA {$shipment->project_no} berhasil diperbarui ke " . $shipment->eta_date?->format('d/m/Y H:i') . '.');
    }

    /**
     * Sinkronisasi ETA Kapal/Penerbangan langsung dari Sistem API ETA (Live Radar & Vessel/Flight Telemetry) oleh Tim DO.
     */
    public function syncEtaFromApi(string $id, LiveRadarTrackingService $radarService)
    {
        if (!\Illuminate\Support\Facades\Gate::any(['do.process', 'do.manage'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk sinkronisasi API ETA.');
        }

        $shipment = Shipment::with('shippingVendor')->findOrFail($id);
        $oldEta = $shipment->eta_date ? $shipment->eta_date->copy() : null;

        $result = $radarService->detectArrival($shipment);
        $shipment->refresh();

        $resolvedEta = $shipment->eta_date;
        if (!$resolvedEta && !empty($result['eta_date'])) {
            $resolvedEta = \Carbon\Carbon::parse($result['eta_date']);
        } elseif (!$resolvedEta && !empty($result['actual_arrival_date'])) {
            $resolvedEta = \Carbon\Carbon::parse($result['actual_arrival_date']);
        }

        if ($resolvedEta) {
            $updates = ['eta_date' => $resolvedEta];
            if ($shipment->free_time_expired_at && $oldEta) {
                $freeDaysOffset = $oldEta->diffInDays($shipment->free_time_expired_at, false);
                $updates['free_time_expired_at'] = $resolvedEta->copy()->addDays($freeDaysOffset);
            } elseif (!$shipment->free_time_expired_at) {
                $defaultFreeDays = (int) (\App\Models\SystemSetting::get('demurrage_threshold_config', [])['default_free_time_days'] ?? 5);
                $updates['free_time_expired_at'] = $resolvedEta->copy()->addDays($defaultFreeDays);
            }
            $shipment->update($updates);
            $shipment->refresh();
        }

        $source = (string) ($result['source'] ?? 'Sistem API ETA');
        $etaFormatted = $shipment->eta_date?->format('d/m/Y H:i') ?? ($result['eta_display'] ?? 'TBA');

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DO_ETA_SYNCED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DO_PROCESSING',
            'actor_id' => auth()->id(),
            'note' => "Sinkronisasi API ETA ke {$etaFormatted} via {$source}.",
            'created_at' => now(),
        ]);

        try {
            app(\App\Services\Todo\DailyRoleTodoService::class)->syncHighEtaAlertsToTodos(now(), request()->user());
        } catch (\Throwable) {
        }

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "ETA berhasil disinkronkan via {$source}.",
                'data' => [
                    'eta_date' => $shipment->eta_date?->format('Y-m-d H:i'),
                    'eta_input' => $shipment->eta_date?->format('Y-m-d\TH:i') ?? '',
                    'eta_display' => $etaFormatted,
                    'free_time_expired_at' => $shipment->free_time_expired_at?->format('d/m/Y'),
                    'source' => $source,
                    'explanation' => $result['explanation'] ?? '',
                ],
            ]);
        }

        return back()->with('success', "ETA {$shipment->project_no} berhasil disinkronkan dari API ({$source}) ke {$etaFormatted}.");
    }

    /**
     * Upload fleksibel semua dokumen DO (tanpa batas format penamaan kaku).
     */
    public function uploadDocument(string $id, Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:180',
            'doc_category' => 'nullable|in:INVOICE_DO,VALID_DO,EXTENSION_INVOICE,EXTENSION_DO,OTHER',
            'do_extension_id' => 'nullable|uuid',
            'do_expired_at' => 'nullable|date',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,xlsx,xls|max:15360',
        ]);

        $shipment = Shipment::findOrFail($id);
        $file = $request->file('file');
        $path = $file->store("shipments/{$shipment->id}/do_docs", 'private');
        $category = $validated['doc_category'] ?? DoDocument::CATEGORY_OTHER;

        $doDoc = DoDocument::create([
            'shipment_id' => $shipment->id,
            'title' => $validated['title'],
            'doc_category' => $category,
            'do_extension_id' => $validated['do_extension_id'] ?? null,
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'file_size_kb' => (int) max(1, round($file->getSize() / 1024)),
            'uploaded_by_user_id' => $request->user()?->id,
        ]);

        if (!empty($validated['do_expired_at']) && in_array($category, [DoDocument::CATEGORY_VALID_DO, DoDocument::CATEGORY_EXT_DO], true)) {
            $newExp = \Carbon\Carbon::parse($validated['do_expired_at']);
            $shipmentUpdates = ['do_expired_at' => $newExp];
            if ($shipment->status_do !== 'DO_RELEASED') {
                $shipmentUpdates['status_do'] = 'DO_RELEASED';
            }
            if (!in_array((string) $shipment->status_tahap, ['DO_RELEASED', 'TRAFFIC_HOLD', 'TRAFFIC_SPPB', 'SPPB_RELEASED', 'NPE_ISSUED', 'TRAFFIC_GATE_OUT', 'GATE_OUT', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED'], true)) {
                $shipmentUpdates['status_tahap'] = 'DO_RELEASED';
            }
            $shipment->update($shipmentUpdates);

            \App\Models\ShipmentDocument::updateOrCreate(
                ['shipment_id' => $shipment->id, 'jenis_dokumen' => 'DO_ORIGINAL'],
                [
                    'status' => 'VERIFIED',
                    'nama_file' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'verified_at' => now(),
                    'is_current' => true,
                ]
            );
        } elseif (in_array($category, [DoDocument::CATEGORY_INVOICE_DO, DoDocument::CATEGORY_EXT_INVOICE], true) && $shipment->status_do !== 'DO_RELEASED') {
            $shipment->update(['status_do' => 'INVOICE_RECEIVED']);
        }

        $actorId = $request->user()?->id ? (string) $request->user()->id : null;
        if ($category === DoDocument::CATEGORY_INVOICE_DO) {
            try {
                app(WorkflowStepKpiService::class)->completeStep(
                    $shipment,
                    ShipmentStepLog::TRACK_DO,
                    'DO_04_UPLOAD_INV_DO',
                    $actorId,
                    "Invoice DO diunggah: {$validated['title']}."
                );
            } catch (\Throwable) {
            }
        } elseif ($category === DoDocument::CATEGORY_VALID_DO) {
            try {
                app(WorkflowStepKpiService::class)->completeStep(
                    $shipment,
                    ShipmentStepLog::TRACK_DO,
                    'DO_07_UPLOAD_VALID_DO',
                    $actorId,
                    "Valid DO diunggah: {$validated['title']}."
                );
            } catch (\Throwable) {
            }
        } elseif ($category === DoDocument::CATEGORY_EXT_INVOICE) {
            if (!empty($validated['do_extension_id'])) {
                DoExtension::where('shipment_id', $shipment->id)
                    ->where('id', $validated['do_extension_id'])
                    ->update([
                        'invoice_file_path' => $path,
                        'status' => 'INVOICE_UPLOADED',
                    ]);
            }
            try {
                $kpi = app(WorkflowStepKpiService::class);
                $kpi->completeStep(
                    $shipment,
                    ShipmentStepLog::TRACK_DO,
                    'DO_04_UPLOAD_INV_DO',
                    $actorId,
                    "Invoice perpanjangan DO diunggah: {$validated['title']}.",
                    false
                );
                $kpi->incrementRevision(
                    $shipment,
                    ShipmentStepLog::TRACK_DO,
                    'DO_05_REQUEST_PAYMENT',
                    "Menyiapkan pengajuan pembayaran perpanjangan DO: {$validated['title']}.",
                    $actorId,
                    true
                );
                $kpi->startStep(
                    $shipment,
                    ShipmentStepLog::TRACK_DO,
                    'DO_05_REQUEST_PAYMENT',
                    $actorId,
                    "Menyiapkan pengajuan pembayaran perpanjangan DO: {$validated['title']}."
                );
            } catch (\Throwable) {
            }
        } elseif ($category === DoDocument::CATEGORY_EXT_DO && !empty($validated['do_extension_id'])) {
            DoExtension::where('shipment_id', $shipment->id)
                ->where('id', $validated['do_extension_id'])
                ->update([
                    'valid_do_file_path' => $path,
                ]);
        }

        return back()->with('success', "Dokumen DO [{$validated['title']}] berhasil diunggah.");
    }

    /**
     * Unduh / Pratinjau aman berkas DO per item dari disk private.
     */
    public function downloadDocument(string $id, string $docId)
    {
        Gate::authorize('do.view');

        $doc = DoDocument::where('shipment_id', $id)->findOrFail($docId);
        if (empty($doc->file_path) || !Storage::disk('private')->exists($doc->file_path)) {
            abort(404, 'Berkas dokumen DO tidak ditemukan.');
        }

        $disk = Storage::disk('private');
        $fullPath = $disk->path($doc->file_path);
        $rawName = $doc->original_filename ?: basename($doc->file_path);
        $safeName = preg_replace('/[\r\n"\\\\]+/', '_', basename((string) $rawName)) ?: 'do-document';
        $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
        $safeInline = [
            'pdf' => ['application/pdf'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
        ];

        $detectedMime = '';
        try {
            if (class_exists(\finfo::class) && is_file($fullPath) && is_readable($fullPath)) {
                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $detectedMime = strtolower((string) (@$finfo->file($fullPath) ?: ''));
            }
        } catch (\Throwable) {
            $detectedMime = '';
        }

        if (isset($safeInline[$ext]) && in_array($detectedMime, $safeInline[$ext], true)) {
            return response()->file($fullPath, [
                'Content-Type' => $safeInline[$ext][0],
                'Content-Disposition' => 'inline; filename="' . $safeName . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        return response()->download($fullPath, $safeName, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Download All seluruh dokumen DO tergabung dalam 1 PDF bundel.
     */
    public function downloadAllPdf(string $id)
    {
        Gate::authorize('do.view');

        $shipment = Shipment::with(['client', 'shippingVendor', 'doDocuments', 'documents'])->findOrFail($id);
        $bundleItems = [];

        foreach ($shipment->doDocuments as $dd) {
            $bundleItems[] = $this->prepareBundleEntry($dd->title, $dd->original_filename, $dd->file_path, $dd->created_at?->format('d/m/Y H:i') ?? '-');
        }

        foreach ($shipment->documents->whereIn('jenis_dokumen', ['DO_ORIGINAL', 'BL_AWB', 'SPPB', 'SPJM']) as $sd) {
            if (!empty($sd->file_path)) {
                $bundleItems[] = $this->prepareBundleEntry(
                    $sd->title_label ?? $sd->jenis_dokumen,
                    $sd->nama_file ?? basename($sd->file_path),
                    $sd->file_path,
                    $sd->created_at?->format('d/m/Y H:i') ?? '-'
                );
            }
        }

        $pdf = Pdf::loadView('pdf.do_consolidated_bundle', compact('shipment', 'bundleItems'))->setPaper('a4');

        return $pdf->download("DO-ALL-{$shipment->project_no}.pdf");
    }

    protected function prepareBundleEntry(string $title, string $filename, string $filePath, string $uploadedAt): array
    {
        $ext = strtolower(pathinfo($filename ?: $filePath, PATHINFO_EXTENSION));
        $fullPath = Storage::disk('private')->exists($filePath) ? Storage::disk('private')->path($filePath) : null;

        $entry = [
            'title' => $title,
            'filename' => $filename,
            'uploaded_at' => $uploadedAt,
            'kind' => 'other',
            'data_uri' => null,
            'extracted_text' => null,
        ];

        if ($fullPath && in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $mime = $ext === 'jpg' ? 'jpeg' : $ext;
            $raw = @file_get_contents($fullPath);
            if ($raw !== false) {
                $entry['kind'] = 'image';
                $entry['data_uri'] = 'data:image/' . $mime . ';base64,' . base64_encode($raw);
            }
        } elseif ($fullPath && $ext === 'pdf' && class_exists(\Smalot\PdfParser\Parser::class)) {
            $entry['kind'] = 'pdf';
            try {
                $parser = new \Smalot\PdfParser\Parser();
                $parsed = $parser->parseFile($fullPath);
                $text = trim($parsed->getText());
                $entry['extracted_text'] = $text !== '' ? Str::limit($text, 3500) : 'Dokumen PDF (gambar/scan terlampir di arsip digital GENIE).';
            } catch (\Throwable) {
                $entry['extracted_text'] = 'Berkas PDF terlampir di arsip digital GENIE.';
            }
        }

        return $entry;
    }

    /**
     * Pengajuan Pembayaran DO:
     * Opsi 1 (FINANCE_PAY): Masuk antrian Approval Finance.
     * Opsi 2 (CLIENT_PAY): Dikirim via link portal agar Client bayar langsung & upload bukti transfer.
     */
    /**
     * Step 5 Tim DO: Pengajuan Pembayaran DO ke Finance atau Customer + attachment Inv DO & remark.
     */
    public function storePaymentRequest(string $id, Request $request, EmailCenterService $emailCenter)
    {
        $validated = $request->validate([
            'payment_option' => 'required|in:FINANCE_PAY,CLIENT_PAY',
            'amount_idr' => 'required|numeric|min:1',
            'vendor_name' => 'nullable|string|max:160',
            'bank_account_info' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'paid_by_remark' => 'nullable|string|max:255',
            'recipient_email' => 'nullable|email|max:160',
            'cc_emails' => 'nullable|string|max:2000',
            'email_header' => 'nullable|string|max:5000',
            'email_subject' => 'nullable|string|max:255',
            'email_body' => 'nullable|string|max:15000',
            'email_footer' => 'nullable|string|max:5000',
            'existing_do_document_id' => 'nullable|uuid',
            'is_extension' => 'nullable|boolean',
            'do_extension_id' => 'nullable|uuid',
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'attachments.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,xlsx,xls,csv,txt,zip|max:15360',
        ]);

        $shipment = Shipment::with(['client', 'shippingVendor'])->findOrFail($id);
        $isExtension = $request->boolean('is_extension');
        $extId = $validated['do_extension_id'] ?? null;

        $invoicePath = null;
        $invoiceFilename = null;
        $invoiceMime = null;

        if ($request->hasFile('invoice_file')) {
            $uploadedInv = $request->file('invoice_file');
            $invoicePath = $uploadedInv->store("shipments/{$shipment->id}/do_payments", 'private');
            $invoiceFilename = $uploadedInv->getClientOriginalName();
            $invoiceMime = $uploadedInv->getClientMimeType();

            DoDocument::create([
                'shipment_id' => $shipment->id,
                'title' => ($isExtension ? 'Invoice Perpanjangan DO - ' : 'Invoice DO Pelayaran - ') . ($shipment->nomor_bl_awb ?? $shipment->project_no),
                'doc_category' => $isExtension ? DoDocument::CATEGORY_EXT_INVOICE : DoDocument::CATEGORY_INVOICE_DO,
                'do_extension_id' => $extId,
                'original_filename' => $invoiceFilename,
                'file_path' => $invoicePath,
                'mime_type' => $invoiceMime,
                'file_size_kb' => (int) max(1, round($uploadedInv->getSize() / 1024)),
                'uploaded_by_user_id' => $request->user()?->id,
            ]);
        } elseif (!empty($validated['existing_do_document_id'])) {
            $existingDoc = DoDocument::where('shipment_id', $shipment->id)->find($validated['existing_do_document_id']);
            if ($existingDoc && !empty($existingDoc->file_path)) {
                $invoicePath = $existingDoc->file_path;
                $invoiceFilename = $existingDoc->original_filename ?: basename($invoicePath);
                $invoiceMime = $existingDoc->mime_type;
            }
        }

        $isClientPay = $validated['payment_option'] === DoPaymentRequest::OPTION_CLIENT_PAY;
        $explicitRemark = trim((string) ($validated['paid_by_remark'] ?? ''));
        $shipmentPayUpdates = [];
        if ($shipment->status_do !== 'DO_RELEASED') {
            $shipmentPayUpdates['status_do'] = 'PAYMENT_SUBMITTED';
        }
        if ($isClientPay) {
            $remark = $explicitRemark !== '' ? $explicitRemark : 'DO DIBAYAR LANGSUNG OLEH CUSTOMER (BUKAN REMBES FINANCE)';
            $shipmentPayUpdates['do_paid_by_customer_remark'] = true;
        } else {
            $remark = $explicitRemark !== '' ? $explicitRemark : 'DIBAYAR OLEH FINANCE';
        }
        if (!empty($shipmentPayUpdates)) {
            $shipment->update($shipmentPayUpdates);
        }

        $paymentReq = DoPaymentRequest::create([
            'shipment_id' => $shipment->id,
            'request_no' => DoPaymentRequest::generateRequestNo(),
            'payment_option' => $validated['payment_option'],
            'amount_idr' => (float) $validated['amount_idr'],
            'vendor_name' => $validated['vendor_name'] ?? $shipment->shippingVendor?->name,
            'bank_account_info' => $validated['bank_account_info'] ?? null,
            'invoice_file_path' => $invoicePath,
            'status' => $isClientPay ? 'AWAITING_CLIENT_PROOF' : 'PENDING',
            'notes' => $validated['notes'] ?? null,
            'paid_by_remark' => $remark,
            'is_extension' => $isExtension,
            'do_extension_id' => $extId,
            'requested_by_user_id' => $request->user()?->id,
        ]);

        if ($extId) {
            DoExtension::where('shipment_id', $shipment->id)
                ->where('id', $extId)
                ->update([
                    'do_payment_request_id' => $paymentReq->id,
                    'invoice_file_path' => $invoicePath ?: \Illuminate\Support\Facades\DB::raw('invoice_file_path'),
                    'status' => 'PAYMENT_PENDING',
                ]);
        }

        $storedAttachments = [];
        if ($invoicePath && Storage::disk('private')->exists($invoicePath)) {
            $storedAttachments[] = [
                'disk' => 'private',
                'path' => $invoicePath,
                'filename' => $invoiceFilename ?: ('Invoice_DO_' . $paymentReq->request_no . '.pdf'),
                'mime_type' => $invoiceMime ?: 'application/pdf',
            ];
        }

        $doAccount = EmailAccount::where('code', 'do')->where('is_active', true)->first();
        $financeEmail = EmailAccount::where('code', 'finance')->where('is_active', true)->value('email_address');
        $extraCcs = $emailCenter->normalizeEmailList($validated['cc_emails'] ?? '');
        $extraPayUploads = array_values(array_filter((array) $request->file('attachments', []), fn ($f) => $f instanceof \Illuminate\Http\UploadedFile && $f->isValid()));
        $payHeader = trim((string) ($validated['email_header'] ?? ''));
        $payFooter = trim((string) ($validated['email_footer'] ?? ''));
        $payCustomSubject = trim((string) ($validated['email_subject'] ?? ''));
        $payCustomBody = trim((string) ($validated['email_body'] ?? ''));
        $actorId = $request->user()?->id ? (string) $request->user()->id : null;

        try {
            $kpi = app(WorkflowStepKpiService::class);
            if ($invoicePath) {
                $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_04_UPLOAD_INV_DO', $actorId, 'Invoice DO dimasukkan.', false);
            }
            if ($isExtension) {
                $kpi->incrementRevision($shipment, ShipmentStepLog::TRACK_DO, 'DO_05_REQUEST_PAYMENT', "Pengajuan pembayaran perpanjangan DO ({$validated['payment_option']}): {$remark}", $actorId, false);
                $kpi->incrementRevision($shipment, ShipmentStepLog::TRACK_DO, 'DO_06_AWAIT_PAYMENT', "Menunggu pembayaran perpanjangan DO ({$validated['payment_option']}).", $actorId, true);
            }
            $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_05_REQUEST_PAYMENT', $actorId, "Request pembayaran DO ({$validated['payment_option']}): {$remark}");
            $kpi->startStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_06_AWAIT_PAYMENT', $actorId, "Menunggu pembayaran ({$validated['payment_option']}).", ShipmentStepLog::STATUS_WAITING_EXTERNAL);
        } catch (\Throwable) {
        }

        if ($isClientPay) {
            if (empty($shipment->portal_token) || ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast())) {
                $shipment->generatePortalToken(30);
                $shipment->refresh();
            }

            $portalUrl = route('portal.track', $shipment->portal_token) . '#do-payment';
            $recipient = trim((string) ($validated['recipient_email'] ?? $shipment->client?->email ?? ''));
            $ccMerged = array_values(array_unique(array_filter(array_merge(
                $financeEmail ? [strtolower(trim($financeEmail))] : [],
                $extraCcs
            ), fn ($e) => $e !== '' && strtolower($e) !== strtolower($recipient))));

            $emailSent = false;
            $emailError = null;
            if (!$doAccount) {
                $emailError = 'Akun email Divisi DO belum aktif.';
            } elseif ($recipient === '') {
                $emailError = 'Alamat email customer tujuan belum diisi.';
            } else {
                try {
                    $labelType = $isExtension ? 'Perpanjangan DO' : 'Penebusan DO';
                    $bodyHtml = $payCustomBody !== ''
                        ? '<div style="background:#fff7ed;border-left:4px solid #ea580c;padding:10px 14px;border-radius:8px;margin-bottom:14px;">'
                            . '<strong>REMARK PENTING:</strong> ' . e($remark) . '</div>'
                            . '<div style="line-height:1.65;">' . nl2br(e($payCustomBody)) . '</div>'
                            . '<p style="margin-top:12px;"><a href="' . e($portalUrl) . '" style="display:inline-block;background:#0284c7;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:bold;">Unggah Bukti Transfer DO di Portal</a></p>'
                        : '<div style="background:#fff7ed;border-left:4px solid #ea580c;padding:12px 14px;border-radius:8px;margin-bottom:14px;">'
                        . '<strong>REMARK PENTING:</strong> ' . e($remark)
                        . '<br><span style="font-size:12px;color:#7c2d12;">Finance di-CC pada email ini sebagai pencatatan bahwa tagihan DO ini dibayar langsung oleh Customer.</span></div>'
                        . '<p>Mohon lakukan pembayaran ' . e($labelType) . ' pelayaran sebesar <strong>Rp ' . number_format((float) $paymentReq->amount_idr, 0, ',', '.') . '</strong> untuk proyek <strong>' . e($shipment->project_no) . '</strong> (No. B/L: <strong>' . e($shipment->nomor_bl_awb ?? '-') . '</strong>).</p>'
                        . '<p><strong>Vendor Pelayaran:</strong> ' . e($paymentReq->vendor_name ?? '-') . '<br>'
                        . '<strong>Info Rekening Transfer:</strong> ' . e($paymentReq->bank_account_info ?? '-') . '</p>'
                        . (!empty($paymentReq->notes) ? '<p><strong>Catatan:</strong> ' . nl2br(e($paymentReq->notes)) . '</p>' : '')
                        . (!empty($storedAttachments) ? '<p><strong>Lampiran:</strong> Invoice DO Pelayaran terlampir pada email ini.</p>' : '')
                        . '<p><a href="' . e($portalUrl) . '" style="display:inline-block;background:#0284c7;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:bold;">Unggah Bukti Transfer DO di Portal</a></p>'
                        . '<p style="font-size:12px;">Tautan langsung: <a href="' . e($portalUrl) . '">' . e($portalUrl) . '</a></p>';

                    $emailCenter->compose($request->user(), $doAccount, [
                        'to' => [$recipient],
                        'cc' => $ccMerged,
                        'subject' => $payCustomSubject !== '' ? $payCustomSubject : "[REMARK: DO DIBAYAR CUSTOMER] Permintaan Bayar {$labelType} {$shipment->project_no} - {$paymentReq->request_no}",
                        'email_header' => $payHeader,
                        'body_html' => $bodyHtml,
                        'email_footer' => $payFooter,
                        'shipment_id' => $shipment->id,
                        'append_signature' => $payFooter === '',
                        'stored_attachments' => $storedAttachments,
                    ], $extraPayUploads);
                    $paymentReq->update(['email_sent_at' => now()]);
                    $emailSent = true;
                } catch (\Throwable $e) {
                    $emailError = $e->getMessage();
                    Log::warning('DO client payment notification fallback: ' . $emailError);
                }
            }

            ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'process_code' => 'DO_PAYMENT_CLIENT_REQUESTED',
                'from_status' => $shipment->status_tahap,
                'to_status' => $shipment->status_tahap ?? 'DO_PROCESSING',
                'actor_id' => $request->user()?->id,
                'note' => "Pengajuan bayar DO oleh Customer {$paymentReq->request_no} (Rp " . number_format((float) $paymentReq->amount_idr, 0, ',', '.') . ") • Remark: {$remark}" . ($emailSent ? '' : " [EMAIL GAGAL: {$emailError}]"),
                'created_at' => now(),
            ]);

            if ($emailSent) {
                return back()->with('success', "Pengajuan Pembayaran DO Opsi 2 (Bayar Customer + Remark & Lampiran Inv DO) {$paymentReq->request_no} dikirim ke {$recipient} (CC Finance). Portal: {$portalUrl}");
            }

            return back()->with('warning', "Pengajuan Pembayaran DO Opsi 2 {$paymentReq->request_no} tersimpan, NAMUN email gagal dikirim ke {$recipient} ({$emailError}). Portal: {$portalUrl}");
        }

        // Opsi 1 (FINANCE_PAY): kirim email notifikasi + attachment Invoice DO ke akun Finance bila aktif
        $finEmailSent = false;
        $finEmailError = null;
        if (!$doAccount || !$financeEmail) {
            $finEmailError = !$doAccount ? 'Akun email Divisi DO belum aktif.' : 'Alamat email Divisi Finance belum aktif.';
        } else {
            try {
                $labelType = $isExtension ? 'Perpanjangan DO' : 'Penebusan DO';
                $finBody = $payCustomBody !== ''
                    ? '<div style="line-height:1.65;">' . nl2br(e($payCustomBody)) . '</div>'
                        . '<p style="margin-top:12px;"><a href="' . e(route('finance.approvals')) . '" style="display:inline-block;background:#059669;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:bold;">Buka Antrian Approval Finance</a></p>'
                    : '<p>Yth. <strong>Tim Finance</strong>,</p>'
                    . '<p>Mohon persetujuan &amp; pembayaran tagihan ' . e($labelType) . ' untuk proyek <strong>' . e($shipment->project_no) . '</strong> (No. B/L: <strong>' . e($shipment->nomor_bl_awb ?? '-') . '</strong>):</p>'
                    . '<ul><li><strong>No. Request:</strong> ' . e($paymentReq->request_no) . '</li>'
                    . '<li><strong>Pelayaran:</strong> ' . e($paymentReq->vendor_name ?? '-') . '</li>'
                    . '<li><strong>Nominal:</strong> Rp ' . number_format((float) $paymentReq->amount_idr, 0, ',', '.') . '</li>'
                    . '<li><strong>Rekening Tujuan:</strong> ' . e($paymentReq->bank_account_info ?? '-') . '</li></ul>'
                    . (!empty($paymentReq->notes) ? '<p><strong>Catatan DO:</strong> ' . nl2br(e($paymentReq->notes)) . '</p>' : '')
                    . (!empty($storedAttachments) ? '<p>Terlampir Invoice DO Pelayaran dari sistem.</p>' : '')
                    . '<p><a href="' . e(route('finance.approvals')) . '" style="display:inline-block;background:#059669;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:bold;">Buka Antrian Approval Finance</a></p>';

                $emailCenter->compose($request->user(), $doAccount, [
                    'to' => [$financeEmail],
                    'cc' => $extraCcs,
                    'subject' => $payCustomSubject !== '' ? $payCustomSubject : "[Pengajuan Bayar {$labelType} - Finance] {$shipment->project_no} - {$paymentReq->request_no}",
                    'email_header' => $payHeader,
                    'body_html' => $finBody,
                    'email_footer' => $payFooter,
                    'shipment_id' => $shipment->id,
                    'append_signature' => $payFooter === '',
                    'stored_attachments' => $storedAttachments,
                ], $extraPayUploads);
                $paymentReq->update(['email_sent_at' => now()]);
                $finEmailSent = true;
            } catch (\Throwable $e) {
                $finEmailError = $e->getMessage();
                Log::warning('DO finance payment email notification skipped: ' . $finEmailError);
            }
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DO_PAYMENT_FINANCE_REQUESTED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DO_PROCESSING',
            'actor_id' => $request->user()?->id,
            'note' => "Pengajuan bayar DO oleh Finance {$paymentReq->request_no} (Rp " . number_format((float) $paymentReq->amount_idr, 0, ',', '.') . ').' . ($finEmailSent ? '' : " [EMAIL GAGAL: {$finEmailError}]"),
            'created_at' => now(),
        ]);

        if ($finEmailSent) {
            return back()->with('success', "Pengajuan Pembayaran DO Opsi 1 (Finance) {$paymentReq->request_no} sebesar Rp " . number_format((float) $paymentReq->amount_idr, 0, ',', '.') . ' masuk ke antrian Approval Finance & dikirim via email.');
        }

        return back()->with('warning', "Pengajuan Pembayaran DO Opsi 1 {$paymentReq->request_no} masuk ke antrian Finance, NAMUN notifikasi email gagal dikirim ({$finEmailError}).");
    }

    public function releaseDo(string $id, Request $request)
    {
        Gate::authorize('do.release');

        $validated = $request->validate([
            'do_number' => 'nullable|string|max:100',
            'do_requested_at' => 'nullable|date',
            'do_expired_at' => 'nullable|date',
            'do_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $shipment = Shipment::findOrFail($id);

        $unpaidDoReq = DoPaymentRequest::where('shipment_id', $shipment->id)
            ->whereIn('status', ['PENDING', 'AWAITING_CLIENT_PROOF', 'PROOF_UPLOADED'])
            ->first();
        if ($unpaidDoReq) {
            return back()->with('error', "Rilis DO ditolak: Pengajuan pembayaran DO ({$unpaidDoReq->request_no}) masih berstatus {$unpaidDoReq->status} dan belum diverifikasi lunas.");
        }

        $doFilePath = null;

        if ($request->hasFile('do_file')) {
            $doFilePath = $request->file('do_file')->store("shipments/{$shipment->id}/do", 'private');
        }

        $payload = [];
        if (!empty($validated['do_number'])) {
            $payload['do_number'] = trim((string) $validated['do_number']);
        }
        if (!empty($validated['do_expired_at'])) {
            $payload['do_expired_at'] = $validated['do_expired_at'];
        }
        if ($doFilePath !== null) {
            $payload['do_file_path'] = $doFilePath;
        }

        $this->workflowService->releaseDo($shipment, $payload);

        if (!empty($validated['do_requested_at'])) {
            $shipment->update([
                'do_requested_at' => \Carbon\Carbon::parse($validated['do_requested_at']),
            ]);
        }

        $releasedLabel = $shipment->fresh()?->nomor_do ?: $shipment->project_no;

        return back()->with('success', "Delivery Order ({$releasedLabel}) berhasil dirilis.");
    }

    /**
     * Step 9 Tim DO: Request Perpanjangan Masa Berlaku DO Pelayaran (Push Email + Siklus Bayar Ulang).
     */
    public function requestExtension(string $id, Request $request, EmailCenterService $emailCenter)
    {
        if (!\Illuminate\Support\Facades\Gate::any(['do.process', 'do.manage', 'do.release'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengajukan perpanjangan DO.');
        }

        $validated = $request->validate([
            'requested_expired_at' => 'required|date',
            'reason' => 'required|string|max:500',
            'recipient_email' => 'nullable|email|max:160',
            'cc_emails' => 'nullable|string|max:2000',
            'email_header' => 'nullable|string|max:5000',
            'email_subject' => 'nullable|string|max:255',
            'email_body' => 'nullable|string|max:15000',
            'email_footer' => 'nullable|string|max:5000',
            'attach_extension_letter' => 'nullable|boolean',
            'attachments.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,xlsx,xls,csv,txt,zip|max:15360',
        ]);

        $shipment = Shipment::with(['client', 'shippingVendor'])->findOrFail($id);
        $nextNo = ((int) DoExtension::where('shipment_id', $shipment->id)->max('extension_no')) + 1;

        $ext = DoExtension::create([
            'shipment_id' => $shipment->id,
            'extension_no' => $nextNo,
            'previous_expired_at' => $shipment->do_expired_at,
            'requested_expired_at' => \Carbon\Carbon::parse($validated['requested_expired_at']),
            'reason' => $validated['reason'],
            'status' => 'REQUESTED',
            'requested_by_user_id' => $request->user()?->id,
        ]);

        $recipient = trim((string) ($validated['recipient_email'] ?? $shipment->do_email_recipient ?? $shipment->shippingVendor?->pic_email ?? $shipment->shippingVendor?->email ?? ''));
        $doAccount = EmailAccount::where('code', 'do')->where('is_active', true)->first();
        $ccList = $emailCenter->normalizeEmailList($validated['cc_emails'] ?? '');

        $extEmailSent = false;
        $extEmailError = null;
        if ($recipient === '') {
            $extEmailError = 'Email pelayaran tujuan tidak diisi (hanya dicatat internal).';
        } elseif (!$doAccount) {
            $extEmailError = 'Akun email Divisi DO belum aktif.';
        } else {
            $subject = trim((string) ($validated['email_subject'] ?? '')) ?: "Permohonan Perpanjangan DO Ke-{$nextNo} - B/L {$shipment->nomor_bl_awb} ({$shipment->project_no})";
            $rawBody = trim((string) ($validated['email_body'] ?? ''));
            $bodyHtml = $rawBody !== ''
                ? '<div style="line-height:1.65;">' . nl2br(e($rawBody)) . '</div>'
                : '<p>Yth. Tim ' . e($shipment->shippingVendor?->name ?? 'Pelayaran') . ',</p>'
                  . '<p>Mohon proses <strong>Perpanjangan Delivery Order (DO) Ke-' . $nextNo . '</strong> untuk B/L <strong>' . e($shipment->nomor_bl_awb ?? '-') . '</strong> (No. DO: <strong>' . e($shipment->nomor_do ?? '-') . '</strong>).</p>'
                  . '<p><strong>Perpanjangan dimohonkan s/d:</strong> ' . \Carbon\Carbon::parse($validated['requested_expired_at'])->format('d/m/Y H:i') . '<br>'
                  . '<strong>Alasan:</strong> ' . e($validated['reason']) . '</p>'
                  . '<p>Mohon dapat mengirimkan invoice biaya perpanjangan DO beserta nomor rekening resmi pelayaran.</p>';

            $extAttachments = $request->boolean('attach_extension_letter', false)
                ? $this->buildDoRequestPdfAttachments($shipment, "Surat_Perpanjangan_DO_Ke{$nextNo}_")
                : [];
            $extUploads = array_values(array_filter((array) $request->file('attachments', []), fn ($f) => $f instanceof \Illuminate\Http\UploadedFile && $f->isValid()));
            $extHeader = trim((string) ($validated['email_header'] ?? ''));
            $extFooter = trim((string) ($validated['email_footer'] ?? ''));

            try {
                $emailCenter->compose($request->user(), $doAccount, [
                    'to' => [$recipient],
                    'cc' => $ccList,
                    'subject' => $subject,
                    'email_header' => $extHeader,
                    'body_html' => $bodyHtml,
                    'email_footer' => $extFooter,
                    'shipment_id' => $shipment->id,
                    'append_signature' => $extFooter === '',
                    'raw_attachments' => $extAttachments,
                ], $extUploads);
                $extEmailSent = true;
            } catch (\Throwable $e) {
                $extEmailError = $e->getMessage();
                Log::warning('DO extension email fallback skipped: ' . $extEmailError);
            }
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DO_EXTENSION_REQUESTED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DO_RELEASED',
            'actor_id' => $request->user()?->id,
            'note' => "Pengajuan Perpanjangan DO Ke-{$nextNo} s/d " . \Carbon\Carbon::parse($validated['requested_expired_at'])->format('d/m/Y') . " ({$validated['reason']})." . ($extEmailSent ? '' : ($recipient !== '' ? " [EMAIL GAGAL: {$extEmailError}]" : '')),
            'created_at' => now(),
        ]);

        try {
            $kpi = app(WorkflowStepKpiService::class);
            $actorId = $request->user()?->id ? (string) $request->user()->id : null;
            $kpi->incrementRevision($shipment, ShipmentStepLog::TRACK_DO, 'DO_09_MONITOR_EXTEND', "Perpanjangan DO Ke-{$nextNo} diajukan - siklus perpanjangan dimulai.", $actorId, false);
            $kpi->incrementRevision($shipment, ShipmentStepLog::TRACK_DO, 'DO_03_REQUEST_INV_DO', "Request invoice perpanjangan DO Ke-{$nextNo} ke pelayaran.", $actorId, true);
            if ($recipient === '' || $extEmailSent) {
                $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_03_REQUEST_INV_DO', $actorId, "Permohonan invoice perpanjangan DO Ke-{$nextNo} terkirim/dicatat.", false);
            }
            $kpi->incrementRevision($shipment, ShipmentStepLog::TRACK_DO, 'DO_04_UPLOAD_INV_DO', "Menunggu invoice perpanjangan DO Ke-{$nextNo} dari pelayaran.", $actorId, true);
            $kpi->startStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_04_UPLOAD_INV_DO', $actorId, "Menunggu invoice perpanjangan DO Ke-{$nextNo} dari pelayaran.", ShipmentStepLog::STATUS_WAITING_EXTERNAL);
        } catch (\Throwable) {
        }

        if ($recipient === '' || $extEmailSent) {
            return back()->with('success', "Pengajuan Perpanjangan DO Ke-{$nextNo} berhasil dicatat" . ($extEmailSent ? " dan dikirim ke {$recipient}." : '.'));
        }

        return back()->with('warning', "Pengajuan Perpanjangan DO Ke-{$nextNo} dicatat, NAMUN email ke {$recipient} gagal dikirim ({$extEmailError}).");
    }

    /**
     * Step 9 Tim DO: Selesaikan Perpanjangan DO (Upload Valid DO Baru & Perbarui Masa Berlaku DO).
     */
    public function completeExtension(string $id, string $extId, Request $request)
    {
        if (!\Illuminate\Support\Facades\Gate::any(['do.process', 'do.manage', 'do.release'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk menyelesaikan perpanjangan DO.');
        }

        $validated = $request->validate([
            'approved_expired_at' => 'required|date',
            'nomor_do' => 'nullable|string|max:100',
            'valid_do_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $shipment = Shipment::findOrFail($id);
        $ext = DoExtension::where('shipment_id', $shipment->id)->findOrFail($extId);

        if ($ext->do_payment_request_id) {
            $payReq = DoPaymentRequest::find($ext->do_payment_request_id);
            if ($payReq && in_array($payReq->status, ['PENDING', 'AWAITING_CLIENT_PROOF', 'PROOF_UPLOADED'], true)) {
                return back()->with('error', "Perpanjangan DO tidak dapat diselesaikan sebelum pembayaran ({$payReq->request_no}) berstatus PAID.");
            }
        }

        $filePath = null;
        if ($request->hasFile('valid_do_file')) {
            $f = $request->file('valid_do_file');
            $filePath = $f->store("shipments/{$shipment->id}/do_extensions", 'private');
            DoDocument::create([
                'shipment_id' => $shipment->id,
                'title' => "Valid DO Perpanjangan Ke-{$ext->extension_no}",
                'doc_category' => DoDocument::CATEGORY_EXT_DO,
                'do_extension_id' => $ext->id,
                'original_filename' => $f->getClientOriginalName(),
                'file_path' => $filePath,
                'mime_type' => $f->getClientMimeType(),
                'file_size_kb' => (int) max(1, round($f->getSize() / 1024)),
                'uploaded_by_user_id' => $request->user()?->id,
            ]);
        }

        $newExp = \Carbon\Carbon::parse($validated['approved_expired_at']);
        $ext->update([
            'approved_expired_at' => $newExp,
            'valid_do_file_path' => $filePath ?? $ext->valid_do_file_path,
            'status' => 'EXTENDED',
            'extended_at' => now(),
        ]);

        $shipUpdates = [
            'do_expired_at' => $newExp,
            'status_do' => 'DO_RELEASED',
        ];
        if (!empty($validated['nomor_do'])) {
            $shipUpdates['nomor_do'] = $validated['nomor_do'];
        }
        $shipment->update($shipUpdates);

        if ($filePath) {
            \App\Models\ShipmentDocument::updateOrCreate(
                ['shipment_id' => $shipment->id, 'jenis_dokumen' => 'DO_ORIGINAL'],
                [
                    'status' => 'VERIFIED',
                    'nama_file' => 'DO_EXT' . $ext->extension_no . '_' . ($shipment->project_no ?: 'doc') . '.' . pathinfo($filePath, PATHINFO_EXTENSION),
                    'file_path' => $filePath,
                    'verified_at' => now(),
                    'is_current' => true,
                ]
            );
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DO_EXTENDED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DO_RELEASED',
            'actor_id' => $request->user()?->id,
            'note' => "Perpanjangan DO Ke-{$ext->extension_no} selesai. Masa berlaku DO baru s/d " . $newExp->format('d/m/Y H:i') . '.',
            'created_at' => now(),
        ]);

        try {
            $kpi = app(WorkflowStepKpiService::class);
            $actorId = $request->user()?->id ? (string) $request->user()->id : null;
            $extSummaryNote = "Valid DO perpanjangan Ke-{$ext->extension_no} berlaku s/d " . $newExp->format('d/m/Y H:i') . '.';
            $kpi->incrementRevision($shipment, ShipmentStepLog::TRACK_DO, 'DO_07_UPLOAD_VALID_DO', $extSummaryNote, $actorId, false);
            $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_07_UPLOAD_VALID_DO', $actorId, $extSummaryNote, false);
            $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_08_DONE', $actorId, "Siklus perpanjangan DO Ke-{$ext->extension_no} selesai.", false);
            $kpi->completeStep($shipment, ShipmentStepLog::TRACK_DO, 'DO_09_MONITOR_EXTEND', $actorId, "DO diperpanjang s/d " . $newExp->format('d/m/Y H:i') . '.', false);
        } catch (\Throwable) {
        }

        return back()->with('success', "DO berhasil diperpanjang (Ke-{$ext->extension_no}) hingga " . $newExp->format('d/m/Y') . '.');
    }

    /**
     * Input / Edit Tanggal DO (Tanggal Request DO, Masa Berlaku Valid DO, & Nomor DO) oleh Staff.
     */
    public function updateDoDates(string $id, Request $request)
    {
        if (!\Illuminate\Support\Facades\Gate::any(['do.process', 'do.manage', 'do.release'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah tanggal DO.');
        }

        $validated = $request->validate([
            'nomor_do' => 'nullable|string|max:100',
            'do_requested_at' => 'nullable|date',
            'do_expired_at' => 'nullable|date',
        ]);

        $shipment = Shipment::findOrFail($id);
        $updates = [];

        if (array_key_exists('nomor_do', $validated) && trim((string) $validated['nomor_do']) !== '') {
            $updates['nomor_do'] = trim((string) $validated['nomor_do']);
        }
        if (!empty($validated['do_requested_at'])) {
            $updates['do_requested_at'] = \Carbon\Carbon::parse($validated['do_requested_at']);
        }
        if (!empty($validated['do_expired_at'])) {
            $updates['do_expired_at'] = \Carbon\Carbon::parse($validated['do_expired_at']);
        }

        if (empty($updates)) {
            return back()->with('error', 'Isi minimal satu field tanggal atau nomor DO untuk disimpan.');
        }

        $shipment->update($updates);

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DO_DATES_UPDATED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DO_PROCESSING',
            'actor_id' => $request->user()?->id,
            'note' => 'Tanggal/No. DO diperbarui oleh staff'
                . (!empty($updates['do_requested_at']) ? ' | Tgl DO: ' . $updates['do_requested_at']->format('d/m/Y H:i') : '')
                . (!empty($updates['do_expired_at']) ? ' | Valid s/d: ' . $updates['do_expired_at']->format('d/m/Y H:i') : ''),
            'created_at' => now(),
        ]);

        return back()->with('success', 'Tanggal & informasi DO berhasil diperbarui.');
    }

    /**
     * Edit data perpanjangan DO yang sudah ada (Tim e-DO).
     */
    public function updateExtension(string $id, string $extId, Request $request)
    {
        if (!\Illuminate\Support\Facades\Gate::any(['do.process', 'do.manage', 'do.release'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengedit data perpanjangan DO.');
        }

        $validated = $request->validate([
            'requested_expired_at' => 'nullable|date',
            'approved_expired_at' => 'nullable|date',
            'reason' => 'nullable|string|max:500',
            'nomor_do' => 'nullable|string|max:100',
            'valid_do_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $shipment = Shipment::findOrFail($id);
        $ext = DoExtension::where('shipment_id', $shipment->id)->findOrFail($extId);

        $extUpdates = [];
        if (!empty($validated['requested_expired_at'])) {
            $extUpdates['requested_expired_at'] = \Carbon\Carbon::parse($validated['requested_expired_at']);
        }
        if (!empty($validated['approved_expired_at'])) {
            $extUpdates['approved_expired_at'] = \Carbon\Carbon::parse($validated['approved_expired_at']);
        }
        if (array_key_exists('reason', $validated) && trim((string) $validated['reason']) !== '') {
            $extUpdates['reason'] = trim((string) $validated['reason']);
        }

        $filePath = null;
        if ($request->hasFile('valid_do_file')) {
            $f = $request->file('valid_do_file');
            $filePath = $f->store("shipments/{$shipment->id}/do_extensions", 'private');
            $extUpdates['valid_do_file_path'] = $filePath;

            DoDocument::create([
                'shipment_id' => $shipment->id,
                'title' => "Valid DO Perpanjangan Ke-{$ext->extension_no} (Revisi)",
                'doc_category' => DoDocument::CATEGORY_EXT_DO,
                'do_extension_id' => $ext->id,
                'original_filename' => $f->getClientOriginalName(),
                'file_path' => $filePath,
                'mime_type' => $f->getClientMimeType(),
                'file_size_kb' => (int) max(1, round($f->getSize() / 1024)),
                'uploaded_by_user_id' => $request->user()?->id,
            ]);
        }

        if (!empty($extUpdates)) {
            $ext->update($extUpdates);
        }

        $shipUpdates = [];
        if (!empty($validated['nomor_do'])) {
            $shipUpdates['nomor_do'] = trim((string) $validated['nomor_do']);
        }
        $latestExtId = DoExtension::where('shipment_id', $shipment->id)->orderByDesc('extension_no')->value('id');
        if ($ext->status === 'EXTENDED' && !empty($extUpdates['approved_expired_at']) && $latestExtId === $ext->id) {
            $shipUpdates['do_expired_at'] = $extUpdates['approved_expired_at'];
        }
        if (!empty($shipUpdates)) {
            $shipment->update($shipUpdates);
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DO_EXTENSION_UPDATED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DO_RELEASED',
            'actor_id' => $request->user()?->id,
            'note' => "Data Perpanjangan DO Ke-{$ext->extension_no} diperbarui oleh Tim e-DO.",
            'created_at' => now(),
        ]);

        return back()->with('success', "Data Perpanjangan DO Ke-{$ext->extension_no} berhasil diperbarui.");
    }

    /**
     * Render lampiran PDF Surat Permohonan DO / Perpanjangan DO secara aman.
     *
     * @return array<int, array{filename: string, content: string, mime_type: string}>
     */
    protected function buildDoRequestPdfAttachments(Shipment $shipment, string $filenamePrefix = 'Surat_Permohonan_DO_'): array
    {
        try {
            $doPdf = Pdf::loadView('pdf.do_request', ['shipment' => $shipment, 'isPdf' => true])->setPaper('a4')->output();

            return [[
                'filename' => $filenamePrefix . ($shipment->project_no ?: 'doc') . '.pdf',
                'content' => $doPdf,
                'mime_type' => 'application/pdf',
            ]];
        } catch (\Throwable $e) {
            Log::warning('DO Request PDF attachment generation skipped: ' . $e->getMessage());

            return [];
        }
    }
}
