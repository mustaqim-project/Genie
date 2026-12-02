<?php

namespace App\Services\Shipment;

use App\Models\Shipment;
use App\Models\ShipmentDiscrepancy;
use Illuminate\Support\Collection;

class ShipmentDiscrepancyService
{
    /**
     * Bandingkan data lintas dokumen Shipment (BL/Master) vs Draft PIB/PEB (CEISA) vs Packing List / Invoice Items
     * untuk mendeteksi inkonsistensi dan mencatatnya pada Document Discrepancy Center.
     *
     * @return Collection<int, ShipmentDiscrepancy>
     */
    public function scanAndPersist(Shipment $shipment): Collection
    {
        $shipment->loadMissing(['client', 'shippingVendor', 'ceisaDocument', 'items']);
        $ceisa = $shipment->ceisaDocument;
        $payload = is_array($ceisa?->raw_payload) ? $ceisa->raw_payload : [];
        $header = is_array($payload['header'] ?? null) ? $payload['header'] : [];

        $detected = [];

        // 1. Bruto vs Netto (Shipment)
        $sBruto = (float) ($shipment->total_bruto ?? 0);
        $sNetto = (float) ($shipment->total_netto ?? 0);
        if ($sBruto > 0 && $sNetto > 0 && $sNetto > $sBruto) {
            $detected[] = [
                'field_key' => 'weight_bruto_netto',
                'field_label' => 'Bobot Kotor vs Bobot Bersih',
                'source_a_doc' => 'Packing List / Shipment (Bruto)',
                'source_a_value' => (string) $sBruto . ' kg',
                'source_b_doc' => 'Packing List / Shipment (Netto)',
                'source_b_value' => (string) $sNetto . ' kg',
                'severity' => 'BLOCKING',
            ];
        }

        // 2. Bruto & Netto Shipment vs CEISA Payload
        if ($ceisa) {
            $cBruto = (float) ($ceisa->total_bruto ?? ($header['bruto'] ?? 0));
            $cNetto = (float) ($ceisa->total_netto ?? ($header['netto'] ?? 0));
            if ($sBruto > 0 && $cBruto > 0 && abs($sBruto - $cBruto) > 0.01) {
                $detected[] = [
                    'field_key' => 'ceisa_bruto_mismatch',
                    'field_label' => 'Gross Weight (BL/PL vs PIB/PEB)',
                    'source_a_doc' => 'Shipment / Packing List',
                    'source_a_value' => (string) $sBruto,
                    'source_b_doc' => 'CEISA Draft',
                    'source_b_value' => (string) $cBruto,
                    'severity' => 'BLOCKING',
                ];
            }
            if ($sNetto > 0 && $cNetto > 0 && abs($sNetto - $cNetto) > 0.01) {
                $detected[] = [
                    'field_key' => 'ceisa_netto_mismatch',
                    'field_label' => 'Net Weight (BL/PL vs PIB/PEB)',
                    'source_a_doc' => 'Shipment / Packing List',
                    'source_a_value' => (string) $sNetto,
                    'source_b_doc' => 'CEISA Draft',
                    'source_b_value' => (string) $cNetto,
                    'severity' => 'WARNING',
                ];
            }

            // 3. Currency
            $sCurr = strtoupper(trim((string) ($shipment->kode_valuta ?? '')));
            $cCurr = strtoupper(trim((string) ($ceisa->kode_valuta ?? ($header['kodeValuta'] ?? ''))));
            if ($sCurr !== '' && $cCurr !== '' && $sCurr !== $cCurr) {
                $detected[] = [
                    'field_key' => 'currency_mismatch',
                    'field_label' => 'Mata Uang / Valuta',
                    'source_a_doc' => 'Commercial Invoice / Shipment',
                    'source_a_value' => $sCurr,
                    'source_b_doc' => 'CEISA Draft',
                    'source_b_value' => $cCurr,
                    'severity' => 'BLOCKING',
                ];
            }

            // 4. Container Number
            $sCont = strtoupper(trim((string) ($shipment->nomor_kontainer ?? '')));
            $cContList = collect($payload['kontainer'] ?? [])->pluck('nomorKontainer')->filter()->map(fn ($v) => strtoupper(trim((string) $v)))->all();
            if ($sCont !== '' && !empty($cContList) && !in_array($sCont, $cContList, true)) {
                $detected[] = [
                    'field_key' => 'container_mismatch',
                    'field_label' => 'Nomor Kontainer',
                    'source_a_doc' => 'Bill of Lading (BL)',
                    'source_a_value' => $sCont,
                    'source_b_doc' => 'CEISA Kontainer',
                    'source_b_value' => implode(', ', $cContList),
                    'severity' => 'BLOCKING',
                ];
            }

            // 5. Customs Value vs Sum of ShipmentItems
            $itemsVal = (float) $shipment->items->sum(fn ($it) => (float) ($it->nilai_cif ?? $it->total_price ?? 0));
            $cVal = (float) ($ceisa->total_nilai ?? ($header['cif'] ?? ($header['fob'] ?? 0)));
            if ($itemsVal > 0 && $cVal > 0 && abs($itemsVal - $cVal) > 1.0) {
                $detected[] = [
                    'field_key' => 'customs_value_mismatch',
                    'field_label' => 'Nilai Pabean (Akumulasi Item vs PIB/PEB)',
                    'source_a_doc' => 'Invoice Items Total',
                    'source_a_value' => number_format($itemsVal, 2, '.', ''),
                    'source_b_doc' => 'CEISA Header',
                    'source_b_value' => number_format($cVal, 2, '.', ''),
                    'severity' => 'WARNING',
                ];
            }
        }

        // 6. Missing / Inactive HS Code across items
        $invalidHsItems = $shipment->items->filter(function ($it) {
            $clean = preg_replace('/[^0-9]/', '', (string) ($it->kode_hs ?? ''));
            return strlen($clean) !== 8;
        });
        if ($invalidHsItems->isNotEmpty()) {
            $detected[] = [
                'field_key' => 'hs_code_incomplete',
                'field_label' => 'Kelengkapan HS Code 8-Digit',
                'source_a_doc' => 'Shipment Items',
                'source_a_value' => $invalidHsItems->count() . ' item belum valid 8 digit',
                'source_b_doc' => 'Referensi BTKI',
                'source_b_value' => 'Wajib 8 digit numerik',
                'severity' => 'BLOCKING',
            ];
        }

        $activeKeys = [];
        foreach ($detected as $item) {
            $activeKeys[] = $item['field_key'];
            $existing = ShipmentDiscrepancy::where('shipment_id', $shipment->id)
                ->where('field_key', $item['field_key'])
                ->first();

            if ($existing) {
                if ($existing->status === 'OPEN') {
                    $existing->update([
                        'source_a_value' => $item['source_a_value'],
                        'source_b_value' => $item['source_b_value'],
                        'severity' => $item['severity'],
                    ]);
                }
            } else {
                ShipmentDiscrepancy::create(array_merge($item, [
                    'shipment_id' => $shipment->id,
                    'status' => 'OPEN',
                ]));
            }
        }

        // Auto-resolve OPEN items that are no longer mismatched
        ShipmentDiscrepancy::where('shipment_id', $shipment->id)
            ->where('status', 'OPEN')
            ->when(!empty($activeKeys), fn ($q) => $q->whereNotIn('field_key', $activeKeys))
            ->update([
                'status' => 'RESOLVED',
                'resolved_at' => now(),
                'resolution_note' => 'Otomatis terselesaikan setelah sinkronisasi data dokumen.',
            ]);

        return ShipmentDiscrepancy::where('shipment_id', $shipment->id)
            ->orderByRaw("CASE status WHEN 'OPEN' THEN 1 WHEN 'RESOLVED' THEN 2 ELSE 3 END")
            ->latest()
            ->get();
    }
}
