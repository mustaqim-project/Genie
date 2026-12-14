<?php

namespace App\Http\Controllers;

use App\Models\ClientInvoice;
use App\Models\Quotation;
use App\Models\Shipment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;

class PdfController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.export|document.view', only: ['pib', 'peb']),
            new Middleware('permission:document.export|document.view|finance.view|finance.pay', only: ['billingMpn']),
            new Middleware('permission:finance.export|finance.view|finance.invoice|accounting.view', only: ['invoice']),
            new Middleware('permission:crm.view', only: ['quotation']),
            new Middleware('permission:do.view|do.manage|document.view', only: ['doRequest', 'suratTugasDo', 'suratTugasSpjm']),
            new Middleware('permission:traffic.view|traffic.process|traffic.manage|document.view', only: ['suratJalan']),
        ];
    }
    /**
     * Cetak / Download PIB BC 2.0 (Hak Akses: document.view)
     */
    public function pib(string $id, Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.export', 'document.view'])),
            403
        );

        $relations = ['client', 'ceisaDocument', 'items.customsDocuments', 'itemCustomsDocuments', 'documents'];
        $shipment = Shipment::with($relations)->find($id);

        if (!$shipment) {
            $shipment = Shipment::with($relations)
                ->where('ceisa_document_id', $id)
                ->first();
        }

        if (!$shipment) {
            abort(404, 'Data pengapalan / dokumen pabean tidak ditemukan.');
        }

        if ($request->has('download')) {
            $pdf = Pdf::loadView('pdf.pib', ['shipment' => $shipment, 'isPdf' => true])
                ->setPaper('a4', 'portrait');
            $safeRef = trim((string) preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) ($shipment->shipment_number ?: $shipment->project_no ?: $shipment->id)), '-') ?: 'DOC';
            return $pdf->download("PIB-BC20-{$safeRef}.pdf");
        }

        return view('pdf.pib', compact('shipment'));
    }

    /**
     * Cetak / Download PEB BC 3.0 (Hak Akses: document.view)
     */
    public function peb(string $id, Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.export', 'document.view'])),
            403
        );

        $relations = ['client', 'ceisaDocument', 'items.customsDocuments', 'itemCustomsDocuments', 'documents'];
        $shipment = Shipment::with($relations)->find($id);

        if (!$shipment) {
            $shipment = Shipment::with($relations)
                ->where('ceisa_document_id', $id)
                ->first();
        }

        if (!$shipment) {
            abort(404, 'Data pengapalan / dokumen pabean tidak ditemukan.');
        }

        if ($request->has('download')) {
            $pdf = Pdf::loadView('pdf.peb', ['shipment' => $shipment, 'isPdf' => true])
                ->setPaper('a4', 'portrait');
            $safeRef = trim((string) preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) ($shipment->shipment_number ?: $shipment->project_no ?: $shipment->id)), '-') ?: 'DOC';
            return $pdf->download("PEB-BC30-{$safeRef}.pdf");
        }

        return view('pdf.peb', compact('shipment'));
    }

    /**
     * Cetak / Download Invoice Klien P19 (+ opsional Lampiran Project dalam 1 PDF)
     * Hak Akses: finance.view | finance.invoice | accounting.view
     */
    public function invoice(string $id, Request $request)
    {
        if (!Gate::any(['finance.view', 'finance.invoice', 'finance.invoice.create', 'finance.invoice.edit', 'accounting.view'])) {
            abort(403);
        }

        $invoice = ClientInvoice::with([
            'client',
            'lines',
            'taxInvoices',
            'shipment.ceisaDocument',
            'shipment.documents',
            'shipment.doDocuments',
            'shipment.doPaymentRequests',
            'shipment.expenseRequests',
        ])->findOrFail($id);

        $scope = strtolower(trim((string) $request->query('scope', 'all')));
        $printable = $invoice->buildPrintableBreakdown($scope);

        if ($printable['scope'] !== 'all' && empty($printable['rows'])) {
            $msg = $printable['scope'] === 'jasa'
                ? 'Invoice ini tidak memiliki komponen item Jasa.'
                : 'Invoice ini tidak memiliki komponen item Rembes / Talangan.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : redirect()->route('finance.invoices.show', $invoice->id)->with('error', $msg);
        }

        $selectedKeys = array_values(array_filter((array) $request->input('attachments', [])));
        $bundleAttachments = $selectedKeys !== []
            ? app(\App\Services\Finance\InvoicePdfBundleService::class)->prepareSelectedBundleEntries($invoice, $selectedKeys)
            : [];

        $invoiceScope = $printable['scope'];

        if ($request->has('download')) {
            $pdf = Pdf::loadView('pdf.invoice', [
                'invoice' => $invoice,
                'isPdf' => true,
                'bundleAttachments' => $bundleAttachments,
                'printable' => $printable,
                'invoiceScope' => $invoiceScope,
            ])->setPaper('a4', 'portrait');

            $safeNo = $this->sanitizeFilename((string) ($invoice->invoice_number ?? $invoice->invoice_no ?? $invoice->id));
            $suffix = count($bundleAttachments) > 0 ? '-PLUS-LAMPIRAN' : '';
            return $pdf->download("{$printable['file_prefix']}-{$safeNo}{$suffix}.pdf");
        }

        return view('pdf.invoice', compact('invoice', 'bundleAttachments', 'printable', 'invoiceScope'));
    }

    /**
     * Cetak / Download Quotation Penawaran Harga (Hak Akses: crm.view)
     */
    public function quotation(string $id, Request $request)
    {
        Gate::authorize('crm.view');

        $quotation = Quotation::with('client')->findOrFail($id);

        if ($request->has('download')) {
            $pdf = Pdf::loadView('pdf.quotation', ['quotation' => $quotation, 'isPdf' => true]);
            return $pdf->download("QUOTATION-{$quotation->quotation_number}.pdf");
        }

        return view('pdf.quotation', compact('quotation'));
    }

    private function sanitizeFilename(string $raw, string $fallback = 'DOC'): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9\-_]+/', '-', $raw), '-') ?: $fallback;
    }

    /**
     * Cetak / Download Surat Permohonan Rilis DO (Hak Akses: do.view)
     */
    public function doRequest(string $id, Request $request)
    {
        Gate::authorize('do.view');

        $shipment = Shipment::with(['client', 'shippingVendor'])->findOrFail($id);

        if ($request->has('download')) {
            $pdf = Pdf::loadView('pdf.do_request', ['shipment' => $shipment, 'isPdf' => true])->setPaper('a4', 'portrait');
            $safeRef = $this->sanitizeFilename((string) ($shipment->shipment_number ?: $shipment->project_no ?: $shipment->id));
            return $pdf->download("DO-REQUEST-{$safeRef}.pdf");
        }

        return view('pdf.do_request', compact('shipment'));
    }

    /**
     * Cetak Surat Tugas Pengambilan DO (Hak Akses: do.view)
     */
    public function suratTugasDo(string $id, Request $request)
    {
        Gate::authorize('do.view');
        $shipment = Shipment::with(['client', 'shippingVendor'])->findOrFail($id);
        $assigneeName = $request->query('assignee');

        if ($request->has('download')) {
            $pdf = Pdf::loadView('pdf.surat_tugas_do', [
                'shipment' => $shipment,
                'assigneeName' => $assigneeName,
                'isPdf' => true,
            ])->setPaper('a4', 'portrait');
            $safeRef = $this->sanitizeFilename((string) ($shipment->project_no ?: $shipment->id));
            return $pdf->download("SURAT-TUGAS-DO-{$safeRef}.pdf");
        }

        return view('pdf.surat_tugas_do', compact('shipment', 'assigneeName'));
    }

    /**
     * Cetak Surat Tugas SPJM & Pemeriksaan Fisik (Hak Akses: do.view | traffic.view)
     */
    public function suratTugasSpjm(string $id, Request $request)
    {
        abort_unless(
            auth()->check() && auth()->user()->hasAnyPermission(['do.view', 'traffic.view', 'document.view']),
            403
        );
        $shipment = Shipment::with(['client', 'shippingVendor', 'ceisaDocument'])->findOrFail($id);
        $assigneeName = $request->query('assignee');

        if ($request->has('download')) {
            $pdf = Pdf::loadView('pdf.surat_tugas_spjm', [
                'shipment' => $shipment,
                'assigneeName' => $assigneeName,
                'isPdf' => true,
            ])->setPaper('a4', 'portrait');
            $safeRef = $this->sanitizeFilename((string) ($shipment->project_no ?: $shipment->id));
            return $pdf->download("SURAT-TUGAS-SPJM-{$safeRef}.pdf");
        }

        return view('pdf.surat_tugas_spjm', compact('shipment', 'assigneeName'));
    }

    /**
     * Cetak / Download Billing MPN G3 / SSPCP (Hak Akses: document.view | finance.view | finance.pay)
     */
    public function billingMpn(string $id, Request $request)
    {
        abort_unless(
            auth()->check() && auth()->user()->hasAnyPermission(['document.view', 'finance.view', 'finance.pay']),
            403,
            'Akses ditolak: Anda tidak memiliki hak akses untuk mencetak Billing MPN G3.'
        );

        $shipment = Shipment::with(['client', 'ceisaDocument'])->findOrFail($id);

        if ($request->has('download')) {
            $pdf = Pdf::loadView('pdf.billing_mpn', ['shipment' => $shipment, 'isPdf' => true]);
            return $pdf->download("BILLING-MPN-{$shipment->shipment_number}.pdf");
        }

        return view('pdf.billing_mpn', compact('shipment'));
    }

    /**
     * Cetak / Download Bukti Potong PPh 21 Formulir 1721-A1 (Hak Akses: hrm.manage / HR / Staf Pemilik)
     */
    public function form1721A1(string $employeeId, Request $request, \App\Services\Hrm\AnnualTaxReconciliationService $reconciliationService)
    {
        $user = auth()->user();
        $isSelf = $user && $user->employee && (string) $user->employee->id === (string) $employeeId;
        $isAuthorized = $user && (
            $user->isSuperAdmin()
            || $user->can('hrm.manage')
            || $user->hasRole('R-OWN')
            || $isSelf
        );

        if (!$isAuthorized) {
            abort(403, 'Akses ditolak: Anda tidak memiliki wewenang untuk mencetak Bukti Potong 1721-A1 pegawai ini.');
        }

        $employee = \App\Models\Employee::findOrFail($employeeId);
        $year = (int) $request->query('year', date('Y'));

        $reconciliation = $reconciliationService->reconcileEmployee($employee, $year);

        if ($request->has('download')) {
            $pdf = Pdf::loadView('pdf.form_1721_a1', compact('reconciliation'));
            return $pdf->download("FORM-1721-A1-{$reconciliation['year']}-{$employee->nik}.pdf");
        }

        return view('pdf.form_1721_a1', compact('reconciliation'));
    }

    /**
     * Cetak / Download Surat Jalan (4 Template Sesuai MoM Poin 4)
     * Template:
     * 1. fcl (Pengiriman Kontainer FCL Pelabuhan ke Gudang Klien)
     * 2. lcl (Kargo LCL / Udara / CFS)
     * 3. inter_factory (Transfer Antar Pabrik Kawasan Berikat BC 2.7 / BC 4.0)
     * 4. empty_depo (Pengembalian Kontainer Kosong ke Depo Pelayaran)
     */
    public function suratJalan(string $id, Request $request)
    {
        $shipment = Shipment::with(['client', 'shippingVendor', 'ceisaDocument'])->findOrFail($id);

        $template = strtolower($request->query('template', 'fcl'));
        $viewMap = [
            'fcl' => 'pdf.surat_jalan_fcl',
            'template_1_fcl' => 'pdf.surat_jalan_fcl',
            'lcl' => 'pdf.surat_jalan_lcl',
            'template_2_lcl' => 'pdf.surat_jalan_lcl',
            'inter_factory' => 'pdf.surat_jalan_inter_factory',
            'template_3_inter_factory' => 'pdf.surat_jalan_inter_factory',
            'empty_depo' => 'pdf.surat_jalan_empty_depo',
            'template_4_empty_depo' => 'pdf.surat_jalan_empty_depo',
        ];

        $viewName = $viewMap[$template] ?? 'pdf.surat_jalan_fcl';
        $docNumber = $this->sanitizeFilename((string) ($shipment->surat_jalan_number ?: $shipment->project_no ?: $shipment->id), 'SJ');

        if ($request->has('download')) {
            $pdf = Pdf::loadView($viewName, [
                'shipment' => $shipment,
                'template' => $template,
                'isPdf' => true,
            ])->setPaper('a4', 'portrait');
            return $pdf->download("SURAT-JALAN-{$docNumber}.pdf");
        }

        return view($viewName, [
            'shipment' => $shipment,
            'template' => $template,
        ]);
    }
}
