<?php

namespace App\Http\Controllers;

use App\Models\DoDocument;
use App\Models\DoPaymentRequest;
use App\Models\EmailAccount;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShippingVendor;
use App\Services\Email\EmailCenterService;
use App\Services\Shipment\ShipmentWorkflowService;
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
            new Middleware('permission:do.view', only: ['index', 'downloadAllPdf']),
            new Middleware('permission:do.process|do.release|do.manage', except: ['index', 'downloadAllPdf']),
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

        $query = Shipment::with(['client', 'shippingVendor', 'ceisaDocument', 'doDocuments', 'doPaymentRequests'])
            ->whereIn('status_tahap', [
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
                'TRAFFIC_HOLD',
                'TRAFFIC_GATE_OUT',
                'NPE_ISSUED',
                'DELIVERED_POD',
            ]);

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

        $shipments = $query->latest()->paginate(10);
        $vendors = ShippingVendor::where('is_active', true)
            ->orderByRaw("CASE WHEN vendor_type = 'SHIPPING_LINE' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        $financeEmail = EmailAccount::where('code', 'finance')->where('is_active', true)->value('email_address');

        return view('core.do_index', compact('shipments', 'vendors', 'financeEmail'));
    }

    /**
     * Kirim Email DO dengan penerima bebas diedit, auto CC Finance, BL auto-fill, & edit ETA langsung.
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
            'bl_number' => 'nullable|string|max:100',
            'eta_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1500',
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

        $recipient = $validated['recipient_email']
            ?? $shipment->do_email_recipient
            ?? $shipment->shippingVendor?->pic_email
            ?? $shipment->shippingVendor?->email;

        $ccList = [];
        if ($request->boolean('cc_finance', true)) {
            $financeEmail = EmailAccount::where('code', 'finance')->where('is_active', true)->value('email_address');
            if ($financeEmail) {
                $ccList[] = $financeEmail;
            }
        }
        if (!empty($validated['cc_email'])) {
            $ccList[] = $validated['cc_email'];
        }

        // Kirim tepat 1 email resmi via Email Center (jika akun DO aktif & recipient tersedia), fallback ke workflowService hanya jika tidak ada EmailAccount DO
        $doAccount = EmailAccount::where('code', 'do')->where('is_active', true)->first();
        if ($doAccount && !empty($recipient)) {
            $subject = "Permintaan Rilis Delivery Order (DO) — B/L {$shipment->nomor_bl_awb} — " . ($shipment->client?->name ?? 'Klien');
            $bodyHtml = '<p>Yth. ' . e($shipment->shippingVendor?->name ?? 'Agen Pelayaran') . ',</p>'
                . '<p>Mohon proses rilis Delivery Order (DO) untuk pengapalan berikut:</p>'
                . '<ul><li><strong>No. B/L:</strong> ' . e($shipment->nomor_bl_awb ?? '-') . '</li>'
                . '<li><strong>Kapal / Voyage:</strong> ' . e($shipment->vessel_name ?? '-') . '</li>'
                . '<li><strong>ETA:</strong> ' . e($shipment->eta_date?->format('d/m/Y') ?? '-') . '</li>'
                . '<li><strong>Importir:</strong> ' . e($shipment->client?->name ?? '-') . '</li></ul>'
                . (!empty($validated['notes']) ? '<p><strong>Catatan:</strong> ' . nl2br(e($validated['notes'])) . '</p>' : '');

            try {
                $emailCenter->compose($request->user(), $doAccount, [
                    'to' => [$recipient],
                    'cc' => array_values(array_unique($ccList)),
                    'subject' => $subject,
                    'body_html' => $bodyHtml,
                    'shipment_id' => $shipment->id,
                    'append_signature' => true,
                ]);
                $shipment->update([
                    'status_do' => 'DO_REQUESTED',
                    'status_tahap' => 'DO_PROCESSING',
                    'do_requested_at' => now(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('DO Email Center compose fallback: ' . $e->getMessage());
                $this->workflowService->sendVendorEmailForDo($shipment, $validated['notes'] ?? null, $recipient);
            }
        } else {
            $this->workflowService->sendVendorEmailForDo($shipment, $validated['notes'] ?? null, $recipient);
        }

        $ccNote = !empty($ccList) ? ' (CC Finance: ' . implode(', ', $ccList) . ')' : '';

        return back()->with('success', "Email DO dikirim ke {$recipient}{$ccNote} untuk B/L {$shipment->nomor_bl_awb}. Status diperbarui ke DO_PROCESSING.");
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
            $updates['is_demurrage_warning'] = now()->diffInDays($newFreeTime, false) <= 3;
        } elseif (!$shipment->free_time_expired_at) {
            $defaultFreeDays = (int) (\App\Models\SystemSetting::get('demurrage_threshold_config', [])['default_free_time_days'] ?? 5);
            $newFreeTime = $newEta->copy()->addDays($defaultFreeDays);
            $updates['free_time_expired_at'] = $newFreeTime;
            $updates['is_demurrage_warning'] = now()->diffInDays($newFreeTime, false) <= 3;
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
                . (!empty($validated['notes']) ? " — {$validated['notes']}" : ''),
            'created_at' => now(),
        ]);

        return back()->with('success', "ETA {$shipment->project_no} berhasil diperbarui ke " . $shipment->eta_date?->format('d/m/Y H:i') . '.');
    }

    /**
     * Upload fleksibel semua dokumen DO (tanpa batas format penamaan kaku).
     */
    public function uploadDocument(string $id, Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:180',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,xlsx,xls|max:15360',
        ]);

        $shipment = Shipment::findOrFail($id);
        $file = $request->file('file');
        $path = $file->store("shipments/{$shipment->id}/do_docs", 'private');

        DoDocument::create([
            'shipment_id' => $shipment->id,
            'title' => $validated['title'],
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'file_size_kb' => (int) max(1, round($file->getSize() / 1024)),
            'uploaded_by_user_id' => $request->user()?->id,
        ]);

        return back()->with('success', "Dokumen DO [{$validated['title']}] berhasil diunggah.");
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
    public function storePaymentRequest(string $id, Request $request, EmailCenterService $emailCenter)
    {
        $validated = $request->validate([
            'payment_option' => 'required|in:FINANCE_PAY,CLIENT_PAY',
            'amount_idr' => 'required|numeric|min:1',
            'vendor_name' => 'nullable|string|max:160',
            'bank_account_info' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $shipment = Shipment::with(['client', 'shippingVendor'])->findOrFail($id);
        $invoicePath = $request->hasFile('invoice_file')
            ? $request->file('invoice_file')->store("shipments/{$shipment->id}/do_payments", 'private')
            : null;

        $isClientPay = $validated['payment_option'] === DoPaymentRequest::OPTION_CLIENT_PAY;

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
            'requested_by_user_id' => $request->user()?->id,
        ]);

        if ($isClientPay) {
            if (empty($shipment->portal_token) || ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast())) {
                $shipment->generatePortalToken(30);
                $shipment->refresh();
            }

            $portalUrl = route('portal.track', $shipment->portal_token) . '#do-payment';
            $recipient = $shipment->client?->email;
            $doAccount = EmailAccount::where('code', 'do')->where('is_active', true)->first();
            $financeEmail = EmailAccount::where('code', 'finance')->where('is_active', true)->value('email_address');

            if ($doAccount && $recipient) {
                try {
                    $emailCenter->compose($request->user(), $doAccount, [
                        'to' => [$recipient],
                        'cc' => $financeEmail ? [$financeEmail] : [],
                        'subject' => "[Pembayaran DO Langsung Client] {$shipment->project_no} — {$paymentReq->request_no}",
                        'body_html' => '<p>Mohon lakukan pembayaran DO pelayaran sebesar <strong>Rp ' . number_format((float) $paymentReq->amount_idr, 0, ',', '.') . '</strong> untuk proyek <strong>' . e($shipment->project_no) . '</strong>.</p>'
                            . '<p>Info Rekening: ' . e($paymentReq->bank_account_info ?? '-') . '</p>'
                            . '<p>Unggah bukti transfer langsung di portal: <a href="' . e($portalUrl) . '">' . e($portalUrl) . '</a></p>',
                        'shipment_id' => $shipment->id,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('DO client payment notification fallback: ' . $e->getMessage());
                }
            }

            return back()->with('success', "Pengajuan Pembayaran DO Opsi 2 (Bayar Client) {$paymentReq->request_no} berhasil dibuat. Klien dapat mengunggah bukti bayar via portal: {$portalUrl}");
        }

        return back()->with('success', "Pengajuan Pembayaran DO Opsi 1 (Finance) {$paymentReq->request_no} sebesar Rp " . number_format((float) $paymentReq->amount_idr, 0, ',', '.') . ' masuk ke antrian Approval Finance.');
    }

    public function releaseDo(string $id, Request $request)
    {
        Gate::authorize('do.release');

        $request->validate([
            'do_number' => 'required|string|max:100',
            'do_expired_at' => 'required|date',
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
            $doFilePath = $request->file('do_file')->store("shipments/{$shipment->shipment_number}/do", 'private');
        }

        $this->workflowService->releaseDo($shipment, [
            'do_number' => $request->do_number,
            'do_expired_at' => $request->do_expired_at,
            'do_file_path' => $doFilePath,
        ]);

        return back()->with('success', "Delivery Order No. {$request->do_number} berhasil dirilis. Status pengiriman siap dialihkan ke Tim Traffic.");
    }
}
