<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientHsCode;
use App\Models\ClientInvoice;
use App\Models\DoPaymentRequest;
use App\Models\Employee;
use App\Models\ExpenseRequest;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\Shift;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\VendorBill;
use App\Models\WorkLocation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class RecycleBinController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:setting.manage'),
        ];
    }

    protected function entityMap(): array
    {
        return [
            'client' => ['label' => 'Master Klien', 'model' => Client::class, 'title' => 'name'],
            'vendor' => ['label' => 'Master Vendor', 'model' => ShippingVendor::class, 'title' => 'name'],
            'employee' => ['label' => 'Pegawai (HRM)', 'model' => Employee::class, 'title' => 'full_name'],
            'asset' => ['label' => 'Aset Perusahaan', 'model' => Asset::class, 'title' => 'name'],
            'work_location' => ['label' => 'Lokasi Geofence', 'model' => WorkLocation::class, 'title' => 'name'],
            'shift' => ['label' => 'Shift Kerja', 'model' => Shift::class, 'title' => 'name'],
            'client_hs_code' => ['label' => 'Kamus HS Code Klien', 'model' => ClientHsCode::class, 'title' => 'uraian_barang_client'],
            'quotation' => ['label' => 'Quotation CRM', 'model' => Quotation::class, 'title' => 'quotation_no'],
            'shipment' => ['label' => 'Proyek Shipment (Draft)', 'model' => Shipment::class, 'title' => 'project_no'],
            'project' => ['label' => 'Internal Project', 'model' => Project::class, 'title' => 'name'],
            'client_deposit' => ['label' => 'Deposit Klien', 'model' => ClientDeposit::class, 'title' => 'deposit_no'],
            'client_invoice' => ['label' => 'Client Invoice', 'model' => ClientInvoice::class, 'title' => 'invoice_no'],
            'vendor_bill' => ['label' => 'Vendor Bill AP', 'model' => VendorBill::class, 'title' => 'ref_no'],
            'expense_request' => ['label' => 'Expense Request', 'model' => ExpenseRequest::class, 'title' => 'request_no'],
            'do_payment_request' => ['label' => 'DO Payment Request', 'model' => DoPaymentRequest::class, 'title' => 'request_no'],
        ];
    }

    public function index(Request $request)
    {
        $map = $this->entityMap();
        $filter = $request->query('entity', 'ALL');

        $deletedItems = collect();
        foreach ($map as $key => $cfg) {
            if ($filter !== 'ALL' && $filter !== $key) {
                continue;
            }
            $modelClass = $cfg['model'];
            $titleCol = $cfg['title'];
            $rows = $modelClass::onlyTrashed()->latest('deleted_at')->take(30)->get();
            foreach ($rows as $row) {
                $deletedItems->push([
                    'entity_key' => $key,
                    'entity_label' => $cfg['label'],
                    'id' => $row->id,
                    'title' => $row->{$titleCol} ?? $row->id,
                    'deleted_at' => $row->deleted_at,
                ]);
            }
        }

        $deletedItems = $deletedItems->sortByDesc('deleted_at')->values();

        return view('settings.recycle_bin', [
            'entityMap' => $map,
            'filter' => $filter,
            'deletedItems' => $deletedItems,
        ]);
    }

    public function restore(Request $request, string $entity, string $id)
    {
        $map = $this->entityMap();
        if (!isset($map[$entity])) {
            abort(404, 'Tipe entitas tidak valid.');
        }

        $modelClass = $map[$entity]['model'];
        $record = $modelClass::onlyTrashed()->findOrFail($id);
        $record->restore();

        AuditLog::record('RESTORE_RECORD', class_basename($modelClass), $record->id, ['deleted' => true], ['restored' => true]);

        return back()->with('success', "{$map[$entity]['label']} [{$id}] berhasil dipulihkan dari Recycle Bin.");
    }
}
