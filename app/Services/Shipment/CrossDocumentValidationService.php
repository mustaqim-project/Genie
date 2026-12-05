<?php

namespace App\Services\Shipment;

use App\Models\HsCode;
use App\Models\HsRegulation;
use App\Models\ImportBatch;
use App\Models\ImportDocument;
use App\Models\ImportField;
use App\Models\ImportValidation;

class CrossDocumentValidationService
{
    /**
     * Run all cross-document rules (V01 - V10) on a logical document.
     */
    public function validateDocument(ImportDocument $document): array
    {
        $fields = $document->fields()
            ->get()
            ->mapWithKeys(fn($f) => [$f->field_key => $f->effective_value])
            ->toArray();
        $batchId = $document->batch_id ?? $document->file?->batch_id;
        
        $results = [];

        // V01: Konsistensi Nomor BL antar-dokumen dalam 1 batch / shipment (BLOCKING)
        $results[] = $this->ruleV01BlConsistency($document, $fields, $batchId);

        // V02: Toleransi Bobot Kotor & Koli Packing List vs BL (WARNING)
        $results[] = $this->ruleV02WeightTolerance($document, $fields);

        // V03: Sinkronisasi Total Header Invoice vs Akumulasi Item (WARNING)
        $results[] = $this->ruleV03InvoiceItemsSum($document, $fields);

        // V04: Checksum Digit Kontainer ISO 6346 (WARNING)
        $results[] = $this->ruleV04ContainerChecksum($document, $fields);

        // V05: Validasi Keabsahan 8-Digit HS Code BTKI (BLOCKING)
        $results[] = $this->ruleV05HsCodeBtki($document);

        // V06: Validasi Valuta Asing & Tanggal Kurs KMK Pabean (BLOCKING)
        $results[] = $this->ruleV06CurrencyAndKmk($document, $fields);

        // V07: Validasi Nomor Entitas Importir & NPWP 16 Digit (BLOCKING)
        $results[] = $this->ruleV07Npwp16Digit($document, $fields);

        // V08: Validasi Kelengkapan Izin Lartas / HS Regulation (BLOCKING)
        $results[] = $this->ruleV08LartasPermits($document, $fields, $batchId);

        // V09: Konsistensi Pelabuhan Muat (POL) & Bongkar (POD) Antar-Dokumen (WARNING)
        $results[] = $this->ruleV09PortConsistency($document, $fields, $batchId);

        // V10: Kelengkapan NIB, NPWP & Status Aktif Entitas Importir/Eksportir (BLOCKING)
        $results[] = $this->ruleV10EntityLicenseCompleteness($document, $fields, $batchId);

        // Simpan atau perbarui record ke import_validations
        foreach ($results as $res) {
            ImportValidation::updateOrCreate(
                [
                    'document_id' => $document->id,
                    'rule_code' => $res['rule_code'],
                ],
                [
                    'severity' => $res['severity'],
                    'message' => $res['message'],
                    'is_passed' => ($res['status'] ?? '') === 'PASSED',
                ]
            );
        }

        return $results;
    }

    protected function ruleV01BlConsistency(ImportDocument $doc, array $fields, ?string $batchId): array
    {
        $blNumber = $fields['nomor_bl_awb'] ?? $fields['bl_number'] ?? $fields['bill_of_lading'] ?? null;
        if (!$blNumber) {
            return [
                'rule_code' => 'V01',
                'rule_name' => 'Konsistensi Nomor B/L Antar-Dokumen',
                'severity' => 'BLOCKING',
                'status' => 'WARNING',
                'message' => 'Nomor Bill of Lading (B/L) belum terdeteksi pada dokumen ini.',
                'field_references' => ['bl_number'],
            ];
        }

        // Cek dengan dokumen lain dalam batch yang sama
        if ($batchId) {
            $otherDocs = ImportDocument::where(function ($q) use ($batchId) {
                    $q->where('batch_id', $batchId)
                        ->orWhereHas('file', fn($fq) => $fq->where('batch_id', $batchId));
                })
                ->where('id', '!=', $doc->id)
                ->with('fields')
                ->get();

            foreach ($otherDocs as $other) {
                $otherBlField = $other->fields()
                    ->whereIn('field_key', ['nomor_bl_awb', 'bl_number', 'bill_of_lading'])
                    ->first();
                $otherBl = $otherBlField?->effective_value;
                if ($otherBl && strtoupper(trim($otherBl)) !== strtoupper(trim($blNumber))) {
                    return [
                        'rule_code' => 'V01',
                        'rule_name' => 'Konsistensi Nomor B/L Antar-Dokumen',
                        'severity' => 'BLOCKING',
                        'status' => 'FAILED',
                        'message' => "Inkonsistensi Nomor B/L: Dokumen ini ({$blNumber}) berbeda dengan Dokumen #{$other->id} ({$otherBl}).",
                        'field_references' => ['bl_number'],
                    ];
                }
            }
        }

        return [
            'rule_code' => 'V01',
            'rule_name' => 'Konsistensi Nomor B/L Antar-Dokumen',
            'severity' => 'BLOCKING',
            'status' => 'PASSED',
            'message' => "Nomor B/L konsisten: {$blNumber}.",
            'field_references' => ['bl_number'],
        ];
    }

