<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CeisaReference;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\VendorRate;
use App\Services\Security\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class VendorController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:vendor.view|vendor.create|vendor.edit|do.view|setting.view|crm.view|traffic.view', only: ['index', 'show', 'lookupRates']),
            new Middleware('permission:vendor.export|vendor.view|do.view|setting.view|crm.view|traffic.view', only: ['export']),
            new Middleware('permission:vendor.create|do.manage|setting.manage|crm.manage|traffic.process', only: ['store', 'storeRate']),
            new Middleware('permission:vendor.edit|do.manage|setting.manage|crm.manage|traffic.process', only: ['update', 'toggleStatus', 'updateRate', 'toggleRate']),
            new Middleware('permission:vendor.delete|do.manage|setting.manage|crm.manage|traffic.process', only: ['destroy', 'destroyRate']),
        ];
    }

    /**
     * Tampilkan daftar Master Vendor (Vendor Pelayaran & Vendor Pengiriman Truk).
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $vendorType = strtoupper(trim((string) $request->query('vendor_type', '')));
        $statusFilter = strtolower(trim((string) $request->query('status', '')));

        $query = ShippingVendor::withCount('shipments')->latest();

        if (in_array($vendorType, [ShippingVendor::TYPE_SHIPPING_LINE, ShippingVendor::TYPE_TRUCKING], true)) {
            $query->where('vendor_type', $vendorType);
        }

        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('pic_name', 'like', "%{$search}%")
                    ->orWhere('pic_email', 'like', "%{$search}%")
                    ->orWhere('service_area', 'like', "%{$search}%")
                    ->orWhere('fleet_types', 'like', "%{$search}%");
            });
        }

        $vendors = $query->paginate(15)->withQueryString();

        $agg = ShippingVendor::selectRaw("
            COUNT(*) as total_count,
            SUM(CASE WHEN vendor_type = 'SHIPPING_LINE' THEN 1 ELSE 0 END) as shipping_count,
            SUM(CASE WHEN vendor_type = 'TRUCKING' THEN 1 ELSE 0 END) as trucking_count,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count
        ")->first();

        $stats = [
            'total' => (int) ($agg->total_count ?? 0),
            'shipping' => (int) ($agg->shipping_count ?? 0),
            'trucking' => (int) ($agg->trucking_count ?? 0),
            'active' => (int) ($agg->active_count ?? 0),
        ];

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'stats' => $stats,
                'data' => $vendors,
            ]);
        }

        return view('vendors.index', compact('vendors', 'search', 'vendorType', 'statusFilter', 'stats'));
    }

    /**
     * Ekspor daftar Master Vendor ke CSV (UTF-8 BOM).
     */
    public function export(Request $request)
    {
        $filename = 'master_vendor_' . date('Ymd_His') . '.csv';
        $vendorType = strtoupper(trim((string) $request->query('vendor_type', '')));
        $search = trim((string) $request->query('search', ''));

        return response()->streamDownload(function () use ($vendorType, $search) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'KODE_VENDOR', 'TIPE_VENDOR', 'NAMA_PERUSAHAAN', 'NPWP', 'PIC_NAME', 'PIC_EMAIL',
                'PIC_PHONE', 'JENIS_ARMADA_LAYANAN', 'AREA_OPERASIONAL', 'BANK', 'NO_REKENING', 'ATAS_NAMA', 'STATUS',
            ]);

            $query = ShippingVendor::orderBy('vendor_type')->orderBy('name');
            if (in_array($vendorType, [ShippingVendor::TYPE_SHIPPING_LINE, ShippingVendor::TYPE_TRUCKING], true)) {
                $query->where('vendor_type', $vendorType);
            }
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('pic_name', 'like', "%{$search}%");
                });
            }

            $query->chunk(200, function ($rows) use ($handle) {
                foreach ($rows as $v) {
                    fputcsv($handle, CsvSanitizer::escapeRow([
                        $v->code,
                        $v->vendor_type_label,
                        $v->name,
                        $v->npwp ?? '-',
                        $v->pic_name ?? '-',
                        $v->pic_email ?? '-',
                        $v->pic_phone ?? '-',
                        $v->fleet_types ?? '-',
                        $v->service_area ?? '-',
                        $v->bank_name ?? '-',
                        $v->bank_account_no ?? '-',
                        $v->bank_account_name ?? '-',
                        $v->is_active ? 'AKTIF' : 'NONAKTIF',
                    ]));
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Simpan Master Vendor baru (Pelayaran atau Pengiriman Truk).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'vendor_type' => 'nullable|string|in:SHIPPING_LINE,TRUCKING',
            'code' => 'nullable|string|max:30|unique:shipping_vendors,code',
            'pic_name' => 'nullable|string|max:100',
            'pic_email' => 'nullable|email|max:100',
            'pic_phone' => 'nullable|string|max:50',
            'portal_url' => 'nullable|url|max:255',
            'address' => 'nullable|string',
            'npwp' => 'nullable|string|max:40',
            'fleet_types' => 'nullable|string|max:255',
            'service_area' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:100',
            'bank_account_no' => 'nullable|string|max:50',
            'bank_account_name' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        $type = $validated['vendor_type'] ?? ShippingVendor::TYPE_SHIPPING_LINE;

        if (empty($validated['code'])) {
            $prefix = $type === ShippingVendor::TYPE_TRUCKING ? 'TRK-' : 'SHP-';
            $seq = ShippingVendor::withTrashed()->count() + 1;
            do {
                $candidate = $prefix . 'VND-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
                $seq++;
            } while (ShippingVendor::withTrashed()->where('code', $candidate)->exists());
            $validated['code'] = $candidate;
        }

        $vendor = ShippingVendor::create(array_merge($validated, [
            'vendor_type' => $type,
            'is_active' => true,
        ]));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => "Vendor {$vendor->name} berhasil ditambahkan.",
                'data' => $vendor,
            ]);
        }

        return back()->with('success', "{$vendor->vendor_type_label} [{$vendor->name} - {$vendor->code}] berhasil didaftarkan.");
    }

    /**
     * Tampilkan detail vendor.
     */
    public function show(string $id)
    {
        $vendor = ShippingVendor::with([
            'shipments' => function ($q) {
                $q->latest()->take(10);
            },
            'rates',
        ])->withCount(['shipments', 'rates'])->findOrFail($id);

        $truckingShipments = $vendor->isTrucking()
            ? Shipment::where('trucking_vendor_name', 'like', "%{$vendor->name}%")->latest()->take(10)->get()
            : collect();
        $vendorRates = $vendor->rates;
        $ports = CeisaReference::options('pelabuhan');

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'status' => 'success',
                'data' => $vendor,
                'trucking_shipments' => $truckingShipments,
                'rates' => $vendorRates,
            ]);
        }

        return view('vendors.show', compact('vendor', 'truckingShipments', 'vendorRates', 'ports'));
    }

    /**
     * Perbarui data vendor.
     */
    public function update(Request $request, string $id)
    {
        $vendor = ShippingVendor::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'vendor_type' => 'nullable|string|in:SHIPPING_LINE,TRUCKING',
            'pic_name' => 'nullable|string|max:100',
            'pic_email' => 'nullable|email|max:100',
            'pic_phone' => 'nullable|string|max:50',
            'portal_url' => 'nullable|url|max:255',
            'address' => 'nullable|string',
            'npwp' => 'nullable|string|max:40',
            'fleet_types' => 'nullable|string|max:255',
            'service_area' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:100',
            'bank_account_no' => 'nullable|string|max:50',
            'bank_account_name' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $vendor->update([
            'name' => trim($validated['name']),
            'vendor_type' => $validated['vendor_type'] ?? ($vendor->vendor_type ?: ShippingVendor::TYPE_SHIPPING_LINE),
            'pic_name' => $validated['pic_name'] ?? null,
            'pic_email' => $validated['pic_email'] ?? null,
            'pic_phone' => $validated['pic_phone'] ?? null,
            'portal_url' => $validated['portal_url'] ?? null,
            'address' => $validated['address'] ?? null,
            'npwp' => $validated['npwp'] ?? null,
            'fleet_types' => $validated['fleet_types'] ?? null,
            'service_area' => $validated['service_area'] ?? null,
            'bank_name' => $validated['bank_name'] ?? null,
            'bank_account_no' => $validated['bank_account_no'] ?? null,
            'bank_account_name' => $validated['bank_account_name'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $vendor->is_active,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => "Data vendor {$vendor->name} berhasil diperbarui.",
                'data' => $vendor->fresh(),
            ]);
        }

        return back()->with('success', "Data {$vendor->vendor_type_label} [{$vendor->name}] berhasil diperbarui.");
    }

    /**
     * Toggle status aktif / nonaktif vendor.
     */
    public function toggleStatus(Request $request, string $id)
    {
        $vendor = ShippingVendor::findOrFail($id);
        $vendor->is_active = !$vendor->is_active;
        $vendor->save();

        $statusStr = $vendor->is_active ? 'diaktifkan' : 'dinonaktifkan';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => "Vendor {$vendor->name} berhasil {$statusStr}.",
                'is_active' => $vendor->is_active,
            ]);
        }

        return back()->with('success', "Vendor {$vendor->name} berhasil {$statusStr}.");
    }

    /**
     * Hapus vendor (soft delete) dengan proteksi shipment aktif.
     */
    public function destroy(string $id)
    {
        $vendor = ShippingVendor::findOrFail($id);

        $activeCount = $vendor->shipments()->whereNull('closed_at')->count();
        if ($activeCount > 0) {
            $err = "Vendor {$vendor->name} tidak dapat dihapus karena masih tertaut pada {$activeCount} shipment aktif. Nonaktifkan statusnya jika tidak digunakan lagi.";
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json(['status' => 'error', 'message' => $err], 422);
            }
            return back()->with('error', $err);
        }

        DB::transaction(function () use ($vendor) {
            $vendor->delete();
            AuditLog::record(
                'SOFT_DELETE_VENDOR',
                'ShippingVendor',
                $vendor->id,
                ['name' => $vendor->name, 'code' => $vendor->code],
                ['status' => 'SOFT_DELETED']
            );
        });

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => "Vendor {$vendor->name} berhasil dipindahkan ke Recycle Bin.",
            ]);
        }

        return back()->with('success', "Vendor {$vendor->name} berhasil dipindahkan ke Recycle Bin.");
    }

    /**
     * Lookup tarif vendor aktif untuk quotation/DO/traffic autocomplete.
     */
    public function lookupRates(Request $request)
    {
        $query = VendorRate::with('vendor:id,name,code,vendor_type')
            ->activeValid();

        if ($request->filled('shipping_vendor_id')) {
            $query->where('shipping_vendor_id', $request->shipping_vendor_id);
        }
        if ($request->filled('service_type')) {
            $query->where('service_type', strtoupper(trim((string) $request->service_type)));
        }
        if ($request->filled('q')) {
            $q = trim((string) $request->q);
            $query->where(function ($sub) use ($q) {
                $sub->where('rate_code', 'like', "%{$q}%")
                    ->orWhere('route_origin', 'like', "%{$q}%")
                    ->orWhere('route_destination', 'like', "%{$q}%")
                    ->orWhere('service_type', 'like', "%{$q}%");
            });
        }

        return response()->json([
            'status' => 'success',
            'data' => $query->orderBy('service_type')->limit(50)->get(),
        ]);
    }

    /**
     * Tambah Tarif Vendor (vendor_rates).
     */
    public function storeRate(Request $request, string $vendorId)
    {
        $vendor = ShippingVendor::findOrFail($vendorId);
        $validated = $request->validate([
            'rate_code' => 'nullable|string|max:40',
            'service_type' => 'required|string|max:60',
            'route_origin' => 'nullable|string|max:120',
            'route_destination' => 'nullable|string|max:120',
            'container_size' => 'nullable|string|max:30',
            'unit' => 'required|string|max:30',
            'currency' => 'required|string|max:10',
            'rate_amount' => 'required|numeric|min:0',
            'valid_from' => 'nullable|date',
            'valid_to' => 'nullable|date|after_or_equal:valid_from',
            'notes' => 'nullable|string',
        ]);

        $rate = VendorRate::create([
            'shipping_vendor_id' => $vendor->id,
            'rate_code' => $validated['rate_code'] ?? strtoupper(substr($validated['service_type'], 0, 3) . '-' . rand(100, 999)),
            'service_type' => strtoupper(trim($validated['service_type'])),
            'route_origin' => $validated['route_origin'] ?? null,
            'route_destination' => $validated['route_destination'] ?? null,
            'container_size' => $validated['container_size'] ?? null,
            'unit' => strtoupper(trim($validated['unit'])),
            'currency' => strtoupper(trim($validated['currency'])),
            'rate_amount' => $validated['rate_amount'],
            'valid_from' => $validated['valid_from'] ?? null,
            'valid_to' => $validated['valid_to'] ?? null,
            'is_active' => true,
            'notes' => $validated['notes'] ?? null,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Tarif vendor berhasil ditambahkan.', 'data' => $rate]);
        }

        return back()->with('success', "Tarif {$rate->service_type} untuk {$vendor->name} berhasil ditambahkan.");
    }

    /**
     * Perbarui Tarif Vendor.
     */
    public function updateRate(Request $request, string $rateId)
    {
        $rate = VendorRate::findOrFail($rateId);
        $validated = $request->validate([
            'rate_code' => 'nullable|string|max:40',
            'service_type' => 'required|string|max:60',
            'route_origin' => 'nullable|string|max:120',
            'route_destination' => 'nullable|string|max:120',
            'container_size' => 'nullable|string|max:30',
            'unit' => 'required|string|max:30',
            'currency' => 'required|string|max:10',
            'rate_amount' => 'required|numeric|min:0',
            'valid_from' => 'nullable|date',
            'valid_to' => 'nullable|date|after_or_equal:valid_from',
            'is_active' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ]);

        $rate->update([
            'rate_code' => $validated['rate_code'] ?? $rate->rate_code,
            'service_type' => strtoupper(trim($validated['service_type'])),
            'route_origin' => $validated['route_origin'] ?? null,
            'route_destination' => $validated['route_destination'] ?? null,
            'container_size' => $validated['container_size'] ?? null,
            'unit' => strtoupper(trim($validated['unit'])),
            'currency' => strtoupper(trim($validated['currency'])),
            'rate_amount' => $validated['rate_amount'],
            'valid_from' => $validated['valid_from'] ?? null,
            'valid_to' => $validated['valid_to'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? $rate->is_active),
            'notes' => $validated['notes'] ?? null,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Tarif vendor diperbarui.', 'data' => $rate->fresh()]);
        }

        return back()->with('success', "Tarif {$rate->rate_code} berhasil diperbarui.");
    }

    /**
     * Aktif/Nonaktifkan Tarif Vendor.
     */
    public function toggleRate(string $rateId)
    {
        $rate = VendorRate::findOrFail($rateId);
        $rate->update(['is_active' => !$rate->is_active]);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'is_active' => $rate->is_active]);
        }

        return back()->with('success', "Status tarif {$rate->rate_code} diperbarui.");
    }

    /**
     * Soft Delete Tarif Vendor.
     */
    public function destroyRate(string $rateId)
    {
        $rate = VendorRate::findOrFail($rateId);
        $rate->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Tarif vendor dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Tarif {$rate->rate_code} berhasil dihapus.");
    }
}
