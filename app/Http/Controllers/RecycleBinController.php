<?php

namespace App\Http\Controllers;

use App\Models\AnnualBudget;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\CashBankAccount;
use App\Models\CeisaExchangeRate;
use App\Models\CeisaReference;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientHsCode;
use App\Models\ClientInvoice;
use App\Models\ClientWarehouse;
use App\Models\CompanyDeed;
use App\Models\CrmContact;
use App\Models\CrmTemplate;
use App\Models\DoPaymentRequest;
use App\Models\EmailAccount;
use App\Models\EmailAutomationRule;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\ExpenseRequest;
use App\Models\Holiday;
use App\Models\ImportSource;
use App\Models\LeaveBalance;
use App\Models\MasterCostItem;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\Shareholder;
use App\Models\Shift;
use App\Models\Shipment;
use App\Models\ShipmentStageSla;
use App\Models\ShippingVendor;
use App\Models\StagePrerequisite;
use App\Models\TaxRule;
use App\Models\VendorBill;
use App\Models\VendorRate;
use App\Models\WorkLocation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class RecycleBinController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:setting.recycle_bin.manage|setting.manage'),
        ];
    }

    protected function entityMap(): array
    {
        return [
            'client' => ['label' => 'Master Klien', 'model' => Client::class, 'title' => 'name'],
            'crm_contact' => ['label' => 'Kontak PIC Klien', 'model' => CrmContact::class, 'title' => 'name'],
            'client_warehouse' => ['label' => 'Gudang / Alamat Klien', 'model' => ClientWarehouse::class, 'title' => 'name'],
            'vendor' => ['label' => 'Master Vendor', 'model' => ShippingVendor::class, 'title' => 'name'],
            'vendor_rate' => ['label' => 'Tarif Vendor Logistik', 'model' => VendorRate::class, 'title' => 'rate_code'],
            'chart_of_account' => ['label' => 'Master Akun COA', 'model' => ChartOfAccount::class, 'title' => 'name'],
            'master_cost_item' => ['label' => 'Master Komponen Biaya', 'model' => MasterCostItem::class, 'title' => 'name'],
            'cash_bank_account' => ['label' => 'Akun Kas & Bank', 'model' => CashBankAccount::class, 'title' => 'name'],
            'tax_rule' => ['label' => 'Master Aturan Pajak', 'model' => TaxRule::class, 'title' => 'tax_type'],
            'ceisa_exchange_rate' => ['label' => 'Kurs Pajak CEISA', 'model' => CeisaExchangeRate::class, 'title' => 'kode_valuta'],
            'company_deed' => ['label' => 'Akta Perusahaan', 'model' => CompanyDeed::class, 'title' => 'deed_title'],
            'shareholder' => ['label' => 'Pemegang Saham', 'model' => Shareholder::class, 'title' => 'shareholder_name'],
            'annual_budget' => ['label' => 'Anggaran Tahunan (RKAP)', 'model' => AnnualBudget::class, 'title' => 'cost_center_name'],
            'ceisa_reference' => ['label' => 'Referensi Kepabeanan CEISA', 'model' => CeisaReference::class, 'title' => 'name'],
            'stage_prerequisite' => ['label' => 'Prasyarat Tahapan Shipment', 'model' => StagePrerequisite::class, 'title' => 'stage_name'],
            'shipment_stage_sla' => ['label' => 'Konfigurasi SLA Tahapan', 'model' => ShipmentStageSla::class, 'title' => 'title'],
            'employee' => ['label' => 'Pegawai (HRM)', 'model' => Employee::class, 'title' => 'full_name'],
            'employment_contract' => ['label' => 'Kontrak Kerja Pegawai', 'model' => EmploymentContract::class, 'title' => 'number'],
            'leave_balance' => ['label' => 'Kuota Cuti Pegawai', 'model' => LeaveBalance::class, 'title' => 'kind'],
            'holiday' => ['label' => 'Hari Libur Nasional & Pelabuhan', 'model' => Holiday::class, 'title' => 'name'],
            'asset' => ['label' => 'Aset Perusahaan', 'model' => Asset::class, 'title' => 'name'],
            'work_location' => ['label' => 'Lokasi Geofence', 'model' => WorkLocation::class, 'title' => 'name'],
            'shift' => ['label' => 'Shift Kerja', 'model' => Shift::class, 'title' => 'name'],
            'email_account' => ['label' => 'Akun Email Divisi', 'model' => EmailAccount::class, 'title' => 'email_address'],
            'email_automation_rule' => ['label' => 'Aturan Otomasi Email', 'model' => EmailAutomationRule::class, 'title' => 'name'],
            'crm_template' => ['label' => 'Template WhatsApp & CRM', 'model' => CrmTemplate::class, 'title' => 'name'],
            'import_source' => ['label' => 'Sumber Mapping Batch Import', 'model' => ImportSource::class, 'title' => 'target_model'],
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
