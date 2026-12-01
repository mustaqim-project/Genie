<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\Asset;
use App\Models\AssetAssignment;

class AssetManageTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'asset_manage';
    }

    public function getDescription(): string
    {
        return 'Kelola Aset Perusahaan (Bangunan, Tanah, Kendaraan, Mesin) & Inventaris Karyawan: daftar aset beserta nilai buku penyusutan, daftarkan aset baru, serah terima ke karyawan, dan pengembalian.';
    }

    public function getCategory(): string
    {
        return 'Aset & Inventaris';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['list', 'create', 'assign', 'return'],
                    'description' => 'Aksi manajemen aset.',
                ],
                'asset_id' => ['type' => 'string', 'description' => 'UUID aset (untuk assign/return).'],
                'employee_id' => ['type' => 'string', 'description' => 'UUID pegawai (untuk assign).'],
                'code' => ['type' => 'string', 'description' => 'Kode unik aset (untuk create).'],
                'name' => ['type' => 'string', 'description' => 'Nama aset (untuk create).'],
                'category' => ['type' => 'string', 'enum' => ['IT_EQUIPMENT', 'BUILDING', 'LAND', 'VEHICLE', 'MACHINERY', 'FURNITURE', 'OTHER']],
                'ownership_scope' => ['type' => 'string', 'enum' => ['COMPANY_FACILITY', 'EMPLOYEE_ASSIGNABLE']],
                'purchase_value' => ['type' => 'number', 'description' => 'Nilai perolehan IDR.'],
                'useful_life_years' => ['type' => 'integer', 'description' => 'Masa manfaat (tahun).'],
                'location' => ['type' => 'string', 'description' => 'Lokasi gedung/cabang.'],
                'serial_or_cert_no' => ['type' => 'string', 'description' => 'Nomor seri / SHM / BPKB.'],
            ],
            'required' => ['action'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $action = (string) ($arguments['action'] ?? 'list');

        if ($action === 'list') {
            $assets = Asset::with('currentAssignment.employee:id,nik,full_name')
                ->orderBy('code')
                ->take(50)
                ->get()
                ->map(fn (Asset $a) => [
                    'id' => $a->id,
                    'code' => $a->code,
                    'name' => $a->name,
                    'category' => $a->category,
                    'ownership_scope' => $a->ownership_scope,
                    'status' => $a->status,
                    'location' => $a->location,
                    'purchase_value' => (float) $a->purchase_value,
                    'book_value' => $a->book_value,
                    'holder' => $a->currentAssignment?->employee?->full_name,
                ]);
            return ['success' => true, 'assets' => $assets->toArray()];
        }

        if ($action === 'create') {
            $asset = Asset::create([
                'code' => strtoupper((string) ($arguments['code'] ?? 'AST-' . time())),
                'name' => (string) ($arguments['name'] ?? 'Aset Baru'),
                'category' => (string) ($arguments['category'] ?? 'OTHER'),
                'ownership_scope' => (string) ($arguments['ownership_scope'] ?? 'COMPANY_FACILITY'),
                'serial_or_cert_no' => $arguments['serial_or_cert_no'] ?? null,
                'location' => $arguments['location'] ?? null,
                'status' => 'AVAILABLE',
                'condition' => 'GOOD',
                'purchase_value' => (float) ($arguments['purchase_value'] ?? 0),
                'purchase_date' => now()->toDateString(),
                'useful_life_years' => (int) ($arguments['useful_life_years'] ?? 5),
            ]);
            return ['success' => true, 'asset' => $asset->toArray()];
        }

        if ($action === 'assign') {
            $asset = Asset::findOrFail((string) ($arguments['asset_id'] ?? ''));
            AssetAssignment::create([
                'asset_id' => $asset->id,
                'employee_id' => (string) ($arguments['employee_id'] ?? ''),
                'assigned_at' => now()->toDateString(),
            ]);
            $asset->update(['status' => 'ASSIGNED']);
            return ['success' => true, 'asset' => $asset->fresh()->toArray()];
        }

        if ($action === 'return') {
            $asset = Asset::findOrFail((string) ($arguments['asset_id'] ?? ''));
            if ($asset->currentAssignment) {
                $asset->currentAssignment->update(['returned_at' => now()->toDateString()]);
            }
            $asset->update(['status' => 'AVAILABLE']);
            return ['success' => true, 'asset' => $asset->fresh()->toArray()];
        }

        return ['success' => false, 'message' => "Aksi '{$action}' tidak dikenali."];
    }
}