    protected function ruleV02WeightTolerance(ImportDocument $doc, array $fields): array
    {
        $grossWeight = (float) ($fields['gross_weight'] ?? 0);
        $netWeight = (float) ($fields['net_weight'] ?? 0);

        if ($grossWeight > 0 && $netWeight > 0 && $netWeight > $grossWeight) {
            return [
                'rule_code' => 'V02',
                'rule_name' => 'Toleransi Bobot Kotor vs Bobot Bersih',
                'severity' => 'WARNING',
                'status' => 'FAILED',
                'message' => "Bobot Bersih ({$netWeight} kg) tidak boleh lebih besar dari Bobot Kotor ({$grossWeight} kg).",
                'field_references' => ['gross_weight', 'net_weight'],
            ];
        }

        return [
            'rule_code' => 'V02',
            'rule_name' => 'Toleransi Bobot Kotor vs Bobot Bersih',
            'severity' => 'WARNING',
            'status' => 'PASSED',
            'message' => 'Rasio berat kargo wajar dan valid.',
            'field_references' => ['gross_weight', 'net_weight'],
        ];
    }

    protected function ruleV03InvoiceItemsSum(ImportDocument $doc, array $fields): array
    {
        $headerTotal = (float) ($fields['total_amount'] ?? $fields['invoice_total'] ?? $fields['total_nilai_valuta'] ?? 0);
        $itemsTotal = (float) $doc->items()->sum('total_price');

        if ($headerTotal > 0 && $itemsTotal > 0) {
            $diff = abs($headerTotal - $itemsTotal);
            if ($diff > 1.0) { // Toleransi selisih pembulatan $1
                return [
                    'rule_code' => 'V03',
                    'rule_name' => 'Sinkronisasi Total Header vs Akumulasi Item',
                    'severity' => 'WARNING',
                    'status' => 'FAILED',
                    'message' => "Selisih total invoice: Header = {$headerTotal}, Akumulasi Item = {$itemsTotal} (Selisih: {$diff}).",
                    'field_references' => ['total_amount'],
                ];
            }
        }

        return [
            'rule_code' => 'V03',
            'rule_name' => 'Sinkronisasi Total Header vs Akumulasi Item',
            'severity' => 'WARNING',
            'status' => 'PASSED',
            'message' => 'Total nilai invoice cocok dengan rincian item barang.',
            'field_references' => ['total_amount'],
        ];
    }

