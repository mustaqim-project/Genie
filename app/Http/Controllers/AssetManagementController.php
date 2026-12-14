<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Employee;
use App\Services\Security\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;

class AssetManagementController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:asset.view|asset.create|asset.edit|hrm.view', only: ['index']),
            new Middleware('permission:asset.export|asset.view|hrm.view', only: ['export']),
            new Middleware('permission:asset.create|hrm.manage', only: ['store', 'storeCategory']),
            new Middleware('permission:asset.edit|hrm.manage', only: ['update', 'assign', 'returnAsset']),
            new Middleware('permission:asset.delete|hrm.manage', only: ['destroy', 'destroyCategory']),
        ];
    }

    public const DEFAULT_CATEGORIES = [
        'IT_EQUIPMENT' => 'Peralatan IT & Elektronik',
        'BUILDING' => 'Bangunan & Gudang',
        'LAND' => 'Tanah & Properti',
        'VEHICLE' => 'Kendaraan Operasional',
        'MACHINERY' => 'Mesin & Alat Berat',
        'FURNITURE' => 'Furnitur & Perlengkapan Kantor',
        'OTHER' => 'Aset Lainnya',
    ];

    public static function categoriesMap(): array
    {
        $configured = \App\Models\SystemSetting::get('asset_categories');
        if (is_array($configured) && !empty($configured)) {
            return $configured;
        }

        return self::DEFAULT_CATEGORIES;
    }

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Asset::class);

        $query = Asset::with(['currentAssignment.employee']);

        if ($request->filled('scope')) {
            $query->where('ownership_scope', $request->scope);
        }
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('code', 'like', "%{$s}%")
                    ->orWhere('name', 'like', "%{$s}%")
                    ->orWhere('serial_or_cert_no', 'like', "%{$s}%")
                    ->orWhere('location', 'like', "%{$s}%");
            });
        }

        $assets = $query->orderBy('code')->paginate(15)->withQueryString();
        $employees = Employee::active()->orderBy('full_name')->get(['id', 'nik', 'full_name', 'team']);
        $categories = self::categoriesMap();
        $valuationCoas = \App\Models\ChartOfAccount::where('is_active', true)
            ->whereIn('type', ['EQUITY', 'REVENUE', 'EXPENSE'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type']);

        // Ringkasan Nilai Perolehan & Nilai Buku Saat Ini
        $totalAcquisitionValue = 0.0;
        $totalBookValue = 0.0;
        $companyAssetsCount = 0;
        $employeeAssignedCount = 0;
        $maintenanceDueCount = 0;

        Asset::orderBy('id')->chunk(200, function ($chunk) use (&$totalAcquisitionValue, &$totalBookValue, &$companyAssetsCount, &$employeeAssignedCount, &$maintenanceDueCount) {
            foreach ($chunk as $a) {
                $totalAcquisitionValue += (float) ($a->purchase_value ?? 0);
                $totalBookValue += $a->book_value;
                if ($a->ownership_scope === 'COMPANY_FACILITY') {
                    $companyAssetsCount++;
                }
                if ($a->status === 'ASSIGNED') {
                    $employeeAssignedCount++;
                }
                if ($a->maintenance_due_date && $a->maintenance_due_date->lte(now()->addDays(14))) {
                    $maintenanceDueCount++;
                }
            }
        });

        $stats = [
            'total_assets' => Asset::count(),
            'company_assets' => $companyAssetsCount,
            'employee_assigned' => $employeeAssignedCount,
            'maintenance_due' => $maintenanceDueCount,
            'total_acquisition_idr' => $totalAcquisitionValue,
            'total_book_value_idr' => $totalBookValue,
        ];

        return view('assets.index', compact('assets', 'employees', 'categories', 'stats', 'valuationCoas'));
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Asset::class);

        $validated = $request->validate([
            'code' => 'required|string|max:60|unique:assets,code',
            'name' => 'required|string|max:255',
            'category' => 'required|in:' . implode(',', array_keys(self::categoriesMap())),
            'ownership_scope' => 'required|in:COMPANY_FACILITY,EMPLOYEE_ASSIGNABLE',
            'serial_or_cert_no' => 'nullable|string|max:120',
            'location' => 'nullable|string|max:150',
            'condition' => 'nullable|in:GOOD,FAIR,MAINTENANCE,DAMAGED,DISPOSED',
            'purchase_value' => 'required|numeric|min:0',
            'purchase_date' => 'nullable|date',
            'useful_life_years' => 'nullable|integer|min:1|max:100',
            'depreciation_method' => 'nullable|in:STRAIGHT_LINE,DECLINING_BALANCE',
            'salvage_value' => 'nullable|numeric|min:0',
            'maintenance_due_date' => 'nullable|date',
            'insurance_expiry_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        Asset::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'ownership_scope' => $validated['ownership_scope'],
            'serial_or_cert_no' => $validated['serial_or_cert_no'] ?? null,
            'location' => $validated['location'] ?? null,
            'status' => 'AVAILABLE',
            'condition' => $validated['condition'] ?? 'GOOD',
            'purchase_value' => $validated['purchase_value'],
            'purchase_date' => $validated['purchase_date'] ?? now()->toDateString(),
            'useful_life_years' => $validated['useful_life_years'] ?? ($validated['category'] === 'BUILDING' ? 20 : 5),
            'depreciation_method' => $validated['depreciation_method'] ?? 'STRAIGHT_LINE',
            'salvage_value' => $validated['salvage_value'] ?? 0,
            'maintenance_due_date' => $validated['maintenance_due_date'] ?? null,
            'insurance_expiry_date' => $validated['insurance_expiry_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', "Aset {$validated['name']} berhasil didaftarkan ke inventaris perusahaan.");
    }

    public function assign(Request $request, Asset $asset)
    {
        $validated = $request->validate([
            'employee_id' => 'required|uuid|exists:employees,id',
            'assigned_at' => 'nullable|date',
        ]);

        if ($asset->status === 'ASSIGNED') {
            return back()->with('error', 'Aset ini sedang digunakan oleh pegawai lain.');
        }

        AssetAssignment::create([
            'asset_id' => $asset->id,
            'employee_id' => $validated['employee_id'],
            'assigned_at' => $validated['assigned_at'] ?? now()->toDateString(),
        ]);

        $asset->update(['status' => 'ASSIGNED']);

        return back()->with('success', "Aset {$asset->name} berhasil diserahkan kepada karyawan.");
    }

    public function returnAsset(Asset $asset)
    {
        $assignment = $asset->currentAssignment;
        if ($assignment) {
            $assignment->update(['returned_at' => now()->toDateString()]);
        }
        $asset->update(['status' => 'AVAILABLE']);

        return back()->with('success', "Pengembalian aset {$asset->name} berhasil dicatat.");
    }

    public function export()
    {
        $filename = 'inventaris_aset_perusahaan_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'KODE_ASET', 'NAMA_ASET', 'KATEGORI', 'LINGKUP', 'NO_SERI_SERTIFIKAT',
                'LOKASI', 'STATUS', 'KONDISI', 'PEMEGANG_SAAT_INI',
                'NILAI_PEROLEHAN_IDR', 'NILAI_BUKU_IDR', 'TGL_PEROLEHAN', 'JATUH_TEMPO_MAINTENANCE'
            ]);

            Asset::with('currentAssignment.employee')->orderBy('code')->chunk(250, function ($rows) use ($handle) {
                foreach ($rows as $a) {
                    fputcsv($handle, CsvSanitizer::escapeRow([
                        $a->code,
                        $a->name,
                        $a->category,
                        $a->ownership_scope,
                        $a->serial_or_cert_no ?? '-',
                        $a->location ?? '-',
                        $a->status,
                        $a->condition ?? 'GOOD',
                        $a->currentAssignment?->employee?->full_name ?? '-',
                        number_format((float) $a->purchase_value, 2, '.', ''),
                        number_format((float) $a->book_value, 2, '.', ''),
                        $a->purchase_date ? $a->purchase_date->format('Y-m-d') : '-',
                        $a->maintenance_due_date ? $a->maintenance_due_date->format('Y-m-d') : '-',
                    ]));
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function update(Request $request, Asset $asset)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:60|unique:assets,code,' . $asset->id,
            'name' => 'required|string|max:255',
            'category' => 'required|in:' . implode(',', array_keys(self::categoriesMap())),
            'ownership_scope' => 'required|in:COMPANY_FACILITY,EMPLOYEE_ASSIGNABLE',
            'serial_or_cert_no' => 'nullable|string|max:120',
            'location' => 'nullable|string|max:150',
            'condition' => 'nullable|in:GOOD,FAIR,MAINTENANCE,DAMAGED,DISPOSED',
            'purchase_value' => 'required|numeric|min:0',
            'purchase_date' => 'nullable|date',
            'useful_life_years' => 'nullable|integer|min:1|max:100',
            'depreciation_method' => 'nullable|in:STRAIGHT_LINE,DECLINING_BALANCE',
            'salvage_value' => 'nullable|numeric|min:0',
            'maintenance_due_date' => 'nullable|date',
            'insurance_expiry_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        $asset->update($validated);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $asset->fresh()]);
        }

        return back()->with('success', "Aset [{$asset->code}] {$asset->name} berhasil diperbarui.");
    }

    public function destroy(Asset $asset)
    {
        if ($asset->status === 'ASSIGNED' || $asset->currentAssignment()->exists()) {
            $msg = "Aset [{$asset->code}] sedang diserahkan ke karyawan. Kembalikan terlebih dahulu sebelum dihapus.";
            return request()->wantsJson() || request()->ajax()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $asset->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Aset dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Aset [{$asset->code}] berhasil dipindahkan ke Recycle Bin.");
    }

    public function storeCategory(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:40',
            'label' => 'required|string|max:120',
        ]);

        $cats = self::categoriesMap();
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', trim($validated['code'])));
        $cats[$code] = trim($validated['label']);
        \App\Models\SystemSetting::set('asset_categories', $cats, 'hrm', 'Daftar Kategori Aset Perusahaan & Inventaris (Dinamis)');

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'categories' => $cats]);
        }

        return back()->with('success', "Kategori aset [{$code}] berhasil ditambahkan.");
    }

    public function destroyCategory(string $code)
    {
        $code = strtoupper(trim($code));
        if (Asset::where('category', $code)->exists()) {
            $msg = "Kategori [{$code}] masih digunakan oleh aset aktif sehingga tidak dapat dihapus.";
            return request()->wantsJson() ? response()->json(['message' => $msg], 422) : back()->with('error', $msg);
        }

        $cats = self::categoriesMap();
        unset($cats[$code]);
        \App\Models\SystemSetting::set('asset_categories', $cats, 'hrm', 'Daftar Kategori Aset Perusahaan & Inventaris (Dinamis)');

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'categories' => $cats]);
        }

        return back()->with('success', "Kategori aset [{$code}] dihapus.");
    }
}
