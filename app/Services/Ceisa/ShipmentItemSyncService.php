<?php

namespace App\Services\Ceisa;

use App\Models\Shipment;
use App\Models\ShipmentItem;

/**
 * Sinkronisasi item barang dari payload resmi CEISA 4.0 (BC 2.0 / BC 3.0)
 * ke tabel `shipment_items` agar dokumen PDF, laporan, dan data pengapalan selalu konsisten.
 */
class ShipmentItemSyncService
{
    public static function syncFromPayload(Shipment $shipment, array $payload, string $docType = 'BC20'): void
    {
        $barang = $payload['barang'] ?? [];
        if (!is_array($barang) || count($barang) === 0) {
            return;
        }

        $existingBySeri = $shipment->items()->orderBy('nomor_urut')->get()->keyBy('nomor_urut');
        $activeSeri = [];

        $defaultNegara = strtoupper(trim((string) (
            $docType === 'BC30'
                ? 'ID'
                : ($shipment->country_of_loading ?: 'CN')
        )));

        foreach ($barang as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }

            $seri = (int) ($row['seriBarang'] ?? ($idx + 1));
            if ($seri <= 0) {
                $seri = $idx + 1;
            }
            $activeSeri[] = $seri;

            $sanitized = CustomsItemSanitizer::sanitizeUraianAndUnit(
                (string) ($row['uraian'] ?? ($row['uraian_barang'] ?? 'Barang')),
                (string) ($row['kodeSatuanBarang'] ?? '')
            );

            $netto = (float) ($row['netto'] ?? 0);
            $bruto = (float) ($row['bruto'] ?? 0);
            if ($bruto <= 0 && $netto > 0) {
                $bruto = $netto;
            } elseif ($bruto > 0 && $bruto < $netto) {
                $bruto = $netto;
            }

            $nilaiFob = $docType === 'BC30'
                ? (float) ($row['fob'] ?? ($row['cif'] ?? 0))
                : (float) ($row['cif'] ?? ($row['fob'] ?? 0));

            $tarifMap = [];
            foreach (($row['barangTarif'] ?? []) as $tRow) {
                $pungutan = strtoupper(trim((string) ($tRow['kodeJenisPungutan'] ?? '')));
                if ($pungutan !== '') {
                    $tarifMap[$pungutan] = (float) ($tRow['tarif'] ?? 0);
                }
            }

            $kodeHs = preg_replace('/[^0-9]/', '', (string) ($row['posTarif'] ?? ($row['kode_hs'] ?? '')));
            $negaraAsal = strtoupper(substr(trim((string) ($row['kodeNegaraAsal'] ?? $defaultNegara)), 0, 10));
            $jumlahKemasan = max(1, (int) round((float) ($row['jumlahKemasan'] ?? ($row['jumlahSatuan'] ?? 1))));
            $jenisKemasan = ShipmentItem::normalizeJenisKemasan((string) ($row['kodeJenisKemasan'] ?? 'PK'));

            $attributes = [
                'shipment_id' => $shipment->id,
                'nomor_urut' => $seri,
                'uraian_barang' => $sanitized['uraian'] !== '' ? $sanitized['uraian'] : 'BARANG',
                'kode_hs' => $kodeHs !== '' ? mb_substr($kodeHs, 0, 20) : null,
                'negara_asal' => $negaraAsal !== '' ? $negaraAsal : null,
                'jumlah_kemasan' => $jumlahKemasan,
                'jenis_kemasan' => $jenisKemasan,
                'berat_netto' => round(max(0, $netto), 2),
                'berat_bruto' => round(max(0, $bruto), 2),
                'nilai_fob' => round(max(0, $nilaiFob), 2),
                'tarif_bm_persen' => $tarifMap['BM'] ?? ($tarifMap['BK'] ?? 0.0),
                'tarif_ppn_persen' => $tarifMap['PPN'] ?? ($docType === 'BC30' ? 0.0 : 11.0),
                'tarif_pph_persen' => $tarifMap['PPH'] ?? ($docType === 'BC30' ? 0.0 : 2.5),
            ];

            /** @var ShipmentItem|null $existing */
            $existing = $existingBySeri->get($seri);
            if ($existing) {
                $existing->update($attributes);
            } else {
                ShipmentItem::create($attributes);
            }
        }

        if (!empty($activeSeri)) {
            $shipment->items()->whereNotIn('nomor_urut', $activeSeri)->delete();
        }
    }
}