    protected function ruleV04ContainerChecksum(ImportDocument $doc, array $fields): array
    {
        $rawContainer = strtoupper(trim((string) ($fields['container_number'] ?? $fields['nomor_kontainer'] ?? '')));
        if (!$rawContainer) {
            return [
                'rule_code' => 'V04',
                'rule_name' => 'Validasi Checksum Kontainer ISO 6346',
                'severity' => 'WARNING',
                'status' => 'PASSED',
                'message' => 'Nomor kontainer tidak tertera pada dokumen ini.',
                'field_references' => ['container_number'],
            ];
        }

        $containerList = preg_split('/[\s,;|]+/', $rawContainer, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letterValues = [
            'A' => 10, 'B' => 12, 'C' => 13, 'D' => 14, 'E' => 15, 'F' => 16, 'G' => 17,
            'H' => 18, 'I' => 19, 'J' => 20, 'K' => 21, 'L' => 23, 'M' => 24, 'N' => 25,
            'O' => 26, 'P' => 27, 'Q' => 28, 'R' => 29, 'S' => 30, 'T' => 31, 'U' => 32,
            'V' => 34, 'W' => 35, 'X' => 36, 'Y' => 37, 'Z' => 38,
        ];

        $validatedNumbers = [];
        foreach ($containerList as $containerNo) {
            if (!preg_match('/^[A-Z]{4}[0-9]{7}$/', $containerNo)) {
                return [
                    'rule_code' => 'V04',
                    'rule_name' => 'Validasi Checksum Kontainer ISO 6346',
                    'severity' => 'WARNING',
                    'status' => 'FAILED',
                    'message' => "Format nomor kontainer '{$containerNo}' tidak memenuhi standar ISO 6346 (4 huruf diikuti 7 angka).",
                    'field_references' => ['container_number'],
                ];
            }

            $weightedSum = 0;
            for ($i = 0; $i < 10; $i++) {
                $ch = $containerNo[$i];
                $val = $i < 4 ? ($letterValues[$ch] ?? 0) : (int) $ch;
                $weightedSum += $val * (1 << $i);
            }
            $expectedCheckDigit = ($weightedSum % 11) % 10;
            $actualCheckDigit = (int) $containerNo[10];

            if ($actualCheckDigit !== $expectedCheckDigit) {
                return [
                    'rule_code' => 'V04',
                    'rule_name' => 'Validasi Checksum Kontainer ISO 6346',
                    'severity' => 'WARNING',
                    'status' => 'FAILED',
                    'message' => "Nomor kontainer '{$containerNo}' gagal checksum ISO 6346: check digit {$actualCheckDigit} tidak cocok (seharusnya {$expectedCheckDigit}).",
                    'field_references' => ['container_number'],
                ];
            }
            $validatedNumbers[] = $containerNo;
        }

        $joined = implode(', ', $validatedNumbers);

        return [
            'rule_code' => 'V04',
            'rule_name' => 'Validasi Checksum Kontainer ISO 6346',
            'severity' => 'WARNING',
            'status' => 'PASSED',
            'message' => "Nomor kontainer '{$joined}' valid memenuhi standar dan check digit ISO 6346.",
            'field_references' => ['container_number'],
        ];
    }

    protected function ruleV05HsCodeBtki(ImportDocument $doc): array
    {
        $invalidCodes = [];
        $items = $doc->items;

        foreach ($items as $item) {
            $rawHs = $item->hs_code ?? $item->hs_code_proposed ?? '';
            $hs = preg_replace('/[^0-9]/', '', (string) $rawHs);
            if ($hs !== '' && strlen($hs) !== 8) {
                $invalidCodes[] = (string) $rawHs;
            }
        }

        if (!empty($invalidCodes)) {
            return [
                'rule_code' => 'V05',
                'rule_name' => 'Validasi Keabsahan 8-Digit HS Code BTKI',
                'severity' => 'BLOCKING',
                'status' => 'FAILED',
                'message' => "Terdapat pos tarif yang tidak 8 digit: " . implode(', ', array_unique($invalidCodes)),
                'field_references' => ['hs_code'],
            ];
        }

        return [
            'rule_code' => 'V05',
            'rule_name' => 'Validasi Keabsahan 8-Digit HS Code BTKI',
            'severity' => 'BLOCKING',
            'status' => 'PASSED',
            'message' => 'Seluruh HS Code memenuhi format 8 digit BTKI.',
            'field_references' => ['hs_code'],
        ];
    }

    protected function ruleV06CurrencyAndKmk(ImportDocument $doc, array $fields): array
    {
        $currency = strtoupper(trim((string) ($fields['currency'] ?? $fields['kode_valuta'] ?? 'USD')));
        $refCurrencies = array_keys(\App\Models\CeisaReference::options('valuta'));
        $validCurrencies = array_unique(array_merge(
            ['USD', 'EUR', 'CNY', 'SGD', 'JPY', 'IDR', 'GBP', 'AUD', 'MYR', 'KRW', 'TWD', 'HKD', 'THB', 'VND', 'CHF', 'CAD', 'NZD', 'AED', 'SAR', 'PLN'],
            $refCurrencies
        ));

        if (!in_array($currency, $validCurrencies)) {
            return [
                'rule_code' => 'V06',
                'rule_name' => 'Kelengkapan Valuta Pabean & Kurs Pajak',
                'severity' => 'BLOCKING',
                'status' => 'FAILED',
                'message' => "Kode valuta asing '{$currency}' tidak dikenali dalam daftar kurs KMK kepabeanan.",
                'field_references' => ['currency'],
            ];
        }

        return [
            'rule_code' => 'V06',
            'rule_name' => 'Kelengkapan Valuta Pabean & Kurs Pajak',
            'severity' => 'BLOCKING',
            'status' => 'PASSED',
            'message' => "Valuta '{$currency}' terdaftar dan valid untuk perhitungan bea masuk.",
            'field_references' => ['currency'],
        ];
    }

    protected function ruleV07Npwp16Digit(ImportDocument $doc, array $fields): array
    {
        $npwp = preg_replace('/[^0-9]/', '', $fields['importer_npwp'] ?? $fields['client_npwp'] ?? '');

        if ($npwp && strlen($npwp) !== 15 && strlen($npwp) !== 16) {
            return [
                'rule_code' => 'V07',
                'rule_name' => 'Validasi NPWP 16 Digit Importir (PMK 112/2022)',
                'severity' => 'BLOCKING',
                'status' => 'FAILED',
                'message' => "Panjang digit NPWP ('{$npwp}') tidak valid. Wajib 15 digit (lama) atau 16 digit (NIK/NPWP 16).",
                'field_references' => ['importer_npwp'],
            ];
        }

        return [
            'rule_code' => 'V07',
            'rule_name' => 'Validasi NPWP 16 Digit Importir (PMK 112/2022)',
            'severity' => 'BLOCKING',
            'status' => 'PASSED',
            'message' => 'Identitas NPWP importir memenuhi regulasi PMK 112/2022.',
            'field_references' => ['importer_npwp'],
        ];
    }

    protected function ruleV08LartasPermits(ImportDocument $doc, array $fields, ?string $batchId): array
    {
        $candidateCodes = [];
        foreach ($doc->items as $item) {
            $clean = preg_replace('/[^0-9]/', '', (string) ($item->hs_code ?? $item->hs_code_proposed ?? ''));
            if (strlen($clean) === 8) {
                $candidateCodes[] = $clean;
            }
        }

        $fieldHs = preg_replace('/[^0-9]/', '', (string) ($fields['hs_code'] ?? $fields['kode_hs'] ?? ''));
        if (strlen($fieldHs) === 8) {
            $candidateCodes[] = $fieldHs;
        }

        $candidateCodes = array_values(array_unique($candidateCodes));
        $lartasCodes = [];

        foreach ($candidateCodes as $hs) {
            $dotted = substr($hs, 0, 4) . '.' . substr($hs, 4, 2) . '.' . substr($hs, 6, 2);

            $isHsLartas = HsCode::whereIn('code', [$hs, $dotted])
                ->where('has_lartas', true)
                ->exists();

            $hasRegulation = HsRegulation::whereRaw("REPLACE(hs_from, '.', '') <= ? AND REPLACE(hs_to, '.', '') >= ?", [$hs, $hs])
                ->exists();

            if ($isHsLartas || $hasRegulation) {
                $lartasCodes[] = $dotted;
            }
        }

        if (empty($lartasCodes)) {
            return [
                'rule_code' => 'V08',
                'rule_name' => 'Validasi Kelengkapan Izin Lartas',
                'severity' => 'BLOCKING',
                'status' => 'PASSED',
                'message' => 'Tidak ada pos tarif terkena ketentuan Lartas atau izin tidak dipersyaratkan.',
                'field_references' => ['lartas_permit_no'],
            ];
        }

        $permitVal = trim((string) ($fields['lartas_permit_no'] ?? $fields['lartas_permits'] ?? $fields['permit_number'] ?? ''));
        $hasPermitDoc = $batchId
            ? ImportDocument::where(function ($q) use ($batchId) {
                    $q->where('batch_id', $batchId)
                        ->orWhereHas('file', fn($fq) => $fq->where('batch_id', $batchId));
                })
                ->where('document_type', 'PERIJINAN_LARTAS')
                ->exists()
            : false;

        if ($permitVal === '' && !$hasPermitDoc) {
            return [
                'rule_code' => 'V08',
                'rule_name' => 'Validasi Kelengkapan Izin Lartas',
                'severity' => 'BLOCKING',
                'status' => 'FAILED',
                'message' => 'Komoditas Lartas (' . implode(', ', $lartasCodes) . ') wajib melampirkan dokumen/nomor izin Lartas (PI/LS/BPOM/SNI).',
                'field_references' => ['lartas_permit_no'],
            ];
        }

        return [
            'rule_code' => 'V08',
            'rule_name' => 'Validasi Kelengkapan Izin Lartas',
            'severity' => 'BLOCKING',
            'status' => 'PASSED',
            'message' => 'Perizinan Lartas lengkap untuk HS Code: ' . implode(', ', $lartasCodes) . '.',
            'field_references' => ['lartas_permit_no'],
        ];
    }

    protected function ruleV09PortConsistency(ImportDocument $doc, array $fields, ?string $batchId): array
    {
        $pol = strtoupper(trim((string) ($fields['pol'] ?? $fields['port_of_loading'] ?? '')));
        $pod = strtoupper(trim((string) ($fields['pod'] ?? $fields['port_of_discharge'] ?? '')));

        if ($batchId && ($pol !== '' || $pod !== '')) {
            $otherDocs = ImportDocument::where(function ($q) use ($batchId) {
                    $q->where('batch_id', $batchId)
                        ->orWhereHas('file', fn($fq) => $fq->where('batch_id', $batchId));
                })
                ->where('id', '!=', $doc->id)
                ->with('fields')
                ->get();

            foreach ($otherDocs as $other) {
                $otherFields = $other->fields->mapWithKeys(fn($f) => [$f->field_key => $f->effective_value]);
                $otherPol = strtoupper(trim((string) ($otherFields->get('pol') ?? $otherFields->get('port_of_loading') ?? '')));
                $otherPod = strtoupper(trim((string) ($otherFields->get('pod') ?? $otherFields->get('port_of_discharge') ?? '')));

                if ($pol !== '' && $otherPol !== '' && $pol !== $otherPol) {
                    return [
                        'rule_code' => 'V09',
                        'rule_name' => 'Konsistensi Pelabuhan Muat (POL) & Bongkar (POD)',
                        'severity' => 'WARNING',
                        'status' => 'FAILED',
                        'message' => "Inkonsistensi POL: Dokumen ini ({$pol}) berbeda dengan Dokumen #{$other->id} ({$otherPol}).",
                        'field_references' => ['pol', 'port_of_loading'],
                    ];
                }

                if ($pod !== '' && $otherPod !== '' && $pod !== $otherPod) {
                    return [
                        'rule_code' => 'V09',
                        'rule_name' => 'Konsistensi Pelabuhan Muat (POL) & Bongkar (POD)',
                        'severity' => 'WARNING',
                        'status' => 'FAILED',
                        'message' => "Inkonsistensi POD: Dokumen ini ({$pod}) berbeda dengan Dokumen #{$other->id} ({$otherPod}).",
                        'field_references' => ['pod', 'port_of_discharge'],
                    ];
                }
            }
        }

        return [
            'rule_code' => 'V09',
            'rule_name' => 'Konsistensi Pelabuhan Muat (POL) & Bongkar (POD)',
            'severity' => 'WARNING',
            'status' => 'PASSED',
            'message' => 'Pelabuhan muat (POL) dan bongkar (POD) konsisten antar-dokumen.',
            'field_references' => ['pol', 'pod'],
        ];
    }

    protected function ruleV10EntityLicenseCompleteness(ImportDocument $doc, array $fields, ?string $batchId): array
    {
        $batch = $doc->batch ?? ($batchId ? ImportBatch::with('client')->find($batchId) : null);
        $client = $batch?->client;

        if ($client && !$client->is_active) {
            return [
                'rule_code' => 'V10',
                'rule_name' => 'Kelengkapan Izin Entitas & NIB Importir/Eksportir',
                'severity' => 'BLOCKING',
                'status' => 'FAILED',
                'message' => "Entitas klien [{$client->name}] berstatus NON-AKTIF.",
                'field_references' => ['importer_nib', 'importer_npwp'],
            ];
        }

        $nib = trim((string) ($fields['importer_nib'] ?? $fields['nib'] ?? $client?->nib ?? ''));
        $npwp = preg_replace('/[^0-9]/', '', (string) ($fields['importer_npwp'] ?? $fields['client_npwp'] ?? $client?->npwp ?? ''));

        if ($nib === '' || $npwp === '') {
            return [
                'rule_code' => 'V10',
                'rule_name' => 'Kelengkapan Izin Entitas & NIB Importir/Eksportir',
                'severity' => 'BLOCKING',
                'status' => 'FAILED',
                'message' => 'Kelengkapan legalitas entitas belum terpenuhi: NIB dan NPWP importir/eksportir wajib tersedia.',
                'field_references' => ['importer_nib', 'importer_npwp'],
            ];
        }

        return [
            'rule_code' => 'V10',
            'rule_name' => 'Kelengkapan Izin Entitas & NIB Importir/Eksportir',
            'severity' => 'BLOCKING',
            'status' => 'PASSED',
            'message' => "Legalitas entitas lengkap (NIB: {$nib}).",
            'field_references' => ['importer_nib', 'importer_npwp'],
        ];
    }
}
