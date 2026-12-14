<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientWarehouse;
use App\Models\CrmContact;
use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\CrmTemplate;
use App\Models\SocialMediaAccount;
use App\Models\SocialMediaInteraction;
use App\Models\SocialMediaPost;
use App\Models\WhatsappBroadcastCampaign;
use App\Models\WhatsappBroadcastRecipient;
use App\Models\WhatsappSetting;
use App\Services\Security\CsvSanitizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CrmController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:crm.view|crm.client.create|crm.client.edit|document.view|document.create|document.edit', only: ['showClient', 'downloadClientLegal']),
            new Middleware('permission:crm.view|crm.client.create|crm.client.edit', only: ['index']),
            new Middleware('permission:crm.client.export|crm.view', only: ['exportClients']),
            new Middleware('permission:crm.client.create|crm.manage|document.create|document.edit', only: ['storeClient', 'uploadClientLegal', 'storeContact', 'storeWarehouse']),
            new Middleware('permission:crm.client.edit|crm.manage', only: ['updateClient', 'toggleClientStatus', 'updateContact', 'updateWarehouse']),
            new Middleware('permission:crm.client.delete|crm.manage', only: ['destroyClient', 'destroyContact', 'destroyWarehouse']),
        ];
    }

    /**
     * Unified Single-System CRM Dashboard:
     * Pipeline, WhatsApp Meta WABA (Gateway, Broadcast, Templates, Chat), & Social Media (LinkedIn, IG, FB, TikTok).
     */
    public function index(Request $request)
    {
        $currentTab = $request->query('tab', 'pipeline');

        // 1. Pipeline & Clients Data (dengan search, type/status filter, & CLV metrics)
        $clientsQuery = Client::withCount(['shipments', 'quotations', 'invoices'])
            ->withSum(['invoices as clv_idr' => fn ($q) => $q->where('status', '!=', 'VOID')], 'total_tagihan_idr')
            ->withSum(['deposits as saldo_deposit_aktif_sum' => fn ($q) => $q->where('status', 'CONFIRMED')], 'saldo_sisa');

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $clientsQuery->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('code', 'like', "%{$s}%")
                    ->orWhere('npwp', 'like', "%{$s}%")
                    ->orWhere('nib', 'like', "%{$s}%")
                    ->orWhere('pic_name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('city', 'like', "%{$s}%");
            });
        }
        if ($request->filled('client_status')) {
            $clientsQuery->where('is_active', $request->client_status === 'active');
        }
        if ($request->filled('client_type')) {
            $clientsQuery->where('client_type', $request->client_type);
        }

        $clients = $clientsQuery->latest()->paginate(10, ['*'], 'clients_page')->withQueryString();
        $clientStatsAgg = Client::selectRaw("
            COUNT(*) as total_clients,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_clients
        ")->first();
        $clientStats = [
            'total' => (int) ($clientStatsAgg->total_clients ?? 0),
            'active' => (int) ($clientStatsAgg->active_clients ?? 0),
        ];
        $recentShipments = CeisaDocument::select('nomor_aju', 'nama_mitra_luar_negeri', 'negara_mitra_luar_negeri', 'status', 'status_description', 'created_at')
            ->latest()
            ->take(8)
            ->get();

        // 2. WhatsApp Gateway (Meta WABA Official Single-System) - Optimasi Query
        $waSetting = WhatsappSetting::current();

        $waBroadcasts = WhatsappBroadcastCampaign::withCount('recipients')->latest()->paginate(10, ['*'], 'broadcast_page');
        $waTemplates = CrmTemplate::latest()->get();
        $waConversations = CrmConversation::with(['contact.client', 'messages'])
            ->latest('last_message_at')
            ->take(30)
            ->get();

        $waAgg = WhatsappBroadcastCampaign::selectRaw('COUNT(*) as total_campaigns, COALESCE(SUM(total_sent), 0) as total_sent, COALESCE(SUM(total_recipients), 0) as total_recipients')
            ->first();
        $totalRecipients = (int) ($waAgg->total_recipients ?? 0);
        $totalSent = (int) ($waAgg->total_sent ?? 0);

        $waStats = [
            'total_campaigns' => (int) ($waAgg->total_campaigns ?? 0),
            'total_sent' => $totalSent,
            'total_recipients' => $totalRecipients,
            'success_rate' => $totalRecipients > 0 ? round(($totalSent / max(1, $totalRecipients)) * 100) : 100,
            'is_connected' => (bool) $waSetting->is_connected,
            'phone' => $waSetting->display_phone_number,
            'quality_rating' => $waSetting->quality_rating,
            'messaging_limit' => $waSetting->messaging_limit_tier,
        ];

        // 3. Multi-Channel Social Media (Official Forwarding Company Accounts) - Single-Query Post Agg
        $socialAccounts = SocialMediaAccount::withCount('posts')->get();
        $socialPosts = SocialMediaPost::with('account')->latest()->paginate(10, ['*'], 'posts_page');
        $socialInteractions = SocialMediaInteraction::with('account')->latest()->paginate(10, ['*'], 'interactions_page');

        $postAgg = SocialMediaPost::selectRaw("
            COUNT(*) as total_posts,
            SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published_posts,
            SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled_posts
        ")->first();

        $socialStats = [
            'total_followers' => (int) $socialAccounts->sum('followers_count'),
            'total_accounts' => $socialAccounts->count(),
            'total_posts' => (int) ($postAgg->total_posts ?? 0),
            'published_posts' => (int) ($postAgg->published_posts ?? 0),
            'scheduled_posts' => (int) ($postAgg->scheduled_posts ?? 0),
            'unread_interactions' => SocialMediaInteraction::where('status', 'unread')->count(),
        ];

        // 4. Enterprise CRM Pipeline & CLV Analytics
        $enterpriseCrm = app(\App\Services\Crm\EnterpriseCrmService::class);
        $pipelineAnalytics = $enterpriseCrm->getPipelineAnalytics();
        $topClientsClv = $enterpriseCrm->getTopClientsByClv(8);

        return view('crm.index', compact(
            'currentTab',
            'clients',
            'clientStats',
            'recentShipments',
            'waSetting',
            'waBroadcasts',
            'waTemplates',
            'waConversations',
            'waStats',
            'socialAccounts',
            'socialPosts',
            'socialInteractions',
            'socialStats',
            'pipelineAnalytics',
            'topClientsClv'
        ));
    }

    /**
     * Aturan validasi bersama untuk unggahan beberapa dokumen legalitas sekaligus.
     *
     * @return array<string, string>
     */
    private function legalFileValidationRules(): array
    {
        return [
            'nib_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'npwp_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'ktp_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'surat_kuasa_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'akta_sk_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'api_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'extra_legal_files' => 'nullable|array|max:15',
            'extra_legal_files.*' => 'file|mimes:pdf,jpg,jpeg,png|max:10240',
        ];
    }

    /**
     * Susun payload daftar berkas legalitas klien dari repositori aman.
     *
     * @return array<int, array{filename: string, doc_type: string, download_url: string}>
     */
    private function buildLegalFilesPayload(Client $client): array
    {
        return collect($client->legal_files_meta)
            ->map(function (array $meta) use ($client) {
                return [
                    'filename' => $meta['filename'],
                    'doc_type' => $meta['doc_type'],
                    'download_url' => route('crm.clients.legal-download', ['id' => $client->id, 'filename' => $meta['filename']]),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Daftarkan Klien / Pemilik Barang Baru (CRM Master Directory & Dokumen Proyek)
     */
    public function storeClient(Request $request)
    {
        $validated = $request->validate(array_merge([
            'name' => 'required|string|max:255',
            'npwp' => 'nullable|string|max:35',
            'nib' => 'nullable|string|max:35',
            'client_type' => 'nullable|string|in:IMPORTIR_UMUM,IMPORTIR_PRODUSEN,EKSPORTIR,IMPORTIR_EKSPORTIR,PPJK_PARTNER',
            'pic_name' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'surat_kuasa_expired_at' => 'nullable|date',
            'credit_limit_idr' => 'nullable|numeric|min:0',
            'payment_terms_days' => 'nullable|integer|min:0|max:365',
            'notes' => 'nullable|string',
        ], $this->legalFileValidationRules()));

        $nextNum = Client::withTrashed()->count() + 1;
        do {
            $code = 'CLI-' . date('Ym') . '-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            $nextNum++;
        } while (Client::withTrashed()->where('code', $code)->exists());

        $client = Client::create([
            'code' => $code,
            'name' => trim($validated['name']),
            'npwp' => $validated['npwp'] ?? null,
            'nib' => $validated['nib'] ?? null,
            'client_type' => $validated['client_type'] ?? 'IMPORTIR_UMUM',
            'pic_name' => $validated['pic_name'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'city' => $validated['city'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'surat_kuasa_expired_at' => $validated['surat_kuasa_expired_at'] ?? null,
            'credit_limit_idr' => (float) ($validated['credit_limit_idr'] ?? 0),
            'payment_terms_days' => (int) ($validated['payment_terms_days'] ?? 14),
            'notes' => $validated['notes'] ?? null,
            'is_active' => true,
        ]);

        $savedFiles = $client->storeLegalFilesFromRequest($request);
        $kycStatus = $client->refreshKycStatus();

        if (!empty($savedFiles)) {
            AuditLog::record('UPLOAD_CLIENT_LEGAL', 'Client', $client->id, null, [
                'doc_type' => 'MULTI',
                'file_names' => $savedFiles,
                'uploaded_count' => count($savedFiles),
                'kyc_status' => $kycStatus,
            ]);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => "Klien {$client->name} berhasil didaftarkan.",
                'data' => [
                    'id' => $client->id,
                    'name' => $client->name,
                    'npwp' => $client->npwp ?? '-',
                    'nib' => $client->nib ?? '-',
                    'code' => $client->code,
                    'client_type' => $client->client_type,
                    'kyc_status' => $kycStatus,
                    'uploaded_legal_count' => count($savedFiles),
                ],
            ]);
        }

        $msg = "Klien {$client->name} ({$client->code}) berhasil ditambahkan ke direktori"
            . (count($savedFiles) > 0 ? ' beserta ' . count($savedFiles) . ' berkas legalitas.' : '.');

        return back()->with('success', $msg);
    }

    /**
     * Tampilkan detail klien (JSON atau detail modal).
     */
    public function showClient(string $id)
    {
        $client = Client::with(['contacts', 'warehouses'])
            ->withCount(['shipments', 'quotations', 'invoices', 'contacts', 'warehouses'])
            ->withSum(['invoices as clv_idr' => fn ($q) => $q->where('status', '!=', 'VOID')], 'total_tagihan_idr')
            ->findOrFail($id);

        $legalFiles = $this->buildLegalFilesPayload($client);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'status' => 'success',
                'data' => array_merge($client->toArray(), [
                    'client_type_label' => $client->client_type_label,
                    'kyc_status' => $client->kyc_status,
                    'legal_completeness' => $client->legal_completeness,
                    'saldo_deposit_aktif' => $client->saldo_deposit_aktif,
                    'surat_kuasa_remaining_days' => $client->suratKuasaRemainingDays(),
                    'surat_kuasa_expired_at_input' => $client->surat_kuasa_expired_at ? $client->surat_kuasa_expired_at->format('Y-m-d') : '',
                    'legal_files' => $legalFiles,
                    'contacts' => $client->contacts,
                    'warehouses' => $client->warehouses,
                ]),
            ]);
        }

        return redirect()->route('crm.index', ['tab' => 'pipeline', 'client_id' => $id]);
    }

    /**
     * Perbarui data Master Klien.
     */
    public function updateClient(Request $request, string $id)
    {
        $client = Client::findOrFail($id);

        $validated = $request->validate(array_merge([
            'name' => 'required|string|max:255',
            'npwp' => 'nullable|string|max:35',
            'nib' => 'nullable|string|max:35',
            'client_type' => 'nullable|string|in:IMPORTIR_UMUM,IMPORTIR_PRODUSEN,EKSPORTIR,IMPORTIR_EKSPORTIR,PPJK_PARTNER',
            'pic_name' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'surat_kuasa_expired_at' => 'nullable|date',
            'credit_limit_idr' => 'nullable|numeric|min:0',
            'payment_terms_days' => 'nullable|integer|min:0|max:365',
            'notes' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ], $this->legalFileValidationRules()));

        $client->update([
            'name' => trim($validated['name']),
            'npwp' => $validated['npwp'] ?? null,
            'nib' => $validated['nib'] ?? null,
            'client_type' => $validated['client_type'] ?? ($client->client_type ?: 'IMPORTIR_UMUM'),
            'pic_name' => $validated['pic_name'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'city' => $validated['city'] ?? null,
            'latitude' => $validated['latitude'] ?? $client->latitude,
            'longitude' => $validated['longitude'] ?? $client->longitude,
            'surat_kuasa_expired_at' => $validated['surat_kuasa_expired_at'] ?? null,
            'credit_limit_idr' => array_key_exists('credit_limit_idr', $validated) ? (float) ($validated['credit_limit_idr'] ?? 0) : $client->credit_limit_idr,
            'payment_terms_days' => array_key_exists('payment_terms_days', $validated) ? (int) ($validated['payment_terms_days'] ?? 14) : $client->payment_terms_days,
            'notes' => $validated['notes'] ?? null,
            'is_active' => isset($validated['is_active']) ? (bool) $validated['is_active'] : $client->is_active,
        ]);

        $savedFiles = $client->storeLegalFilesFromRequest($request);
        $kycStatus = $client->syncDrafterLegalKpiAcrossShipments($request->user()?->id ? (string) $request->user()->id : null);

        if (!empty($savedFiles)) {
            AuditLog::record('UPLOAD_CLIENT_LEGAL', 'Client', $client->id, null, [
                'doc_type' => 'MULTI',
                'file_names' => $savedFiles,
                'uploaded_count' => count($savedFiles),
                'kyc_status' => $kycStatus,
            ]);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => "Profil Klien {$client->name} berhasil diperbarui.",
                'data' => array_merge($client->fresh()->toArray(), [
                    'kyc_status' => $kycStatus,
                    'uploaded_legal_count' => count($savedFiles),
                ]),
            ]);
        }

        $msg = "Profil Klien {$client->name} ({$client->code}) berhasil diperbarui"
            . (count($savedFiles) > 0 ? ' beserta ' . count($savedFiles) . ' berkas legalitas baru.' : '.');

        return back()->with('success', $msg);
    }

    /**
     * Toggle status aktif/nonaktif Master Klien.
     */
    public function toggleClientStatus(Request $request, string $id)
    {
        $client = Client::findOrFail($id);
        $client->is_active = !$client->is_active;
        $client->save();

        $statusStr = $client->is_active ? 'diaktifkan' : 'dinonaktifkan';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => "Status Klien {$client->name} berhasil {$statusStr}.",
                'is_active' => $client->is_active,
            ]);
        }

        return back()->with('success', "Status Klien {$client->name} berhasil {$statusStr}.");
    }

    /**
     * Unggah beberapa berkas legalitas klien sekaligus (NIB, NPWP, KTP, Surat Kuasa PPJK, Akta/SK, API, & tambahan).
     */
    public function uploadClientLegal(Request $request, string $id)
    {
        $client = Client::findOrFail($id);

        $validated = $request->validate(array_merge([
            'doc_type' => 'nullable|in:NIB,NPWP,KTP,SURAT_KUASA,AKTA_SK,API,LAINNYA',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'files' => 'nullable|array|max:15',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], $this->legalFileValidationRules()));

        if (($request->hasFile('file') || $request->hasFile('files')) && !$request->filled('doc_type')) {
            $request->merge(['doc_type' => 'LAINNYA']);
        }

        $saved = $client->storeLegalFilesFromRequest($request);
        if (empty($saved)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'file' => ['Minimal satu berkas legalitas wajib dipilih untuk diunggah.'],
            ]);
        }

        $fileName = $saved[0];
        $docTypeMeta = $validated['doc_type'] ?? (count($saved) > 1 ? 'MULTI' : 'LAINNYA');
        $kycStatus = $client->syncDrafterLegalKpiAcrossShipments($request->user()?->id ? (string) $request->user()->id : null);

        AuditLog::record('UPLOAD_CLIENT_LEGAL', 'Client', $client->id, null, [
            'doc_type' => $docTypeMeta,
            'file_name' => $fileName,
            'file_names' => $saved,
            'uploaded_count' => count($saved),
            'kyc_status' => $kycStatus,
        ]);

        $legalFiles = $this->buildLegalFilesPayload($client);
        $count = count($saved);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => "{$count} dokumen legalitas untuk klien {$client->name} berhasil diunggah.",
                'file_name' => $fileName,
                'file_names' => $saved,
                'uploaded_count' => $count,
                'kyc_status' => $kycStatus,
                'legal_completeness' => $client->legal_completeness,
                'download_url' => route('crm.clients.legal-download', ['id' => $client->id, 'filename' => $fileName]),
                'legal_files' => $legalFiles,
            ]);
        }

        return back()->with('success', "{$count} berkas legalitas untuk klien {$client->name} berhasil diunggah ke repositori aman.");
    }

    /**
     * Unduh dokumen legalitas klien secara aman dari disk private.
     */
    public function downloadClientLegal(string $id, string $filename)
    {
        $client = Client::findOrFail($id);
        $safeFileName = basename($filename);
        $relativePath = "clients/{$client->id}/{$safeFileName}";

        if (!Storage::disk('private')->exists($relativePath)) {
            abort(404, 'Berkas legalitas klien tidak ditemukan.');
        }

        return Storage::disk('private')->download($relativePath, $safeFileName);
    }

    /**
     * Ekspor Master Klien beserta Metrik CLV & Legalitas PPJK ke CSV (Streaming Chunked).
     */
    public function exportClients(Request $request)
    {
        $filename = 'master_klien_crm_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($request) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'KODE_KLIEN', 'TIPE_KLIEN', 'NAMA_PERUSAHAAN', 'NPWP', 'NIB', 'KOTA', 'PIC', 'TELEPON', 'EMAIL',
                'TOP_HARI', 'LIMIT_KREDIT_IDR', 'SURAT_KUASA_EXPIRED', 'STATUS', 'TOTAL_SHIPMENT', 'TOTAL_QUOTATION', 'CLV_IDR'
            ]);

            $query = Client::withCount(['shipments', 'quotations'])
                ->withSum(['invoices as clv_idr' => fn ($q) => $q->where('status', '!=', 'VOID')], 'total_tagihan_idr')
                ->orderBy('name');

            if ($request->filled('search')) {
                $s = trim((string) $request->search);
                $query->where(function ($q) use ($s) {
                    $q->where('name', 'like', "%{$s}%")
                        ->orWhere('code', 'like', "%{$s}%")
                        ->orWhere('npwp', 'like', "%{$s}%");
                });
            }
            if ($request->filled('client_status')) {
                $query->where('is_active', $request->client_status === 'active');
            }
            if ($request->filled('client_type')) {
                $query->where('client_type', $request->client_type);
            }

            $query->chunk(250, function ($clients) use ($handle) {
                foreach ($clients as $c) {
                    fputcsv($handle, CsvSanitizer::escapeRow([
                        $c->code,
                        $c->client_type_label,
                        $c->name,
                        $c->npwp ?? '-',
                        $c->nib ?? '-',
                        $c->city ?? '-',
                        $c->pic_name ?? '-',
                        $c->phone ?? '-',
                        $c->email ?? '-',
                        $c->payment_terms_days ?? 14,
                        number_format((float) ($c->credit_limit_idr ?? 0), 2, '.', ''),
                        $c->surat_kuasa_expired_at ? $c->surat_kuasa_expired_at->format('Y-m-d') : '-',
                        $c->is_active ? 'AKTIF' : 'NONAKTIF',
                        $c->shipments_count ?? 0,
                        $c->quotations_count ?? 0,
                        number_format((float) ($c->clv_idr ?? 0), 2, '.', ''),
                    ]));
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Soft Delete Master Klien dengan proteksi relasi aktif.
     */
    public function destroyClient(Request $request, string $id)
    {
        $client = Client::findOrFail($id);

        $activeShipments = $client->shipments()->whereNull('closed_at')->count();
        $unpaidInvoices = $client->invoices()->whereNotIn('status', ['PAID', 'VOID'])->count();
        if ($activeShipments > 0 || $unpaidInvoices > 0) {
            $err = "Klien [{$client->name}] tidak dapat dihapus karena masih memiliki {$activeShipments} shipment aktif dan {$unpaidInvoices} invoice belum lunas. Gunakan status Nonaktif jika ingin menghentikan transaksi baru.";
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['status' => 'error', 'message' => $err], 422);
            }
            return back()->with('error', $err);
        }

        $reason = trim((string) $request->input('reason', ''));
        DB::transaction(function () use ($client, $reason) {
            $client->delete();
            AuditLog::record(
                'SOFT_DELETE_CLIENT',
                'Client',
                $client->id,
                ['name' => $client->name, 'code' => $client->code],
                ['reason' => $reason !== '' ? $reason : 'Soft delete master klien']
            );
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => "Klien {$client->name} dipindahkan ke Recycle Bin."]);
        }

        return back()->with('success', "Klien {$client->name} berhasil dipindahkan ke Recycle Bin.");
    }

    /**
     * Tambah PIC Kontak Klien (crm_contacts).
     */
    public function storeContact(Request $request, string $clientId)
    {
        $client = Client::findOrFail($clientId);
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:150',
            'position' => 'nullable|string|max:100',
            'handle' => 'nullable|string|max:80',
            'is_primary' => 'nullable|boolean',
            'opt_in' => 'nullable|boolean',
        ]);

        $contact = DB::transaction(function () use ($client, $validated) {
            $isPrimary = (bool) ($validated['is_primary'] ?? false);
            if ($isPrimary) {
                CrmContact::where('client_id', $client->id)->update(['is_primary' => false]);
            }

            return CrmContact::create([
                'client_id' => $client->id,
                'name' => trim($validated['name']),
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'position' => $validated['position'] ?? null,
                'handle' => $validated['handle'] ?? null,
                'is_primary' => $isPrimary,
                'opt_in' => (bool) ($validated['opt_in'] ?? true),
                'is_active' => true,
            ]);
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Kontak PIC berhasil ditambahkan.', 'data' => $contact]);
        }

        return back()->with('success', "Kontak PIC {$contact->name} berhasil ditambahkan.");
    }

    /**
     * Perbarui PIC Kontak Klien.
     */
    public function updateContact(Request $request, string $contactId)
    {
        $contact = CrmContact::findOrFail($contactId);
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:150',
            'position' => 'nullable|string|max:100',
            'handle' => 'nullable|string|max:80',
            'is_primary' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'opt_in' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($contact, $validated) {
            $isPrimary = (bool) ($validated['is_primary'] ?? false);
            if ($isPrimary && $contact->client_id) {
                CrmContact::where('client_id', $contact->client_id)->where('id', '!=', $contact->id)->update(['is_primary' => false]);
            }

            $contact->update([
                'name' => trim($validated['name']),
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'position' => $validated['position'] ?? null,
                'handle' => $validated['handle'] ?? null,
                'is_primary' => $isPrimary,
                'is_active' => (bool) ($validated['is_active'] ?? $contact->is_active),
                'opt_in' => (bool) ($validated['opt_in'] ?? $contact->opt_in),
            ]);
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Kontak PIC diperbarui.', 'data' => $contact->fresh()]);
        }

        return back()->with('success', "Kontak PIC {$contact->name} berhasil diperbarui.");
    }

    /**
     * Soft Delete PIC Kontak Klien.
     */
    public function destroyContact(Request $request, string $contactId)
    {
        $contact = CrmContact::findOrFail($contactId);
        $contact->delete();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Kontak PIC dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Kontak PIC {$contact->name} berhasil dihapus.");
    }

    /**
     * Tambah Gudang / Alamat Bongkar Klien (client_warehouses).
     */
    public function storeWarehouse(Request $request, string $clientId)
    {
        $client = Client::findOrFail($clientId);
        $validated = $request->validate([
            'code' => 'nullable|string|max:40',
            'name' => 'required|string|max:150',
            'address' => 'required|string',
            'city' => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'pic_name' => 'nullable|string|max:120',
            'pic_phone' => 'nullable|string|max:40',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'geofence_radius_m' => 'nullable|integer|min:10|max:5000',
            'is_default' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ]);

        $warehouse = DB::transaction(function () use ($client, $validated) {
            $isDefault = (bool) ($validated['is_default'] ?? false);
            if ($isDefault) {
                ClientWarehouse::where('client_id', $client->id)->update(['is_default' => false]);
            }

            return ClientWarehouse::create([
                'client_id' => $client->id,
                'code' => $validated['code'] ?? ('WH-' . strtoupper(Str::random(4))),
                'name' => trim($validated['name']),
                'address' => trim($validated['address']),
                'city' => $validated['city'] ?? null,
                'province' => $validated['province'] ?? null,
                'postal_code' => $validated['postal_code'] ?? null,
                'pic_name' => $validated['pic_name'] ?? null,
                'pic_phone' => $validated['pic_phone'] ?? null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'geofence_radius_m' => $validated['geofence_radius_m'] ?? 150,
                'is_default' => $isDefault,
                'is_active' => true,
                'notes' => $validated['notes'] ?? null,
            ]);
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Gudang klien berhasil ditambahkan.', 'data' => $warehouse]);
        }

        return back()->with('success', "Gudang {$warehouse->name} berhasil ditambahkan.");
    }

    /**
     * Perbarui Gudang / Alamat Bongkar Klien.
     */
    public function updateWarehouse(Request $request, string $warehouseId)
    {
        $warehouse = ClientWarehouse::findOrFail($warehouseId);
        $validated = $request->validate([
            'code' => 'nullable|string|max:40',
            'name' => 'required|string|max:150',
            'address' => 'required|string',
            'city' => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'pic_name' => 'nullable|string|max:120',
            'pic_phone' => 'nullable|string|max:40',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'geofence_radius_m' => 'nullable|integer|min:10|max:5000',
            'is_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(function () use ($warehouse, $validated) {
            $isDefault = (bool) ($validated['is_default'] ?? false);
            if ($isDefault) {
                ClientWarehouse::where('client_id', $warehouse->client_id)->where('id', '!=', $warehouse->id)->update(['is_default' => false]);
            }

            $warehouse->update([
                'code' => $validated['code'] ?? $warehouse->code,
                'name' => trim($validated['name']),
                'address' => trim($validated['address']),
                'city' => $validated['city'] ?? null,
                'province' => $validated['province'] ?? null,
                'postal_code' => $validated['postal_code'] ?? null,
                'pic_name' => $validated['pic_name'] ?? null,
                'pic_phone' => $validated['pic_phone'] ?? null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'geofence_radius_m' => $validated['geofence_radius_m'] ?? $warehouse->geofence_radius_m,
                'is_default' => $isDefault,
                'is_active' => (bool) ($validated['is_active'] ?? $warehouse->is_active),
                'notes' => $validated['notes'] ?? null,
            ]);
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Gudang klien diperbarui.', 'data' => $warehouse->fresh()]);
        }

        return back()->with('success', "Gudang {$warehouse->name} berhasil diperbarui.");
    }

    /**
     * Soft Delete Gudang Klien.
     */
    public function destroyWarehouse(Request $request, string $warehouseId)
    {
        $warehouse = ClientWarehouse::findOrFail($warehouseId);
        $warehouse->delete();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Gudang klien dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Gudang {$warehouse->name} berhasil dihapus.");
    }
}
