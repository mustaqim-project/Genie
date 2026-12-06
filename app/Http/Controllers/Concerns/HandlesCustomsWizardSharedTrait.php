<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Shipment;
use App\Services\Tracking\LiveRadarTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

trait HandlesCustomsWizardSharedTrait
{
    protected function classifyFileForCustoms(string $originalName, string $sampleText = '', bool $isExport = false): array
    {
        if ($isExport) {
            return $this->classifyExportFileForCustoms($originalName, $sampleText);
        }

        return $this->classifyImportFileForCustoms($originalName, $sampleText);
    }

    protected function classifyImportFileForCustoms(string $originalName, string $sampleText = ''): array
    {
        $upperName = strtoupper($originalName);
        $normalizedName = strtoupper(trim((string) preg_replace('/[_\-.]+/', ' ', pathinfo($originalName, PATHINFO_FILENAME))));
        $upperText = strtoupper(substr($sampleText, 0, 4000));
        $combined = $normalizedName . ' ' . $upperText;

        if (preg_match('/\b(COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|INVOICE|INV|FAKTUR)\b/i', $combined) || preg_match('/(?:^|_)INV(?:OICE)?(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '380';
            $slot = 'INVOICE';
            $label = 'Commercial Invoice';
        } elseif (preg_match('/\b(PACKING\s+LIST|WEIGHT\s+LIST|PACKING|PKL|P\/L)\b/i', $combined) || preg_match('/(?:^|_)PL(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '217';
            $slot = 'PACKING_LIST';
            $label = 'Packing List';
        } elseif (preg_match('/\b(MASTER\s+AIR\s+WAYBILL|MASTER\s+AWB|MAWB)\b/i', $combined)) {
            $kode = '741';
            $slot = 'BL_AWB';
            $label = 'Master Air Waybill (MAWB)';
        } elseif (preg_match('/\b(HOUSE\s+AIR\s+WAYBILL|HOUSE\s+AWB|AIR\s+WAYBILL|HAWB|AWB)\b/i', $combined) || preg_match('/(?:^|_)(?:MAWB|HAWB|AWB)(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '740';
            $slot = 'BL_AWB';
            $label = 'Air Waybill (AWB)';
        } elseif (preg_match('/\b(MASTER\s+BILL\s+OF\s+LADING|MASTER\s+B\/L|MASTER\s+BL|MBL)\b/i', $combined)) {
            $kode = '704';
            $slot = 'BL_AWB';
            $label = 'Master Bill of Lading';
        } elseif (preg_match('/\b(BILL\s+OF\s+LADING|OCEAN\s+B\/L|HOUSE\s+B\/L|HOUSE\s+BL|HBL|B\/L)\b/i', $combined) || preg_match('/(?:^|_)BL(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '705';
            $slot = 'BL_AWB';
            $label = 'Bill of Lading (B/L)';
        } elseif (preg_match('/\b(BOOKING\s+CONFIRMATION|SHIPPING\s+INSTRUCTION|BOOKING|S\/I)\b/i', $combined)) {
            $kode = '740';
            $slot = 'BL_AWB';
            $label = 'Delivery Order / Booking';
        } elseif (preg_match('/\b(E-?COO|E-?CO|ELECTRONIC\s+CERTIFICATE\s+OF\s+ORIGIN)\b/i', $combined)) {
            $kode = '861';
            $slot = 'COO_FORME';
            $label = 'Certificate of Origin (e-COO / Form SKA)';
        } elseif (preg_match('/\b(CERTIFICATE\s+OF\s+ORIGIN|COO|SKA|ACFTA|ATIGA|FORM[\s_\-]*[ED]|FORM[\s_\-]*AK|FORM[\s_\-]*AI)\b/i', $combined) || preg_match('/(?:^|[^A-Z0-9])(?:COO|SKA|FORME|FE|FD)(?:[^A-Z0-9]|$)/i', $upperName)) {
            $kode = '861';
            $slot = 'COO_FORME';
            $label = 'Certificate of Origin (COO / SKA)';
        } elseif (preg_match('/\b(LAPORAN\s+SURVEYOR|SURVEYOR\s+REPORT)\b/i', $combined) || preg_match('/(?:^|_)LS(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '814';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Laporan Surveyor (LS)';
        } elseif (preg_match('/\b(PERSETUJUAN\s+IMPOR|PI\s+KEMENDAG|SURAT\s+PI)\b/i', $combined) || preg_match('/(?:^|_)PI(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '810';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Persetujuan Impor (PI/PE)';
        } elseif (preg_match('/\b(BPOM|SKI\s+BPOM)\b/i', $combined)) {
            $kode = '852';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Surat Persetujuan BPOM / SKI';
        } elseif (preg_match('/\b(POSTEL|SDPPI|KOMINFO|KEMENKES|ALAT\s+KESEHATAN)\b/i', $combined)) {
            $kode = '853';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Rekomendasi / Izin Teknis';
        } elseif (preg_match('/\b(PHYTOSANITARY)\b/i', $combined)) {
            $kode = '862';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Phytosanitary Certificate';
        } elseif (preg_match('/\b(HEALTH\s+CERTIFICATE)\b/i', $combined)) {
            $kode = '951';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Health Certificate';
        } elseif (preg_match('/\b(KARANTINA|QUARANTINE)\b/i', $combined)) {
            $kode = '831';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Sertifikat Karantina';
        } elseif (preg_match('/\b(LETTER\s+OF\s+CREDIT|L\/C)\b/i', $combined)) {
            $kode = '465';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Letter of Credit (L/C)';
        } elseif (preg_match('/\b(INSURANCE|ASURANSI|POLIS|MARINE\s+CARGO)\b/i', $combined)) {
            $kode = '999';
            $slot = 'INSURANCE';
            $label = 'Polis Asuransi Kargo';
        } else {
            $kode = '999';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Dokumen Pelengkap';
        }

        // Deteksi nomor dokumen (utamakan label spesifik dokumen sebelum pola umum)
        $nomor = null;
        if (preg_match('/(?:INVOICE\s*NO\.?|INV\s*NO\.?|COMMERCIAL\s+INVOICE\s*NO\.?|PACKING\s*LIST\s*NO\.?|P\/?L\s*NO\.?|PACKING\s*NO\.?|B\/?L\s*NO\.?|BL#|AWB\s*NO\.?|MAWB\s*NO\.?|HAWB\s*NO\.?|COO\s*NO\.?|SKA\s*NO\.?|CERTIFICATE\s+NO\.?|REFERENCE\s+NO\.?|REF\.?\s*NO\.?|FORM\s+[A-Z]+\s+NO\.?|DOCUMENT\s*NO\.?)[\s:#\-]+([A-Z0-9\-\/]{4,30})/i', $upperText, $m)) {
            $cand = trim($m[1]);
            if (!preg_match('/^(?:DATE|OF|ISSUED|NUMBER|NO)$/i', $cand)) {
                $nomor = $cand;
            }
        } elseif (preg_match('/(?:^|\n)\s*NOMOR[\s:#\-]+([A-Z0-9\-\/]{4,30})/i', $upperText, $m)) {
            $nomor = trim($m[1]);
        }

        if ($kode === '861') {
            $cooMeta = app(\App\Services\Shipment\DocumentExtractionService::class)->extractCooMetadata($sampleText, [$originalName]);
            if (!empty($cooMeta['coo_number'])) {
                $nomor = $cooMeta['coo_number'];
            }
            if (!empty($cooMeta['coo_date'])) {
                $tanggal = $cooMeta['coo_date'];
            }
        }

        if (!$nomor) {
            $baseName = pathinfo($originalName, PATHINFO_FILENAME);
            $cleanName = preg_replace('/^(INVOICE|INV|PACKING_LIST|PACKING|PKL|PL|BL|AWB|MAWB|HAWB|COO|FORME|SKA|FE|FD|INSURANCE|DOC)[_\-\s]*/i', '', $baseName);
            $nomor = !empty($cleanName) && strlen($cleanName) >= 3 ? strtoupper($cleanName) : strtoupper($baseName);
        }

        // Deteksi tanggal dokumen (mendukung semua tahun & format umum)
        if (!isset($tanggal) || $tanggal === null) {
            if (preg_match('/\b((?:19|20)[0-9]{2})[-_\.\/](0[1-9]|1[0-2])[-_\.\/](0[1-9]|[12][0-9]|3[01])\b/', $combined, $m)) {
                $tanggal = "{$m[1]}-{$m[2]}-{$m[3]}";
            } elseif (preg_match('/\b(0[1-9]|[12][0-9]|3[01])[-_\.\/](0[1-9]|1[0-2])[-_\.\/]((?:19|20)[0-9]{2})\b/', $combined, $m)) {
                $tanggal = "{$m[3]}-{$m[2]}-{$m[1]}";
            } elseif (preg_match('/\b(\d{1,2}\s+(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\s+(?:19|20)[0-9]{2}|(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\s+\d{1,2},?\s*(?:19|20)[0-9]{2})\b/i', $combined, $m)) {
                try {
                    $tanggal = \Carbon\Carbon::parse($m[1])->format('Y-m-d');
                } catch (\Throwable) {
                    $tanggal = date('Y-m-d');
                }
            } else {
                $tanggal = date('Y-m-d');
            }
        }

        return [
            'kode_dokumen' => $kode,
            'slot' => $slot,
            'label' => $label,
            'nomor_dokumen' => $nomor,
            'tanggal_dokumen' => $tanggal,
        ];
    }

    protected function classifyExportFileForCustoms(string $originalName, string $sampleText = ''): array
    {
        $upperName = strtoupper($originalName);
        $normalizedName = strtoupper(trim((string) preg_replace('/[_\-.]+/', ' ', pathinfo($originalName, PATHINFO_FILENAME))));
        $upperText = strtoupper(substr($sampleText, 0, 4000));
        $combined = $normalizedName . ' ' . $upperText;

        if (preg_match('/\b(COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|INVOICE|INV|FAKTUR)\b/i', $combined) || preg_match('/(?:^|_)INV(?:OICE)?(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '380';
            $slot = 'INVOICE';
            $label = 'Commercial Invoice Ekspor';
        } elseif (preg_match('/\b(PACKING\s+LIST|WEIGHT\s+LIST|PACKING|PKL|P\/L)\b/i', $combined) || preg_match('/(?:^|_)(?:EXP_)?PL(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '217';
            $slot = 'PACKING_LIST';
            $label = 'Packing List Ekspor';
        } elseif (preg_match('/\b(MASTER\s+AIR\s+WAYBILL|MASTER\s+AWB|MAWB)\b/i', $combined)) {
            $kode = '741';
            $slot = 'BL_AWB';
            $label = 'Master Air Waybill (MAWB)';
        } elseif (preg_match('/\b(HOUSE\s+AIR\s+WAYBILL|HOUSE\s+AWB|AIR\s+WAYBILL|HAWB|AWB)\b/i', $combined) || preg_match('/(?:^|_)(?:MAWB|HAWB|AWB)(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '740';
            $slot = 'BL_AWB';
            $label = 'Air Waybill (AWB)';
        } elseif (preg_match('/\b(MASTER\s+BILL\s+OF\s+LADING|MASTER\s+B\/L|MASTER\s+BL|MBL)\b/i', $combined)) {
            $kode = '704';
            $slot = 'BL_AWB';
            $label = 'Master Bill of Lading';
        } elseif (preg_match('/\b(BILL\s+OF\s+LADING|OCEAN\s+B\/L|HOUSE\s+B\/L|HOUSE\s+BL|HBL|B\/L|BOOKING\s+CONFIRMATION|SHIPPING\s+INSTRUCTION|BOOKING|S\/I)\b/i', $combined) || preg_match('/(?:^|_)BL(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '705';
            $slot = 'BL_AWB';
            $label = 'Bill of Lading / Booking Ekspor';
        } elseif (preg_match('/\b(E-?COO|E-?CO|ELECTRONIC\s+CERTIFICATE\s+OF\s+ORIGIN)\b/i', $combined)) {
            $kode = '861';
            $slot = 'COO_FORME';
            $label = 'Certificate of Origin (e-COO / Form SKA)';
        } elseif (preg_match('/\b(CERTIFICATE\s+OF\s+ORIGIN|COO|SKA|ACFTA|ATIGA|FORM[\s_\-]*[ED]|FORM[\s_\-]*AK|FORM[\s_\-]*AI)\b/i', $combined) || preg_match('/(?:^|[^A-Z0-9])(?:COO|SKA|FORME|FE|FD)(?:[^A-Z0-9]|$)/i', $upperName)) {
            $kode = '861';
            $slot = 'COO_FORME';
            $label = 'Certificate of Origin (COO / SKA)';
        } elseif (preg_match('/\b(V-?LEGAL|SVLK|FLEGT)\b/i', $combined)) {
            $kode = '854';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Dokumen V-Legal / FLEGT';
        } elseif (preg_match('/\b(LAPORAN\s+SURVEYOR|SURVEYOR\s+REPORT)\b/i', $combined) || preg_match('/(?:^|_)LS(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '880';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Laporan Surveyor Ekspor (LS)';
        } elseif (preg_match('/\b(PHYTOSANITARY)\b/i', $combined)) {
            $kode = '862';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Phytosanitary Certificate';
        } elseif (preg_match('/\b(HEALTH\s+CERTIFICATE)\b/i', $combined)) {
            $kode = '951';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Health Certificate';
        } elseif (preg_match('/\b(KARANTINA|QUARANTINE)\b/i', $combined)) {
            $kode = '831';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Sertifikat Karantina';
        } elseif (preg_match('/\b(PERSETUJUAN\s+EKSPOR|PE\s+KEMENDAG|ET-?KOPI)\b/i', $combined) || preg_match('/(?:^|_)PE(?:_|\d|\.|$)/i', $upperName)) {
            $kode = '810';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Persetujuan Ekspor (PE Kemendag)';
        } elseif (preg_match('/\b(LETTER\s+OF\s+CREDIT|L\/C)\b/i', $combined)) {
            $kode = '465';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Letter of Credit (L/C)';
        } elseif (preg_match('/\b(DHE|DEVISA\s+HASIL\s+EKSPOR)\b/i', $combined)) {
            $kode = '111';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Bank Devisa Hasil Ekspor (DHE)';
        } elseif (preg_match('/\b(INSURANCE|ASURANSI|POLIS|MARINE\s+CARGO)\b/i', $combined)) {
            $kode = '999';
            $slot = 'INSURANCE';
            $label = 'Polis Asuransi Kargo';
        } else {
            $kode = '999';
            $slot = 'PERIJINAN_LARTAS';
            $label = 'Dokumen Pelengkap Ekspor';
        }

        $nomor = null;
        if (preg_match('/(?:INVOICE\s*NO\.?|INV\s*NO\.?|COMMERCIAL\s+INVOICE\s*NO\.?|PACKING\s*LIST\s*NO\.?|P\/?L\s*NO\.?|PACKING\s*NO\.?|B\/?L\s*NO\.?|BL#|AWB\s*NO\.?|MAWB\s*NO\.?|HAWB\s*NO\.?|BKG\s*NO\.?|BOOKING\s*NO\.?|COO\s*NO\.?|SKA\s*NO\.?|CERTIFICATE\s+NO\.?|REFERENCE\s+NO\.?|REF\.?\s*NO\.?|FORM\s+[A-Z]+\s+NO\.?|DOCUMENT\s*NO\.?)[\s:#\-]+([A-Z0-9\-\/]{4,30})/i', $upperText, $m)) {
            $cand = trim($m[1]);
            if (!preg_match('/^(?:DATE|OF|ISSUED|NUMBER|NO)$/i', $cand)) {
                $nomor = $cand;
            }
        } elseif (preg_match('/(?:^|\n)\s*NOMOR[\s:#\-]+([A-Z0-9\-\/]{4,30})/i', $upperText, $m)) {
            $nomor = trim($m[1]);
        }

        if ($kode === '861') {
            $cooMeta = app(\App\Services\Shipment\DocumentExtractionService::class)->extractCooMetadata($sampleText, [$originalName]);
            if (!empty($cooMeta['coo_number'])) {
                $nomor = $cooMeta['coo_number'];
            }
            if (!empty($cooMeta['coo_date'])) {
                $tanggal = $cooMeta['coo_date'];
            }
        }

        if (!$nomor) {
            $baseName = pathinfo($originalName, PATHINFO_FILENAME);
            $cleanName = preg_replace('/^(EXP_INV|EXP_PL|INVOICE|INV|PACKING_LIST|PACKING|PKL|PL|BL|AWB|MAWB|HAWB|COO|FORME|SKA|FE|FD|INSURANCE|DOC)[_\-\s]*/i', '', $baseName);
            $nomor = !empty($cleanName) && strlen($cleanName) >= 3 ? strtoupper($cleanName) : strtoupper($baseName);
        }

        if (!isset($tanggal) || $tanggal === null) {
            if (preg_match('/\b((?:19|20)[0-9]{2})[-_\.\/](0[1-9]|1[0-2])[-_\.\/](0[1-9]|[12][0-9]|3[01])\b/', $combined, $m)) {
                $tanggal = "{$m[1]}-{$m[2]}-{$m[3]}";
            } elseif (preg_match('/\b(0[1-9]|[12][0-9]|3[01])[-_\.\/](0[1-9]|1[0-2])[-_\.\/]((?:19|20)[0-9]{2})\b/', $combined, $m)) {
                $tanggal = "{$m[3]}-{$m[2]}-{$m[1]}";
            } elseif (preg_match('/\b(\d{1,2}\s+(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\s+(?:19|20)[0-9]{2}|(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\s+\d{1,2},?\s*(?:19|20)[0-9]{2})\b/i', $combined, $m)) {
                try {
                    $tanggal = \Carbon\Carbon::parse($m[1])->format('Y-m-d');
                } catch (\Throwable) {
                    $tanggal = date('Y-m-d');
                }
            } else {
                $tanggal = date('Y-m-d');
            }
        }

        return [
            'kode_dokumen' => $kode,
            'slot' => $slot,
            'label' => $label,
            'nomor_dokumen' => $nomor,
            'tanggal_dokumen' => $tanggal,
        ];
    }

    /**
     * @return array{configured:bool,provider:string,default_model:string,models:array<int,array<string,mixed>>}
     */
    protected function buildWizardAiOptions(): array
    {
        $ai = app(\App\Services\Ai\OpenAiCustomsService::class);
        $configured = $ai->isAvailable();
        $models = collect(config('ai.models', []))
            ->map(fn ($m, $id) => [
                'id' => (string) ($m['id'] ?? $id),
                'name' => (string) ($m['name'] ?? $id),
                'provider' => (string) ($m['provider'] ?? 'AI'),
                'badge' => (string) ($m['badge'] ?? ''),
            ])
            ->values()
            ->all();

        $defaultModel = (string) (
            (\Illuminate\Support\Facades\Schema::hasTable('system_settings') && class_exists(\App\Models\SystemSetting::class)
                ? \App\Models\SystemSetting::get('ai_default_model')
                : null)
            ?: config('ai.default_model', 'ag/gemini-3.8-flash-high')
        );

        return [
            'configured' => $configured,
            'provider' => $ai->getProvider(),
            'default_model' => $defaultModel,
            'models' => $models,
        ];
    }

    protected function resolveDocumentDisk(?string $filePath): ?string
    {
        if (empty($filePath)) {
            return null;
        }
        if (Storage::disk('private')->exists($filePath)) {
            return 'private';
        }
        if (Storage::disk('public')->exists($filePath)) {
            return 'public';
        }
        return null;
    }

    /**
     * Ambil daftar path berkas fisik aktif (is_current = true) pada shipment untuk ekstraksi dokumen.
     *
     * @return array<int, string>
     */
    protected function getCurrentExtractionFilePaths(Shipment $shipment): array
    {
        $docs = $shipment->documents()
            ->get()
            ->filter(fn ($d) => !empty($d->file_path) && $this->resolveDocumentDisk($d->file_path) !== null)
            ->values();

        if ($docs->isEmpty()) {
            return [];
        }

        $currentDocs = $docs->filter(fn ($d) => (bool) $d->is_current)->values();
        $selectedDocs = $currentDocs->isNotEmpty() ? $currentDocs : $docs;

        return $selectedDocs
            ->map(function ($d) {
                $disk = $this->resolveDocumentDisk($d->file_path);
                if (!$disk) {
                    return null;
                }
                return [
                    'path' => Storage::disk($disk)->path($d->file_path),
                    'name' => $d->nama_file ?: basename((string) $d->file_path),
                    'doc_type' => $d->jenis_dokumen,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function shouldReplaceBarangPayload(array $existingBarang): bool
    {
        if (empty($existingBarang)) {
            return true;
        }
        foreach ($existingBarang as $row) {
            $uraian = trim((string) ($row['uraian'] ?? ($row['uraianBarang'] ?? '')));
            $hs = preg_replace('/[^0-9]/', '', (string) ($row['posTarif'] ?? ($row['hs_code'] ?? ($row['kodeHs'] ?? ''))));
            $fob = (float) ($row['fob'] ?? ($row['cif'] ?? 0));
            if ($uraian !== '' && ($hs !== '' || $fob > 0)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Deteksi bendera kapal, posisi realtime, & ETA pengangkut via Open API gratis
     * (Open Waters AIS untuk laut, adsb.lol + OpenSky ADS-B untuk udara).
     */
    public function detectCarrier(Request $request, LiveRadarTrackingService $radarService): JsonResponse
    {
        $validated = $request->validate([
            'cara_angkut' => 'nullable|string|max:5',
            'nama_sarana_pengangkut' => 'nullable|string|max:255',
            'nomor_voyage' => 'nullable|string|max:100',
            'pelabuhan_muat' => 'nullable|string|max:50',
            'pelabuhan_bongkar' => 'nullable|string|max:50',
            'shipment_id' => 'nullable|uuid',
        ]);

        try {
            $result = $radarService->detectCarrierDetails($validated);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Carrier detection error: ' . $e->getMessage(), [
                'exception' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mendeteksi posisi & ETA pengangkut secara live. Silakan coba beberapa saat lagi.',
            ], 500);
        }
        if (!($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Nama sarana pengangkut atau nomor voyage wajib diisi.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['explanation'] ?? 'Deteksi sarana pengangkut selesai.',
            'data' => $result,
            'flag' => $result['flag'] ?? null,
            'flag_name' => $result['flag_name'] ?? null,
            'eta_date_ymd' => $result['eta_date_ymd'] ?? null,
            'actual_arrival_date_ymd' => $result['actual_arrival_date_ymd'] ?? null,
            'arrival_date_ymd' => $result['arrival_date_ymd'] ?? ($result['eta_date_ymd'] ?? null),
            'eta_date' => $result['eta_date'] ?? null,
            'eta_display' => $result['eta_display'] ?? null,
            'ref_updates' => $result['ref_updates'] ?? [],
        ]);
    }

}
