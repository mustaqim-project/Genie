<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use App\Models\MasterCostItem;
use App\Models\TaxRule;
use Illuminate\Database\Seeder;

class MasterFinanceTaxSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Master Aturan Tarif Pajak (tax_rules)
        $rules = [
            [
                'tax_type' => 'PPN_JASA',
                'rate_pct' => 1.1000,
                'tax_base_description' => 'DPP Nilai Lain 10% x Tarif PPN 11% (Efektif 1.1% untuk Freight Forwarding / PPJK)',
                'effective_from' => '2022-04-01',
                'effective_until' => null,
                'regulatory_reference' => 'PMK No. 71/PMK.03/2022 Pasal 3',
                'calculation_method' => 'PERCENTAGE_OF_BASE',
                'is_active' => true,
            ],
            [
                'tax_type' => 'PPN_UMUM',
                'rate_pct' => 11.0000,
                'tax_base_description' => 'PPN Tarif Umum 11% atas Jasa Kena Pajak Non-Forwarding / Vendor Pelayaran',
                'effective_from' => '2022-04-01',
                'effective_until' => null,
                'regulatory_reference' => 'UU No. 7 Tahun 2021 (UU HPP)',
                'calculation_method' => 'PERCENTAGE_OF_BASE',
                'is_active' => true,
            ],
            [
                'tax_type' => 'PPH_23',
                'rate_pct' => 2.0000,
                'tax_base_description' => 'Pemotongan PPh Pasal 23 atas Jasa Perantara / Freight Forwarding / Ekspedisi',
                'effective_from' => '2015-08-24',
                'effective_until' => null,
                'regulatory_reference' => 'PMK No. 141/PMK.03/2015',
                'calculation_method' => 'WITHHOLDING_TAX',
                'is_active' => true,
            ],
            [
                'tax_type' => 'PPH_21_NON_NPWP',
                'rate_pct' => 20.0000,
                'tax_base_description' => 'Tarif Lebih Tinggi 20% bagi Wajib Pajak Orang Pribadi tanpa NPWP/NIK Valid',
                'effective_from' => '2024-01-01',
                'effective_until' => null,
                'regulatory_reference' => 'PP No. 58 Tahun 2023 & PMK 168/2023',
                'calculation_method' => 'SURCHARGE_PCT',
                'is_active' => true,
            ],
        ];

        foreach ($rules as $rule) {
            TaxRule::updateOrCreate(
                ['tax_type' => $rule['tax_type'], 'effective_from' => $rule['effective_from']],
                $rule
            );
        }

        // 2. Master Katalog Komponen Biaya (master_cost_items)
        $coaMap = ChartOfAccount::pluck('id', 'code');
        $items = [
            [
                'code' => 'FEE-PPJK-BC20',
                'name' => 'Jasa Pengurusan Kepabeanan PIB (BC 2.0)',
                'category' => 'JASA_PPJK',
                'coa_code' => '4-1100',
                'default_unit' => 'DOCUMENT',
                'default_price_idr' => 1500000,
                'is_taxable_ppn' => true,
                'is_reimbursable' => false,
                'description' => 'Tarif standar jasa pengurusan PIB BC 2.0 sampai terbit SPPB.',
            ],
            [
                'code' => 'FEE-PPJK-BC30',
                'name' => 'Jasa Pengurusan Kepabeanan PEB (BC 3.0)',
                'category' => 'JASA_PPJK',
                'coa_code' => '4-1100',
                'default_unit' => 'DOCUMENT',
                'default_price_idr' => 1250000,
                'is_taxable_ppn' => true,
                'is_reimbursable' => false,
                'description' => 'Tarif standar jasa pengurusan PEB BC 3.0 sampai NPE.',
            ],
            [
                'code' => 'COST-DO-FEE',
                'name' => 'Penebusan Delivery Order (DO) Pelayaran',
                'category' => 'PELAYARAN_DO',
                'coa_code' => '5-1100',
                'default_unit' => 'SHIPMENT',
                'default_price_idr' => 850000,
                'is_taxable_ppn' => false,
                'is_reimbursable' => true,
                'description' => 'Biaya penebusan DO resmi kepada perusahaan pelayaran (shipping line).',
            ],
            [
                'code' => 'COST-THC-PORT',
                'name' => 'Terminal Handling Charges (THC) & Lift On/Off',
                'category' => 'HANDLING',
                'coa_code' => '5-1300',
                'default_unit' => 'CONTAINER',
                'default_price_idr' => 2150000,
                'is_taxable_ppn' => false,
                'is_reimbursable' => true,
                'description' => 'Biaya bongkar muat terminal petikemas pelabuhan.',
            ],
            [
                'code' => 'COST-TRK-INLAND',
                'name' => 'Trucking Trailer / Angkutan Darat',
                'category' => 'TRUCKING',
                'coa_code' => '5-1200',
                'default_unit' => 'CONTAINER',
                'default_price_idr' => 2500000,
                'is_taxable_ppn' => true,
                'is_reimbursable' => false,
                'description' => 'Jasa angkutan darat kontainer dari pelabuhan ke gudang klien.',
            ],
            [
                'code' => 'COST-BEHANDLE',
                'name' => 'Pendampingan Pemeriksaan Fisik (Behandle / SPJM)',
                'category' => 'HANDLING',
                'coa_code' => '5-1400',
                'default_unit' => 'CONTAINER',
                'default_price_idr' => 1200000,
                'is_taxable_ppn' => true,
                'is_reimbursable' => false,
                'description' => 'Biaya lapangan & buruh pemeriksaan fisik peti kemas jalur merah.',
            ],
            [
                'code' => 'COST-TPS-STORAGE',
                'name' => 'Biaya Penumpukan TPS / Demurrage Pelabuhan',
                'category' => 'STORAGE',
                'coa_code' => '5-1300',
                'default_unit' => 'HARI',
                'default_price_idr' => 450000,
                'is_taxable_ppn' => false,
                'is_reimbursable' => true,
                'description' => 'Biaya sewa lapangan penumpukan atau keterlambatan pengembalian kontainer.',
            ],
            [
                'code' => 'REIMB-MPN-CUSTOMS',
                'name' => 'Talangan Bea Masuk & Pajak Impor (MPN G3)',
                'category' => 'REIMBURSABLE_CUSTOMS',
                'coa_code' => '1-1300',
                'default_unit' => 'BILLING',
                'default_price_idr' => 0,
                'is_taxable_ppn' => false,
                'is_reimbursable' => true,
                'description' => 'Pembayaran resmi kode billing DJBC ke kas negara (cost-to-cost, bebas PPN jasa).',
            ],
        ];

        foreach ($items as $it) {
            $coaId = $coaMap[$it['coa_code']] ?? null;
            unset($it['coa_code']);
            MasterCostItem::updateOrCreate(
                ['code' => $it['code']],
                array_merge($it, ['account_id' => $coaId, 'is_active' => true])
            );
        }
    }
}
