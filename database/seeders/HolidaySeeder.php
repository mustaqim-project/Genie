<?php

namespace Database\Seeders;

use App\Models\Holiday;
use App\Models\SystemSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class HolidaySeeder extends Seeder
{
    public function run(): void
    {
        $holidays = [
            ['date' => '2026-01-01', 'name' => 'Tahun Baru 2026 Masehi', 'kind' => 'NATIONAL', 'is_port_holiday' => true],
            ['date' => '2026-02-17', 'name' => 'Tahun Baru Imlek 2577 Kongzili', 'kind' => 'NATIONAL', 'is_port_holiday' => true],
            ['date' => '2026-03-19', 'name' => 'Hari Suci Nyepi Tahun Baru Saka 1948', 'kind' => 'NATIONAL', 'is_port_holiday' => true],
            ['date' => '2026-03-21', 'name' => 'Hari Raya Idul Fitri 1447 H (Hari Pertama)', 'kind' => 'NATIONAL', 'is_port_holiday' => true],
            ['date' => '2026-03-22', 'name' => 'Hari Raya Idul Fitri 1447 H (Hari Kedua)', 'kind' => 'NATIONAL', 'is_port_holiday' => true],
            ['date' => '2026-04-03', 'name' => 'Wafat Yesus Kristus', 'kind' => 'NATIONAL', 'is_port_holiday' => false],
            ['date' => '2026-05-01', 'name' => 'Hari Buruh Internasional', 'kind' => 'NATIONAL', 'is_port_holiday' => true],
            ['date' => '2026-05-14', 'name' => 'Kenaikan Yesus Kristus', 'kind' => 'NATIONAL', 'is_port_holiday' => false],
            ['date' => '2026-05-27', 'name' => 'Hari Raya Idul Adha 1447 H', 'kind' => 'NATIONAL', 'is_port_holiday' => true],
            ['date' => '2026-06-01', 'name' => 'Hari Lahir Pancasila', 'kind' => 'NATIONAL', 'is_port_holiday' => false],
            ['date' => '2026-08-17', 'name' => 'Hari Kemerdekaan Republik Indonesia', 'kind' => 'NATIONAL', 'is_port_holiday' => true],
            ['date' => '2026-12-25', 'name' => 'Hari Raya Natal', 'kind' => 'NATIONAL', 'is_port_holiday' => true],
        ];

        $now = now();
        $rows = array_map(fn ($h) => array_merge($h, [
            'id' => (string) Str::uuid(),
            'is_active' => true,
            'notes' => 'Kalender Libur Nasional & Operasional Kepabeanan 2026',
            'created_at' => $now,
            'updated_at' => $now,
        ]), $holidays);

        Holiday::upsert($rows, ['date'], ['name', 'kind', 'is_port_holiday', 'is_active', 'notes', 'updated_at']);

        // Default kategori aset dinamis di DB
        if (empty(SystemSetting::get('asset_categories'))) {
            SystemSetting::set('asset_categories', [
                'IT_EQUIPMENT' => 'Peralatan IT & Elektronik',
                'BUILDING' => 'Bangunan & Gudang',
                'LAND' => 'Tanah & Properti',
                'VEHICLE' => 'Kendaraan Operasional',
                'MACHINERY' => 'Mesin & Alat Berat',
                'FURNITURE' => 'Furnitur & Perlengkapan Kantor',
                'OTHER' => 'Aset Lainnya',
            ], 'hrm', 'Daftar Kategori Aset Perusahaan & Inventaris (Dinamis)');
        }
    }
}
