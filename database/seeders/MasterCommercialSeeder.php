<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\ClientWarehouse;
use App\Models\CrmContact;
use App\Models\ShippingVendor;
use App\Models\VendorRate;
use Illuminate\Database\Seeder;

class MasterCommercialSeeder extends Seeder
{
    public function run(): void
    {
        // Seed PIC & Gudang default untuk klien awal bila belum ada
        $clients = Client::query()->orderBy('created_at')->take(3)->get();
        foreach ($clients as $idx => $client) {
            CrmContact::updateOrCreate(
                ['client_id' => $client->id, 'email' => $client->email ?: "pic{$idx}@client.local"],
                [
                    'name' => $client->pic_name ?: "PIC Operasional {$client->name}",
                    'phone' => $client->pic_phone ?: '08120000000' . $idx,
                    'position' => 'Import / Export Manager',
                    'opt_in' => true,
                    'is_primary' => true,
                    'is_active' => true,
                ]
            );

            ClientWarehouse::updateOrCreate(
                ['client_id' => $client->id, 'code' => 'WH-MAIN-' . ($idx + 1)],
                [
                    'name' => "Gudang Utama {$client->name}",
                    'address' => $client->address ?: 'Kawasan Industri Jababeka / Tanjung Priok, Jakarta',
                    'city' => 'Bekasi / Jakarta',
                    'province' => 'Jawa Barat / DKI Jakarta',
                    'pic_name' => $client->pic_name ?: 'Kepala Gudang',
                    'pic_phone' => $client->pic_phone ?: '08120000000' . $idx,
                    'is_default' => true,
                    'is_active' => true,
                ]
            );
        }

        // Seed Tarif Vendor Pelayaran & Trucking dasar
        $shippingLine = ShippingVendor::where('vendor_type', ShippingVendor::TYPE_SHIPPING_LINE)->first();
        if ($shippingLine) {
            VendorRate::updateOrCreate(
                ['shipping_vendor_id' => $shippingLine->id, 'rate_code' => 'SL-DO-40HC'],
                [
                    'service_type' => 'DO_FEE',
                    'route_origin' => 'CNSHA',
                    'route_destination' => 'IDTPP',
                    'container_size' => '40HC',
                    'unit' => 'DOCUMENT',
                    'currency' => 'IDR',
                    'rate_amount' => 850000,
                    'valid_from' => now()->startOfYear(),
                    'valid_to' => now()->endOfYear(),
                    'is_active' => true,
                    'notes' => 'Tarif standar penebusan DO pelayaran FCL 40HC',
                ]
            );
        }

        $trucking = ShippingVendor::where('vendor_type', ShippingVendor::TYPE_TRUCKING)->first();
        if ($trucking) {
            VendorRate::updateOrCreate(
                ['shipping_vendor_id' => $trucking->id, 'rate_code' => 'TRK-TPP-CKR-40'],
                [
                    'service_type' => 'TRUCKING',
                    'route_origin' => 'IDTPP',
                    'route_destination' => 'Cikarang / Bekasi',
                    'container_size' => '40FT',
                    'unit' => 'CONTAINER',
                    'currency' => 'IDR',
                    'rate_amount' => 2500000,
                    'valid_from' => now()->startOfYear(),
                    'valid_to' => now()->endOfYear(),
                    'is_active' => true,
                    'notes' => 'Tarif trailer 40FT Tanjung Priok ke Kawasan Industri Cikarang',
                ]
            );
        }
    }
}
