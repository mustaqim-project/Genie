<?php

declare(strict_types=1);

namespace App\Services\MasterData;

use App\Http\Controllers\AssetManagementController;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\CashBankAccount;
use App\Models\CeisaReference;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\ClientWarehouse;
use App\Models\Holiday;
use App\Models\MasterCostItem;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\SystemSetting;
use App\Models\TaxRule;
use App\Models\VendorRate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class DynamicMasterService
{
    public const SUPPORTED_ENTITIES = [
        'clients',
        'warehouses',
        'vendors',
        'vendor_rates',
        'master_cost_items',
        'chart_of_accounts',
        'cash_bank_accounts',
        'tax_rules',
        'ceisa_references',
        'holidays',
        'asset_categories',
    ];

    public function normalizeType(string $type): string
    {
        $key = strtolower(str_replace('-', '_', trim($type)));

        return match ($key) {
            'client', 'clients' => 'clients',
            'warehouse', 'warehouses', 'client_warehouse', 'client_warehouses' => 'warehouses',
            'vendor', 'vendors', 'shipping_vendor', 'shipping_vendors' => 'vendors',
            'vendor_rate', 'vendor_rates' => 'vendor_rates',
            'cost_item', 'cost_items', 'master_cost_item', 'master_cost_items' => 'master_cost_items',
            'coa', 'chart_of_account', 'chart_of_accounts' => 'chart_of_accounts',
            'cash_bank', 'cash_banks', 'cash_bank_account', 'cash_bank_accounts' => 'cash_bank_accounts',
            'tax_rule', 'tax_rules' => 'tax_rules',
            'ceisa_reference', 'ceisa_references' => 'ceisa_references',
            'holiday', 'holidays' => 'holidays',
            'asset_category', 'asset_categories' => 'asset_categories',
            default => throw new \InvalidArgumentException("Tipe master data '{$type}' tidak dikenali."),
        };
    }

    /**
     * @return array<int, string>
     */
    public function requiredPermissions(string $type, string $mode = 'read'): array
    {
        $canonical = $this->normalizeType($type);

        return match ($canonical) {
            'clients', 'warehouses' => $mode === 'read' ? ['crm.view'] : ['crm.manage'],
            'vendors' => $mode === 'read' ? ['document.view', 'do.view', 'traffic.view', 'setting.manage'] : ['setting.manage', 'do.manage', 'traffic.manage'],
            'vendor_rates' => $mode === 'read' ? ['crm.view', 'finance.view', 'do.view', 'traffic.view'] : ['crm.manage', 'finance.manage', 'setting.manage'],
            'master_cost_items' => $mode === 'read' ? ['finance.view', 'crm.view', 'accounting.view'] : ['finance.manage', 'accounting.manage', 'setting.manage'],
            'chart_of_accounts' => $mode === 'read' ? ['accounting.view', 'finance.view'] : ['accounting.manage', 'setting.manage'],
            'cash_bank_accounts' => $mode === 'read' ? ['finance.view', 'accounting.view'] : ['finance.manage', 'accounting.manage'],
            'tax_rules' => $mode === 'read' ? ['finance.view', 'accounting.view'] : ['finance.manage', 'accounting.manage', 'setting.manage'],
            'ceisa_references' => $mode === 'read' ? ['document.view', 'setting.manage'] : ['setting.manage', 'document.edit'],
            'holidays' => $mode === 'read' ? ['hrm.view', 'dashboard.view'] : ['hrm.manage', 'setting.manage'],
            'asset_categories' => $mode === 'read' ? ['hrm.view', 'accounting.view'] : ['hrm.manage', 'setting.manage'],
        };
    }

    public function list(string $type, array $filters = []): array
    {
        $canonical = $this->normalizeType($type);
        $search = trim((string) ($filters['search'] ?? ''));
        $limit = min(max((int) ($filters['limit'] ?? 50), 1), 200);
        $onlyActive = array_key_exists('is_active', $filters) ? (bool) $filters['is_active'] : null;

        if ($canonical === 'asset_categories') {
            $map = AssetManagementController::categoriesMap();
            $items = [];
            foreach ($map as $code => $label) {
                if ($search !== '' && !str_contains(strtolower($code . ' ' . $label), strtolower($search))) {
                    continue;
                }
                $items[] = ['code' => $code, 'label' => $label];
            }
            return ['entity' => $canonical, 'items' => array_slice($items, 0, $limit), 'count' => count($items)];
        }

        $query = match ($canonical) {
            'clients' => Client::query()->orderBy('name'),
            'warehouses' => ClientWarehouse::with('client:id,code,name')->orderBy('name'),
            'vendors' => ShippingVendor::query()->orderBy('name'),
            'vendor_rates' => VendorRate::with('vendor:id,code,name,vendor_type')->orderBy('service_type'),
            'master_cost_items' => MasterCostItem::with('account:id,code,name')->orderBy('code'),
            'chart_of_accounts' => ChartOfAccount::query()->orderBy('code'),
            'cash_bank_accounts' => CashBankAccount::with('coaAccount:id,code,name')->orderBy('name'),
            'tax_rules' => TaxRule::query()->orderBy('tax_type')->latest('effective_from'),
            'ceisa_references' => CeisaReference::query()->orderBy('category')->orderBy('code'),
            'holidays' => Holiday::query()->orderBy('date'),
        };

        if ($onlyActive !== null) {
            $query->where('is_active', $onlyActive);
        }

        if ($canonical === 'ceisa_references' && !empty($filters['category'])) {
            $query->where('category', strtoupper((string) $filters['category']));
        }
        if ($canonical === 'warehouses' && !empty($filters['client_id'])) {
            $query->where('client_id', $filters['client_id']);
        }
        if ($canonical === 'vendor_rates' && !empty($filters['shipping_vendor_id'])) {
            $query->where('shipping_vendor_id', $filters['shipping_vendor_id']);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($canonical, $search) {
                $like = "%{$search}%";
                match ($canonical) {
                    'clients' => $q->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('npwp', 'like', $like),
                    'warehouses' => $q->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('city', 'like', $like),
                    'vendors' => $q->where('name', 'like', $like)->orWhere('code', 'like', $like),
                    'vendor_rates' => $q->where('rate_code', 'like', $like)->orWhere('route_origin', 'like', $like)->orWhere('route_destination', 'like', $like),
                    'master_cost_items', 'chart_of_accounts', 'ceisa_references' => $q->where('code', 'like', $like)->orWhere('name', 'like', $like),
                    'cash_bank_accounts' => $q->where('name', 'like', $like)->orWhere('bank', 'like', $like)->orWhere('account_no', 'like', $like),
                    'tax_rules' => $q->where('tax_type', 'like', $like)->orWhere('tax_base_description', 'like', $like),
                    'holidays' => $q->where('name', 'like', $like)->orWhere('kind', 'like', $like),
                };
            });
        }

        $items = $query->limit($limit)->get();

        return [
            'entity' => $canonical,
            'count' => $items->count(),
            'items' => $items->toArray(),
        ];
    }

    public function create(string $type, array $payload): array
    {
        $canonical = $this->normalizeType($type);

        if ($canonical === 'asset_categories') {
            $data = Validator::make($payload, [
                'code' => 'required|string|max:40|regex:/^[A-Z0-9_]+$/',
                'label' => 'required|string|max:120',
            ])->validate();

            $map = AssetManagementController::categoriesMap();
            $code = strtoupper(trim($data['code']));
            $map[$code] = trim($data['label']);
            SystemSetting::set('asset_categories', $map, 'assets');
            AuditLog::record('CREATE_ASSET_CATEGORY', 'AssetCategory', $code, null, ['label' => $map[$code]]);

            return ['entity' => $canonical, 'item' => ['code' => $code, 'label' => $map[$code]]];
        }

        $model = match ($canonical) {
            'clients' => $this->createClient($payload),
            'warehouses' => $this->createWarehouse($payload),
            'vendors' => $this->createVendor($payload),
            'vendor_rates' => $this->createVendorRate($payload),
            'master_cost_items' => $this->createMasterCostItem($payload),
            'chart_of_accounts' => $this->createCoa($payload),
            'cash_bank_accounts' => $this->createCashBank($payload),
            'tax_rules' => $this->createTaxRule($payload),
            'ceisa_references' => $this->createCeisaReference($payload),
            'holidays' => $this->createHoliday($payload),
        };

        AuditLog::record('MASTER_CREATE', class_basename($model), (string) $model->id, null, $model->toArray());

        return ['entity' => $canonical, 'item' => $model->fresh()->toArray()];
    }

    public function update(string $type, string $id, array $payload): array
    {
        $canonical = $this->normalizeType($type);

        if ($canonical === 'asset_categories') {
            $data = Validator::make($payload, [
                'label' => 'required|string|max:120',
            ])->validate();

            $map = AssetManagementController::categoriesMap();
            $code = strtoupper(trim($id));
            if (!isset($map[$code])) {
                throw new \DomainException("Kategori aset '{$code}' tidak ditemukan.");
            }
            $old = $map[$code];
            $map[$code] = trim($data['label']);
            SystemSetting::set('asset_categories', $map, 'assets');
            AuditLog::record('UPDATE_ASSET_CATEGORY', 'AssetCategory', $code, ['label' => $old], ['label' => $map[$code]]);

            return ['entity' => $canonical, 'item' => ['code' => $code, 'label' => $map[$code]]];
        }

        $model = match ($canonical) {
            'clients' => $this->updateClient($id, $payload),
            'warehouses' => $this->updateWarehouse($id, $payload),
            'vendors' => $this->updateVendor($id, $payload),
            'vendor_rates' => $this->updateVendorRate($id, $payload),
            'master_cost_items' => $this->updateMasterCostItem($id, $payload),
            'chart_of_accounts' => $this->updateCoa($id, $payload),
            'cash_bank_accounts' => $this->updateCashBank($id, $payload),
            'tax_rules' => $this->updateTaxRule($id, $payload),
            'ceisa_references' => $this->updateCeisaReference($id, $payload),
            'holidays' => $this->updateHoliday($id, $payload),
        };

        AuditLog::record('MASTER_UPDATE', class_basename($model), (string) $model->id, null, $model->toArray());

        return ['entity' => $canonical, 'item' => $model->fresh()->toArray()];
    }

    public function softDelete(string $type, string $id, ?string $reason = null): array
    {
        $canonical = $this->normalizeType($type);

        if ($canonical === 'asset_categories') {
            $code = strtoupper(trim($id));
            $map = AssetManagementController::categoriesMap();
            if (!isset($map[$code])) {
                throw new \DomainException("Kategori aset '{$code}' tidak ditemukan.");
            }
            if (Asset::where('category', $code)->exists()) {
                throw new \DomainException("Kategori aset '{$code}' tidak dapat dihapus karena masih digunakan oleh data aset.");
            }
            $old = $map[$code];
            unset($map[$code]);
            SystemSetting::set('asset_categories', $map, 'assets');
            AuditLog::record('DELETE_ASSET_CATEGORY', 'AssetCategory', $code, ['label' => $old], ['reason' => $reason]);

            return ['entity' => $canonical, 'deleted_id' => $code];
        }

        $model = match ($canonical) {
            'clients' => $this->deleteClient($id),
            'warehouses' => tap(ClientWarehouse::findOrFail($id))->delete(),
            'vendors' => $this->deleteVendor($id),
            'vendor_rates' => tap(VendorRate::findOrFail($id))->delete(),
            'master_cost_items' => tap(MasterCostItem::findOrFail($id))->delete(),
            'chart_of_accounts' => $this->deleteCoa($id),
            'cash_bank_accounts' => $this->deleteCashBank($id),
            'tax_rules' => tap(TaxRule::findOrFail($id))->delete(),
            'ceisa_references' => tap(CeisaReference::findOrFail($id), fn (CeisaReference $r) => CeisaReference::clearCache($r->category))->delete(),
            'holidays' => tap(Holiday::findOrFail($id))->delete(),
        };

        if ($model instanceof CeisaReference) {
            CeisaReference::clearCache($model->category);
        }

        AuditLog::record('MASTER_SOFT_DELETE', class_basename($model), (string) $model->id, ['active' => true], ['deleted' => true, 'reason' => $reason]);

        return ['entity' => $canonical, 'deleted_id' => (string) $model->id];
    }

    protected function createClient(array $payload): Client
    {
        $data = Validator::make($payload, [
            'name' => 'required|string|max:180',
            'code' => 'nullable|string|max:40|unique:clients,code',
            'npwp' => 'nullable|string|max:40',
            'client_type' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:150',
            'phone' => 'nullable|string|max:40',
            'pic_name' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $data['code'] = $data['code'] ?? ('CL-' . strtoupper(substr(uniqid(), -6)));
        $data['client_type'] = $data['client_type'] ?? 'IMPORTIR_UMUM';
        $data['is_active'] = $data['is_active'] ?? true;

        return Client::create($data);
    }

    protected function updateClient(string $id, array $payload): Client
    {
        $client = Client::findOrFail($id);
        $data = Validator::make($payload, [
            'name' => 'sometimes|required|string|max:180',
            'code' => ['sometimes', 'string', 'max:40', Rule::unique('clients', 'code')->ignore($client->id)],
            'npwp' => 'nullable|string|max:40',
            'client_type' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:150',
            'phone' => 'nullable|string|max:40',
            'pic_name' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $client->update($data);
        return $client;
    }

    protected function deleteClient(string $id): Client
    {
        $client = Client::findOrFail($id);
        if (Shipment::where('client_id', $client->id)->whereNotIn('status_tahap', ['COMPLETED', 'CLOSED', 'CANCELLED'])->exists()) {
            throw new \DomainException('Klien tidak dapat dihapus karena masih memiliki Shipment aktif.');
        }
        if (ClientInvoice::where('client_id', $client->id)->whereIn('status', ['UNPAID', 'PARTIALLY_PAID', 'OVERDUE'])->exists()) {
            throw new \DomainException('Klien tidak dapat dihapus karena masih memiliki Invoice yang belum lunas.');
        }
        $client->delete();
        return $client;
    }

    protected function createWarehouse(array $payload): ClientWarehouse
    {
        $data = Validator::make($payload, [
            'client_id' => 'required|uuid|exists:clients,id',
            'code' => 'nullable|string|max:40',
            'name' => 'required|string|max:180',
            'address' => 'required|string|max:1000',
            'city' => 'nullable|string|max:100',
            'pic_name' => 'nullable|string|max:120',
            'pic_phone' => 'nullable|string|max:40',
            'geofence_radius_m' => 'nullable|integer|min:20|max:5000',
            'is_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ])->validate();

        return ClientWarehouse::create($data);
    }

    protected function updateWarehouse(string $id, array $payload): ClientWarehouse
    {
        $wh = ClientWarehouse::findOrFail($id);
        $data = Validator::make($payload, [
            'code' => 'nullable|string|max:40',
            'name' => 'sometimes|required|string|max:180',
            'address' => 'sometimes|required|string|max:1000',
            'city' => 'nullable|string|max:100',
            'pic_name' => 'nullable|string|max:120',
            'pic_phone' => 'nullable|string|max:40',
            'geofence_radius_m' => 'nullable|integer|min:20|max:5000',
            'is_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $wh->update($data);
        return $wh;
    }

    protected function createVendor(array $payload): ShippingVendor
    {
        $data = Validator::make($payload, [
            'code' => 'nullable|string|max:40|unique:shipping_vendors,code',
            'vendor_type' => 'nullable|in:SHIPPING_LINE,TRUCKING',
            'name' => 'required|string|max:180',
            'pic_name' => 'nullable|string|max:120',
            'pic_email' => 'nullable|email|max:150',
            'pic_phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $data['code'] = $data['code'] ?? ('VND-' . strtoupper(substr(uniqid(), -6)));
        $data['vendor_type'] = $data['vendor_type'] ?? ShippingVendor::TYPE_SHIPPING_LINE;
        $data['is_active'] = $data['is_active'] ?? true;

        return ShippingVendor::create($data);
    }

    protected function updateVendor(string $id, array $payload): ShippingVendor
    {
        $vendor = ShippingVendor::findOrFail($id);
        $data = Validator::make($payload, [
            'code' => ['sometimes', 'string', 'max:40', Rule::unique('shipping_vendors', 'code')->ignore($vendor->id)],
            'vendor_type' => 'nullable|in:SHIPPING_LINE,TRUCKING',
            'name' => 'sometimes|required|string|max:180',
            'pic_name' => 'nullable|string|max:120',
            'pic_email' => 'nullable|email|max:150',
            'pic_phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $vendor->update($data);
        return $vendor;
    }

    protected function deleteVendor(string $id): ShippingVendor
    {
        $vendor = ShippingVendor::findOrFail($id);
        if (Shipment::where('shipping_vendor_id', $vendor->id)->whereNotIn('status_tahap', ['COMPLETED', 'CLOSED', 'CANCELLED'])->exists()) {
            throw new \DomainException('Vendor tidak dapat dihapus karena masih terhubung dengan Shipment aktif.');
        }
        $vendor->delete();
        return $vendor;
    }

    protected function createVendorRate(array $payload): VendorRate
    {
        $data = Validator::make($payload, [
            'shipping_vendor_id' => 'required|uuid|exists:shipping_vendors,id',
            'rate_code' => 'nullable|string|max:40',
            'service_type' => 'nullable|string|max:60',
            'route_origin' => 'nullable|string|max:120',
            'route_destination' => 'nullable|string|max:120',
            'container_size' => 'nullable|string|max:30',
            'unit' => 'nullable|string|max:30',
            'currency' => 'nullable|string|max:10',
            'rate_amount' => 'required|numeric|min:0',
            'valid_from' => 'nullable|date',
            'valid_to' => 'nullable|date',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $data['service_type'] = $data['service_type'] ?? 'TRUCKING';
        $data['unit'] = $data['unit'] ?? 'CONTAINER';
        $data['currency'] = strtoupper((string) ($data['currency'] ?? 'IDR'));
        $data['is_active'] = $data['is_active'] ?? true;

        return VendorRate::create($data);
    }

    protected function updateVendorRate(string $id, array $payload): VendorRate
    {
        $rate = VendorRate::findOrFail($id);
        $data = Validator::make($payload, [
            'rate_code' => 'nullable|string|max:40',
            'service_type' => 'nullable|string|max:60',
            'route_origin' => 'nullable|string|max:120',
            'route_destination' => 'nullable|string|max:120',
            'container_size' => 'nullable|string|max:30',
            'unit' => 'nullable|string|max:30',
            'currency' => 'nullable|string|max:10',
            'rate_amount' => 'sometimes|required|numeric|min:0',
            'valid_from' => 'nullable|date',
            'valid_to' => 'nullable|date',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $rate->update($data);
        return $rate;
    }

    protected function createMasterCostItem(array $payload): MasterCostItem
    {
        $data = Validator::make($payload, [
            'code' => 'required|string|max:40',
            'name' => 'required|string|max:180',
            'category' => 'nullable|string|max:50',
            'account_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'default_unit' => 'nullable|string|max:30',
            'default_price_idr' => 'required|numeric|min:0',
            'is_taxable_ppn' => 'nullable|boolean',
            'is_reimbursable' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string|max:500',
        ])->validate();

        $data['code'] = strtoupper(trim($data['code']));
        $data['category'] = $data['category'] ?? 'JASA_PPJK';
        $data['default_unit'] = $data['default_unit'] ?? 'SHIPMENT';
        $data['is_taxable_ppn'] = $data['is_taxable_ppn'] ?? true;
        $data['is_reimbursable'] = $data['is_reimbursable'] ?? false;
        $data['is_active'] = $data['is_active'] ?? true;

        return MasterCostItem::create($data);
    }

    protected function updateMasterCostItem(string $id, array $payload): MasterCostItem
    {
        $item = MasterCostItem::findOrFail($id);
        $data = Validator::make($payload, [
            'code' => ['sometimes', 'required', 'string', 'max:40', Rule::unique('master_cost_items', 'code')->ignore($item->id)],
            'name' => 'sometimes|required|string|max:180',
            'category' => 'nullable|string|max:50',
            'account_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'default_unit' => 'nullable|string|max:30',
            'default_price_idr' => 'sometimes|numeric|min:0',
            'is_taxable_ppn' => 'nullable|boolean',
            'is_reimbursable' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string|max:500',
        ])->validate();

        $item->update($data);
        return $item;
    }

    protected function createCoa(array $payload): ChartOfAccount
    {
        $data = Validator::make($payload, [
            'code' => 'required|string|max:30',
            'name' => 'required|string|max:160',
            'type' => 'required|in:ASSET,LIABILITY,EQUITY,REVENUE,EXPENSE',
            'parent_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'description' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $data['is_active'] = $data['is_active'] ?? true;
        return ChartOfAccount::create($data);
    }

    protected function updateCoa(string $id, array $payload): ChartOfAccount
    {
        $coa = ChartOfAccount::findOrFail($id);
        $data = Validator::make($payload, [
            'code' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('chart_of_accounts', 'code')->ignore($coa->id)],
            'name' => 'sometimes|required|string|max:160',
            'type' => 'sometimes|required|in:ASSET,LIABILITY,EQUITY,REVENUE,EXPENSE',
            'parent_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'description' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $coa->update($data);
        return $coa;
    }

    protected function deleteCoa(string $id): ChartOfAccount
    {
        $coa = ChartOfAccount::findOrFail($id);
        if (!$coa->canBeDeleted()) {
            throw new \DomainException("Akun COA [{$coa->code}] sudah memiliki transaksi jurnal atau sub-akun.");
        }
        $coa->delete();
        return $coa;
    }

    protected function createCashBank(array $payload): CashBankAccount
    {
        $data = Validator::make($payload, [
            'name' => 'required|string|max:100',
            'bank' => 'required|string|max:100',
            'account_no' => 'required|string|max:50|unique:cash_bank_accounts,account_no',
            'coa_account_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $data['is_active'] = $data['is_active'] ?? true;
        return CashBankAccount::create($data);
    }

    protected function updateCashBank(string $id, array $payload): CashBankAccount
    {
        $acc = CashBankAccount::findOrFail($id);
        $data = Validator::make($payload, [
            'name' => 'sometimes|required|string|max:100',
            'bank' => 'sometimes|required|string|max:100',
            'account_no' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('cash_bank_accounts', 'account_no')->ignore($acc->id)],
            'coa_account_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $acc->update($data);
        return $acc;
    }

    protected function deleteCashBank(string $id): CashBankAccount
    {
        $acc = CashBankAccount::findOrFail($id);
        if ($acc->transactions()->exists()) {
            throw new \DomainException("Rekening [{$acc->name}] tidak dapat dihapus karena sudah memiliki riwayat mutasi kas/bank.");
        }
        $acc->delete();
        return $acc;
    }

    protected function createTaxRule(array $payload): TaxRule
    {
        $data = Validator::make($payload, [
            'tax_type' => 'required|string|max:60',
            'rate_pct' => 'required|numeric|min:0|max:100',
            'tax_base_description' => 'nullable|string|max:255',
            'effective_from' => 'required|date',
            'effective_until' => 'nullable|date',
            'regulatory_reference' => 'nullable|string|max:120',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $data['tax_type'] = strtoupper(trim($data['tax_type']));
        $data['is_active'] = $data['is_active'] ?? true;
        return TaxRule::create($data);
    }

    protected function updateTaxRule(string $id, array $payload): TaxRule
    {
        $rule = TaxRule::findOrFail($id);
        $data = Validator::make($payload, [
            'tax_type' => 'sometimes|required|string|max:60',
            'rate_pct' => 'sometimes|required|numeric|min:0|max:100',
            'tax_base_description' => 'nullable|string|max:255',
            'effective_from' => 'sometimes|required|date',
            'effective_until' => 'nullable|date',
            'regulatory_reference' => 'nullable|string|max:120',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $rule->update($data);
        return $rule;
    }

    protected function createCeisaReference(array $payload): CeisaReference
    {
        $data = Validator::make($payload, [
            'category' => 'required|string|max:60',
            'code' => 'required|string|max:60',
            'name' => 'required|string|max:180',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $data['category'] = strtolower(trim($data['category']));
        $data['code'] = strtoupper(trim($data['code']));
        $data['is_active'] = $data['is_active'] ?? true;
        $ref = CeisaReference::create($data);
        CeisaReference::clearCache($ref->category);
        return $ref;
    }

    protected function updateCeisaReference(string $id, array $payload): CeisaReference
    {
        $ref = CeisaReference::findOrFail($id);
        $data = Validator::make($payload, [
            'name' => 'sometimes|required|string|max:180',
            'is_active' => 'nullable|boolean',
        ])->validate();

        $ref->update($data);
        CeisaReference::clearCache($ref->category);
        return $ref;
    }

    protected function createHoliday(array $payload): Holiday
    {
        $data = Validator::make($payload, [
            'date' => 'required|date',
            'name' => 'required|string|max:180',
            'kind' => 'nullable|string|max:40',
            'is_port_holiday' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ])->validate();

        $data['kind'] = strtoupper((string) ($data['kind'] ?? 'NATIONAL'));
        $data['is_port_holiday'] = $data['is_port_holiday'] ?? false;
        $data['is_active'] = $data['is_active'] ?? true;

        return Holiday::create($data);
    }

    protected function updateHoliday(string $id, array $payload): Holiday
    {
        $h = Holiday::findOrFail($id);
        $data = Validator::make($payload, [
            'date' => 'sometimes|required|date',
            'name' => 'sometimes|required|string|max:180',
            'kind' => 'nullable|string|max:40',
            'is_port_holiday' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ])->validate();

        $h->update($data);
        return $h;
    }
}
