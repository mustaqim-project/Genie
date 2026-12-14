<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use App\Support\SystemParameterCatalog;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (SystemParameterCatalog::all() as $setting) {
            SystemSetting::set(
                $setting['key'],
                $setting['value'],
                $setting['group'],
                $setting['description']
            );
        }
    }
}
