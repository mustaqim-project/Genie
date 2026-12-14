<?php

namespace App\Http\Controllers;

use App\Models\ClientInvoice;
use App\Models\Quotation;
use App\Models\Shipment;
use App\Services\DivisionMailService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class EmailPreviewController extends Controller implements HasMiddleware
{
    protected DivisionMailService $mailService;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:crm.view', only: ['previewQuotation']),
            new Middleware('permission:crm.quotation.edit|crm.manage', only: ['sendQuotation']),
            new Middleware('permission:finance.view|finance.invoice|finance.invoice.create|finance.invoice.edit', only: ['previewInvoice']),
            new Middleware('permission:finance.invoice.edit|finance.manage|finance.invoice', only: ['sendInvoice']),
            new Middleware('permission:document.view', only: ['previewDocument']),
            new Middleware('permission:document.create|document.edit|document.approve', only: ['sendDocumentDraft']),
            new Middleware('permission:traffic.view|traffic.process|traffic.manage|document.view', only: ['previewTraffic']),
            new Middleware('permission:traffic.process|traffic.manage', only: ['sendTrafficEta']),
        ];
    }

    public function __construct(DivisionMailService $mailService)
    {
        $this->mailService = $mailService;
    }

    /**
     * Preview Template Email 1: Marketing (Quotation Penawaran Harga)
     */
    public function previewQuotation(string $id)
    {
        $quotation = Quotation::with('client')->findOrFail($id);
        return view('emails.marketing_quotation', compact('quotation'));
    }

    /**
     * Kirim Email Resmi Penawaran Harga (Divisi Marketing)
     */
    public function sendQuotation(Request $request, string $id)
    {
        $validated = $request->validate([
            'recipient_email' => 'nullable|email:rfc|max:190',
            'custom_notes' => 'nullable|string|max:2000',
        ]);
        $quotation = Quotation::with('client')->findOrFail($id);
        $recipient = $validated['recipient_email'] ?? $quotation->client?->email;
        $notes = $validated['custom_notes'] ?? null;

        $result = $this->mailService->sendQuotation($quotation, $recipient, $notes);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($result);
        }

        return redirect()->back()->with(
            $result['success'] ? 'success' : 'error',
            $result['message']
        );
    }

    /**
     * Preview Template Email 2: Finance (Invoice P19 & Rekening Resmi)
     */
    public function previewInvoice(string $id)
    {
        $invoice = ClientInvoice::with(['client', 'shipment'])->findOrFail($id);
        return view('emails.finance_invoice', compact('invoice'));
    }

    /**
     * Kirim Email Resmi Tagihan Invoice P19 (Divisi Finance)
     */
    public function sendInvoice(Request $request, string $id)
    {
        $validated = $request->validate([
            'recipient_email' => 'nullable|email:rfc|max:190',
            'custom_notes' => 'nullable|string|max:2000',
        ]);
        $invoice = ClientInvoice::with(['client', 'shipment'])->findOrFail($id);
        $recipient = $validated['recipient_email'] ?? $invoice->client?->email;
        $notes = $validated['custom_notes'] ?? null;

        $result = $this->mailService->sendInvoice($invoice, $recipient, $notes);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($result);
        }

        return redirect()->back()->with(
            $result['success'] ? 'success' : 'error',
            $result['message']
        );
    }

    /**
     * Preview Template Email 3: Dokumen Pabean (Draft PIB/PEB & Billing)
     */
    public function previewDocument(string $id)
    {
        $shipment = Shipment::with('client')->findOrFail($id);
        return view('emails.document_pabean_draft', compact('shipment'));
    }

    /**
     * Kirim Email Resmi Review Draft PIB/PEB (Divisi Dokumen)
     */
    public function sendDocumentDraft(Request $request, string $id)
    {
        $validated = $request->validate([
            'recipient_email' => 'nullable|email:rfc|max:190',
            'custom_notes' => 'nullable|string|max:2000',
        ]);
        $shipment = Shipment::with('client')->findOrFail($id);
        $recipient = $validated['recipient_email'] ?? $shipment->client?->email;
        $notes = $validated['custom_notes'] ?? null;

        $result = $this->mailService->sendDocumentDraft($shipment, $recipient, $notes);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($result);
        }

        return redirect()->back()->with(
            $result['success'] ? 'success' : 'error',
            $result['message']
        );
    }

    /**
     * Preview Template Email 4: Traffic & Lapangan (ETA, Tracking, SPPB)
     */
    public function previewTraffic(string $id)
    {
        $shipment = Shipment::with('client')->findOrFail($id);
        return view('emails.traffic_eta_notice', compact('shipment'));
    }

    /**
     * Kirim Email Resmi Update Status Kargo & ETA (Divisi Traffic)
     */
    public function sendTrafficEta(Request $request, string $id)
    {
        $validated = $request->validate([
            'recipient_email' => 'nullable|email:rfc|max:190',
            'custom_notes' => 'nullable|string|max:2000',
            'surat_jalan_template' => 'nullable|string|in:fcl,lcl,inter_factory,empty_depo',
        ]);
        $shipment = Shipment::with('client')->findOrFail($id);
        $recipient = $validated['recipient_email'] ?? $shipment->client?->email;
        $notes = $validated['custom_notes'] ?? null;
        $template = $validated['surat_jalan_template'] ?? 'fcl';

        $result = $this->mailService->sendTrafficEta($shipment, $recipient, $notes, $template);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json($result);
        }

        return redirect()->back()->with(
            $result['success'] ? 'success' : 'error',
            $result['message']
        );
    }
}