<?php

namespace App\Http\Controllers;

use App\Models\CeisaApiLog;
use App\Models\HsCode;
use App\Models\HsRegulation;
use App\Services\Ceisa\CeisaAuthService;
use App\Services\Ceisa\CeisaBtkiTariffSyncService;
use App\Services\Ceisa\CeisaClientService;
use App\Services\Ceisa\CeisaHsCodeService;
use App\Services\Ceisa\CeisaDocumentSyncService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class CeisaConfigController extends Controller implements HasMiddleware
{
    protected CeisaAuthService $authService;
    protected CeisaClientService $clientService;
    protected CeisaBtkiTariffSyncService $btkiSyncService;
    protected CeisaHsCodeService $hsCodeService;
    protected CeisaDocumentSyncService $syncService;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.view|setting.manage', only: ['index']),
            new Middleware('permission:setting.manage|document.edit', only: ['storeReference', 'updateReference', 'toggleReference', 'destroyReference']),
            new Middleware('permission:setting.manage', except: ['index', 'storeReference', 'updateReference', 'toggleReference', 'destroyReference']),
        ];
    }

    public function __construct(
        CeisaAuthService $authService,
        CeisaClientService $clientService,
        CeisaBtkiTariffSyncService $btkiSyncService,
        CeisaHsCodeService $hsCodeService,
        CeisaDocumentSyncService $syncService
    ) {
        $this->authService = $authService;
        $this->clientService = $clientService;
        $this->btkiSyncService = $btkiSyncService;
        $this->hsCodeService = $hsCodeService;
        $this->syncService = $syncService;
    }

    public function index(Request $request)
    {
        $config = config('ceisa');
        $ceisaSecretStatus = [
            'api_key' => !empty($config['api']['api_key']),
            'password' => !empty($config['api']['password']),
            'webhook_secret' => !empty($config['api']['webhook_secret']),
        ];
        if (isset($config['api']) && is_array($config['api'])) {
            $config['api']['api_key'] = '';
            $config['api']['password'] = '';
            $config['api']['webhook_secret'] = '';
        }
        $logs = CeisaApiLog::latest()->paginate(10, ['*'], 'logs_page');

        $searchHs = $request->get('search_hs');
        $lartasFilter = $request->get('lartas_filter');

        $hsQuery = HsCode::query();

        if ($searchHs) {
            $hsQuery->where(function ($q) use ($searchHs) {
                $q->where('code', 'like', "%{$searchHs}%")
                  ->orWhere('description', 'like', "%{$searchHs}%")
                  ->orWhere('btki', 'like', "%{$searchHs}%");
            });
        }

        if ($lartasFilter === 'lartas') {
            $hsQuery->where('has_lartas', true);
        } elseif ($lartasFilter === 'non_lartas') {
            $hsQuery->where('has_lartas', false)->whereNotNull('lartas_desc');
        } elseif ($lartasFilter === 'unverified') {
            $hsQuery->where('has_lartas', false)->whereNull('lartas_desc');
        }

        $hsCodes = $hsQuery->orderBy('code')->paginate(12, ['*'], 'hs_page')->withQueryString();
        $hsStats = $this->btkiSyncService->getStats();

        $kantorPabeanList = \App\Models\CeisaReference::options('kantor_pabean') ?: ($config['kantor_pabean'] ?? []);

        $refCategory = trim((string) $request->get('ref_category', ''));
        $refSearch = trim((string) $request->get('ref_search', ''));
        $refQuery = \App\Models\CeisaReference::query();
        if ($refCategory !== '') {
            $refQuery->where('category', $refCategory);
        }
        if ($refSearch !== '') {
            $refQuery->where(function ($q) use ($refSearch) {
                $q->where('code', 'like', "%{$refSearch}%")
                    ->orWhere('name', 'like', "%{$refSearch}%")
                    ->orWhere('category', 'like', "%{$refSearch}%");
            });
        }
        $ceisaReferences = $refQuery->orderBy('category')->orderBy('code')->paginate(15, ['*'], 'refs_page')->withQueryString();
        $referenceCategories = \App\Models\CeisaReference::query()->select('category')->distinct()->orderBy('category')->pluck('category');

        return view('config.index', compact(
            'config',
            'ceisaSecretStatus',
            'logs',
            'hsCodes',
            'hsStats',
            'searchHs',
            'lartasFilter',
            'kantorPabeanList',
            'ceisaReferences',
            'referenceCategories',
            'refCategory',
            'refSearch'
        ));
    }

    public function testAuth()
    {
        try {
            $this->authService->clearToken();
            $token = $this->authService->getAccessToken();

            return back()->with('success', 'Koneksi ke Otorisasi OAuth CEISA 4.0 BERHASIL! Token: ' . substr($token, 0, 25) . '...');
        } catch (\Throwable $e) {
            return back()->with('error', 'Koneksi GAGAL: ' . $e->getMessage());
        }
    }

    /**
     * Trigger Sinkronisasi Master HS Code BTKI 2022 dari Bea Cukai
     */
    public function syncHsCodes(Request $request)
    {
        try {
            $result = $this->btkiSyncService->syncFromBtkiRegistry(true);

            if ($result['success']) {
                return back()->with('success', "Sinkronisasi Master HS Code BTKI 2022 Berhasil! Total Pos Tarif aktif: {$result['total_in_db']}, Regulasi Dokumen Lartas terhubung: {$result['regulations_synced']}.");
            }

            return back()->with('error', 'Gagal sinkronisasi BTKI 2022: ' . ($result['error'] ?? 'Terjadi kesalahan sistem'));
        } catch (\Throwable $e) {
            return back()->with('error', 'Kesalahan saat sinkronisasi: ' . $e->getMessage());
        }
    }

    /**
     * Tarik tarif aktual BM, PPN, PPh & Lartas langsung dari Live Gateway CEISA 4.0 Open API (/tarif-hs).
     */
    public function syncHsFromApi(Request $request)
    {
        $limit = max(1, min(500, (int) $request->input('limit', 100)));
        $codes = array_filter(preg_split('/[\s,;]+/', (string) $request->input('hs_codes', '')) ?: []);

        $result = $this->btkiSyncService->syncPendingFromCeisaApi($limit, $codes);

        return back()->with(
            !empty($result['success']) ? 'success' : 'error',
            $result['message'] ?? 'Sinkronisasi CEISA Open API selesai.'
        );
    }

    /**
     * Impor file Excel/CSV Master HS Code & Tarif (BM, PPN, PPh, BK, Lartas) dari INSW INTR / BTKI.
     */
    public function importHsTariffs(Request $request)
    {
        $request->validate([
            'hs_file' => 'required|file|mimes:xlsx,xls,csv,txt|max:51200',
        ]);

        try {
            $file = $request->file('hs_file');
            $result = $this->btkiSyncService->importTariffSpreadsheet($file->getRealPath());

            if (!($result['success'] ?? false)) {
                return back()->with('error', $result['error'] ?? 'Gagal mengimpor file tarif HS Code.');
            }

            $msg = "Impor file HS Code selesai: {$result['inserted']} baru, {$result['updated']} diperbarui (Total DB: {$result['total_in_db']}).";
            if (!($result['has_tariff_columns'] ?? false)) {
                $msg .= ' Catatan: File tidak memiliki kolom tarif BM/PPN/PPh - hanya uraian BTKI yang diperbarui; gunakan tombol Tarik Tarif Live CEISA atau unggah spreadsheet dengan kolom BM, PPN, PPh (dari INSW INTR).';
            } else {
                $msg .= " Sebanyak {$result['tariffs_updated']} pos tarif diperbarui nilai BM/PPN/PPh aktualnya.";
            }

            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memproses file Excel/CSV HS Code: ' . $e->getMessage());
        }
    }

    /**
     * Tarik dan Sinkronisasikan Data dari CEISA berdasarkan Nomor Aju
     */
    public function syncDocument(Request $request)
    {
        $validated = $request->validate([
            'nomor_aju' => 'required|string|min:6|max:40',
            'auto_create_shipment' => 'nullable|boolean',
        ]);

        try {
            $autoCreate = $request->boolean('auto_create_shipment', true);
            $result = $this->syncService->syncByNomorAju($validated['nomor_aju'], $autoCreate);

            if ($result['success']) {
                $status = $result['status'] ?? 'UPDATE';
                $jalur = $result['jalur'] ? " (Jalur {$result['jalur']})" : '';
                return back()->with('success', "Sinkronisasi Nomor Aju {$validated['nomor_aju']} Berhasil! Status pabean terkini: {$status}{$jalur}.");
            }

            return back()->with('error', $result['message'] ?? 'Gagal sinkronisasi data CEISA.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Terjadi kesalahan saat sinkronisasi: ' . $e->getMessage());
        }
    }

    /**
     * Impor File Ekspor Portal CEISA 4.0 (.xlsx / .json / .pdf) untuk melengkapi
     * Importir, NPWP, Kontainer, BL/AWB, Nilai Pabean, dan seluruh Item Barang.
     */
    public function importDocument(Request $request, \App\Services\Ceisa\CeisaExportImportService $importService)
    {
        $validated = $request->validate([
            'ceisa_file' => 'required|file|mimes:xlsx,xls,json,txt,pdf|max:20480',
            'nomor_aju' => 'nullable|string|min:6|max:40',
            'sync_status_after' => 'nullable|boolean',
        ]);

        try {
            $result = $importService->importFromUploadedFile(
                $request->file('ceisa_file'),
                $validated['nomor_aju'] ?? null,
                $request->boolean('sync_status_after', true)
            );

            if ($result['success'] ?? false) {
                return back()->with('success', $result['message']);
            }

            return back()->with('error', $result['message'] ?? 'Gagal mengimpor file ekspor CEISA 4.0.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Terjadi kesalahan saat impor file CEISA: ' . $e->getMessage());
        }
    }

    /**
     * Tarik Sinkronisasi Massal Seluruh Dokumen Aktif
     */
    public function syncAllActive()
    {
        try {
            $res = $this->syncService->syncAllActiveDocuments();
            return back()->with('success', "Sinkronisasi massal pabean selesai: {$res['synced']} dokumen berhasil diperbarui, {$res['failed']} gagal.");
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memproses sinkronisasi massal: ' . $e->getMessage());
        }
    }

    /**
     * Tarik SEMUA Data CEISA Sekaligus (Dokumen + Kurs Valuta + Pos Tarif BTKI)
     */
    public function syncAllEverything()
    {
        try {
            $res = $this->syncService->syncAllFromCeisa(true, true);
            $docCount = $res['documents']['synced'] ?? 0;
            $docFail = $res['documents']['failed'] ?? 0;
            $kursCount = $res['kurs']['synced'] ?? 0;
            $hsCount = $res['hs_codes']['total_in_db'] ?? 0;
            $mode = $res['mode'] ?? 'SANDBOX';

            return back()->with(
                'success',
                "Tarik Semua Data CEISA ({$mode}) selesai! Dokumen disinkronkan: {$docCount} (gagal: {$docFail}), Kurs Pajak: {$kursCount} valuta, Master HS Code BTKI aktif: {$hsCount}."
            );
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal menarik semua data CEISA: ' . $e->getMessage());
        }
    }

    /**
     * Simpan Pengaturan Gateway API CEISA 4.0
     */
    public function saveApiSettings(Request $request)
    {
        $validated = $request->validate([
            'ceisa_mode' => 'required|in:sandbox,production',
            'ceisa_base_url' => 'required|url',
            'ceisa_auth_url' => 'required|url',
            'ceisa_refresh_token_url' => 'nullable|url',
            'ceisa_username' => 'required|string|max:100',
            'ceisa_password' => 'nullable|string|max:100',
            'ceisa_api_key' => 'nullable|string|max:100',
            'ceisa_application_id' => 'nullable|string|max:100',
            'ceisa_whatsapp_no' => 'nullable|string|max:50',
            'ceisa_webhook_secret' => 'nullable|string|max:150',
            'ceisa_read_only' => 'nullable|boolean',
            'company_name' => 'required|string|max:200',
            'company_nib' => 'required|string|max:50',
            'company_npwp' => 'required|string|max:50',
            'company_address' => 'required|string|max:500',
            'company_kode_kantor' => 'required|string|max:20',
            'company_id_perusahaan' => 'required|string|max:20',
        ]);

        $mockMode = $validated['ceisa_mode'] === 'sandbox' ? '1' : '0';

        \App\Models\SystemSetting::set('ceisa_env', $validated['ceisa_mode'], 'ceisa', 'Lingkungan CEISA 4.0');
        \App\Models\SystemSetting::set('ceisa_mock_mode', $mockMode, 'ceisa', 'Mode Mock Simulator');
        \App\Models\SystemSetting::set('ceisa_base_url', $validated['ceisa_base_url'], 'ceisa', 'Base URL Gateway DJBC');
        \App\Models\SystemSetting::set('ceisa_auth_url', $validated['ceisa_auth_url'], 'ceisa', 'Auth Login URL DJBC');
        if (!empty($validated['ceisa_refresh_token_url'])) {
            \App\Models\SystemSetting::set('ceisa_refresh_token_url', $validated['ceisa_refresh_token_url'], 'ceisa', 'Refresh Token URL');
        }
        \App\Models\SystemSetting::set('ceisa_username', $validated['ceisa_username'], 'ceisa', 'Username API DJBC');
        if ($this->isUsableSecret($validated['ceisa_password'] ?? null)) {
            \App\Models\SystemSetting::set('ceisa_password', trim((string) $validated['ceisa_password']), 'ceisa', 'Password API DJBC');
        }
        if ($this->isUsableSecret($validated['ceisa_api_key'] ?? null)) {
            \App\Models\SystemSetting::set('ceisa_api_key', trim((string) $validated['ceisa_api_key']), 'ceisa', 'API Key Resmi DJBC');
        }
        \App\Models\SystemSetting::set('ceisa_application_id', $validated['ceisa_application_id'] ?? '', 'ceisa', 'Application ID Resmi DJBC');
        \App\Models\SystemSetting::set('ceisa_whatsapp_no', $validated['ceisa_whatsapp_no'] ?? '', 'ceisa', 'Nomor WhatsApp Notifikasi DJBC');
        if ($this->isUsableSecret($validated['ceisa_webhook_secret'] ?? null)) {
            \App\Models\SystemSetting::set('ceisa_webhook_secret', trim((string) $validated['ceisa_webhook_secret']), 'ceisa', 'Secret Token Verifikasi Webhook Callback CEISA');
        }
        \App\Models\SystemSetting::set('ceisa_read_only', $request->boolean('ceisa_read_only') ? '1' : '0', 'ceisa', 'Mode Tarik Data Saja (Blokir Kirim ke CEISA)');

        \App\Models\SystemSetting::set('company_name', $validated['company_name'], 'company', 'Nama Resmi Perusahaan');
        \App\Models\SystemSetting::set('company_nib', $validated['company_nib'], 'company', 'Nomor Induk Berusaha');
        \App\Models\SystemSetting::set('company_npwp', $validated['company_npwp'], 'company', 'NPWP 15/16 Digit');
        \App\Models\SystemSetting::set('company_address', $validated['company_address'], 'company', 'Alamat Resmi Sesuai NIB');
        \App\Models\SystemSetting::set('company_kode_kantor', $validated['company_kode_kantor'], 'company', 'Kode Kantor Pabean Default');
        \App\Models\SystemSetting::set('company_id_perusahaan', $validated['company_id_perusahaan'], 'company', 'ID Unik Perusahaan');

        \App\Models\SystemSetting::loadIntoConfig();
        $this->authService->clearToken();

        $modeLabel = $validated['ceisa_mode'] === 'production' ? 'LIVE PRODUCTION (Gateway DJBC Asli)' : 'SANDBOX / SIMULASI';

        return back()->with('success', "Konfigurasi Gateway API CEISA 4.0 berhasil disimpan! Mode aktif: {$modeLabel}.");
    }

    /**
     * Uji Langsung Pos Tarif & Lartas via CEISA 4.0 & Database
     */
    public function testHsCode(Request $request)
    {
        $validated = $request->validate([
            'test_hs' => 'required|string',
        ]);

        $tariff = $this->hsCodeService->getTariffAndLartas($validated['test_hs']);

        return back()->with('hs_result', $tariff);
    }

    public function storeReference(Request $request)
    {
        $validated = $request->validate([
            'category' => 'required|string|max:40',
            'code' => 'required|string|max:20',
            'name' => 'required|string|max:255',
            'version' => 'nullable|string|max:30',
        ]);

        $cat = strtolower(trim($validated['category']));
        $code = strtoupper(trim($validated['code']));

        if (\App\Models\CeisaReference::where('category', $cat)->where('code', $code)->exists()) {
            $msg = "Referensi [{$cat}] dengan kode [{$code}] sudah terdaftar.";
            return $request->wantsJson() ? response()->json(['message' => $msg], 422) : back()->with('error', $msg);
        }

        $ref = \App\Models\CeisaReference::create([
            'category' => $cat,
            'code' => $code,
            'name' => trim($validated['name']),
            'version' => $validated['version'] ?? 'CUSTOM_USER',
            'source' => 'MANUAL_ADMIN',
            'is_active' => true,
        ]);

        \App\Models\AuditLog::record('CREATE_CEISA_REF', 'CeisaReference', $ref->id, null, $ref->only(['category', 'code', 'name']));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $ref]);
        }

        return back()->with('success', "Referensi CEISA [{$ref->category}: {$ref->code}] berhasil ditambahkan.");
    }

    public function updateReference(Request $request, string $id)
    {
        $ref = \App\Models\CeisaReference::findOrFail($id);
        $validated = $request->validate([
            'category' => 'required|string|max:40',
            'code' => 'required|string|max:20',
            'name' => 'required|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        $old = $ref->only(['category', 'code', 'name', 'is_active']);
        $ref->update([
            'category' => strtolower(trim($validated['category'])),
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'is_active' => (bool) ($validated['is_active'] ?? $ref->is_active),
        ]);

        \App\Models\AuditLog::record('UPDATE_CEISA_REF', 'CeisaReference', $ref->id, $old, $ref->only(['category', 'code', 'name', 'is_active']));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $ref->fresh()]);
        }

        return back()->with('success', "Referensi CEISA [{$ref->code}] berhasil diperbarui.");
    }

    public function toggleReference(string $id)
    {
        $ref = \App\Models\CeisaReference::findOrFail($id);
        $ref->update(['is_active' => !$ref->is_active]);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'is_active' => $ref->is_active]);
        }

        return back()->with('success', "Status referensi [{$ref->code}] diubah.");
    }

    public function destroyReference(string $id)
    {
        $ref = \App\Models\CeisaReference::findOrFail($id);
        $ref->delete();
        \App\Models\AuditLog::record('SOFT_DELETE_CEISA_REF', 'CeisaReference', $ref->id, ['category' => $ref->category, 'code' => $ref->code], ['status' => 'SOFT_DELETED']);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Referensi CEISA dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Referensi [{$ref->category}: {$ref->code}] dipindahkan ke Recycle Bin.");
    }

    private function isUsableSecret(?string $value): bool
    {
        if ($value === null) {
            return false;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return false;
        }
        return preg_match('/^[•*\s]+$/u', $trimmed) !== 1;
    }
}
