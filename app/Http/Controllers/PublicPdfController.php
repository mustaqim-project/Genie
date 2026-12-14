<?php

namespace App\Http\Controllers;

use App\Models\ClientInvoice;
use App\Models\Quotation;
use App\Models\Shipment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PublicPdfController extends Controller
{
    public function invoice(string $id, Request $request)
    {
        $invoice = ClientInvoice::with(['client', 'lines', 'shipment.ceisaDocument'])->findOrFail($id);
        $scope = strtolower(trim((string) $request->query('scope', 'all')));
        $printable = $invoice->buildPrintableBreakdown($scope);

        if ($printable['scope'] !== 'all' && empty($printable['rows'])) {
            abort(404, 'Rincian invoice untuk kategori ini tidak tersedia.');
        }

        $invoiceScope = $printable['scope'];

        if ($request->boolean('download', true)) {
            $pdf = Pdf::loadView('pdf.invoice', [
                'invoice' => $invoice,
                'isPdf' => true,
                'printable' => $printable,
                'invoiceScope' => $invoiceScope,
            ]);
            return $pdf->download("{$printable['file_prefix']}-{$invoice->invoice_number}.pdf");
        }

        return view('pdf.invoice', compact('invoice', 'printable', 'invoiceScope'));
    }

    public function quotation(string $id, Request $request)
    {
        $quotation = Quotation::with(['client', 'lines'])->findOrFail($id);

        if ($request->boolean('download', true)) {
            $pdf = Pdf::loadView('pdf.quotation', ['quotation' => $quotation, 'isPdf' => true]);
            return $pdf->download("QUOTATION-{$quotation->quotation_number}.pdf");
        }

        return view('pdf.quotation', compact('quotation'));
    }

    public function customs(string $id, string $type, Request $request)
    {
        $docType = strtolower($type) === 'peb' ? 'peb' : 'pib';
        $relations = ['client', 'ceisaDocument', 'items.customsDocuments', 'itemCustomsDocuments', 'documents'];
        $shipment = Shipment::with($relations)->find($id)
            ?? Shipment::with($relations)->where('ceisa_document_id', $id)->first();

        if (!$shipment) {
            abort(404, 'Data pengapalan / dokumen pabean tidak ditemukan.');
        }

        $viewName = $docType === 'peb' ? 'pdf.peb' : 'pdf.pib';
        $prefix = $docType === 'peb' ? 'PEB-BC30' : 'PIB-BC20';

        if ($request->boolean('download', true)) {
            $pdf = Pdf::loadView($viewName, ['shipment' => $shipment, 'isPdf' => true])
                ->setPaper('a4', 'portrait');
            return $pdf->download("{$prefix}-{$shipment->shipment_number}.pdf");
        }

        return view($viewName, compact('shipment'));
    }
}
