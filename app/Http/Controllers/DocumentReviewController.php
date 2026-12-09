<?php

namespace App\Http\Controllers;

use App\Models\DocumentReviewComment;
use App\Models\EmailAccount;
use App\Models\HsCode;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShipmentItem;
use App\Services\Email\EmailCenterService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class DocumentReviewController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.view', only: ['show']),
            new Middleware('permission:document.create|document.edit|document.verify|document.approve', only: [
                'storeComment',
                'resolveComment',
                'toggleChecklist',
                'createRevision',
                'sendReviewEmail',
                'importPackingListExcel',
                'markChecked',
            ]),
            new Middleware('permission:document.approve|workflow.rollback_stage', only: ['approve']),
        ];
    }

    /**
     * Build shared top-to-bottom PIB/PEB structure split Left (Sisi Kiri) & Right (Sisi Kanan)
     * for both Internal Review Workspace and Customer Portal Review Tab.
     */
    public static function buildStructuredDraft(Shipment $shipment): array
    {
        $shipment->loadMissing(['client', 'shippingVendor', 'ceisaDocument', 'items', 'documents', 'itemCustomsDocuments', 'reviewComments']);
        $ceisa = $shipment->ceisaDocument;
        $raw = is_array($ceisa?->raw_payload) ? $ceisa->raw_payload : [];
        $taxes = $shipment->estimated_taxes ?? ['kurs' => 15850, 'cif_idr' => 0, 'bea_masuk' => 0, 'ppn' => 0, 'pph' => 0, 'total_billing' => 0];
        $jlUpper = strtoupper((string) $shipment->jenis_layanan);
        $isExport = strtoupper((string) $shipment->type) === 'EXPORT' || str_contains($jlUpper, 'EXPORT') || str_contains($jlUpper, 'EKSPORT');
        $docKind = $isExport ? 'PEB' : 'PIB';

        $sections = [
            [
                'key' => 'header',
                'order' => 1,
                'title' => "1. Header Pemberitahuan ({$docKind})",
                'left_title' => 'Identitas Pengajuan',
                'left_fields' => [
                    ['label' => 'Nomor Pengajuan (AJU)', 'value' => $ceisa?->nomor_aju ?? $raw['nomorAju'] ?? 'DRAFT-' . $shipment->project_no],
                    ['label' => 'Nomor Proyek GENIE', 'value' => $shipment->project_no ?? '-'],
                    ['label' => 'Kantor Pabean', 'value' => trim(($ceisa?->kode_kantor ?? '040300') . ' - ' . ($ceisa?->nama_kantor ?? 'KPU Bea dan Cukai Priok'))],
                    ['label' => 'Jenis Dokumen', 'value' => $isExport ? 'BC 3.0 - Pemberitahuan Ekspor Barang (PEB)' : 'BC 2.0 - Pemberitahuan Impor Barang (PIB)'],
                ],
                'right_title' => 'Status & Prosedur',
                'right_fields' => [
                    ['label' => 'No. Pendaftaran / Nopen', 'value' => $ceisa?->nomor_daftar ?? ($raw['nomorDaftar'] ?? 'Belum Terdaftar')],
                    ['label' => 'Revisi Draft ke', 'value' => 'Rev-' . (int) ($shipment->doc_review_revision ?? 1)],
                    ['label' => 'Status Review', 'value' => $shipment->doc_review_status ?? 'PENDING'],
                    ['label' => 'Status CEISA', 'value' => $ceisa?->status ?? $shipment->status_tahap ?? 'DRAFT'],
                ],
            ],
            [
                'key' => 'parties',
                'order' => 2,
                'title' => '2. Para Pihak (Importir/Eksportir, Pemasok, PPJK)',
                'left_title' => ($isExport ? 'Eksportir / Pemilik Barang' : 'Importir / Pemilik Barang'),
                'left_fields' => [
                    ['label' => 'Nama Perusahaan', 'value' => $shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? '-'],
                    ['label' => 'NPWP', 'value' => $shipment->client?->npwp ?? ($raw['entitas'][0]['nomorIdentitas'] ?? '-')],
                    ['label' => 'Alamat', 'value' => $shipment->client?->alamat ?? ($raw['entitas'][0]['alamatEntitas'] ?? '-')],
                ],
                'right_title' => 'Pemasok / Pembeli & PPJK',
                'right_fields' => [
                    ['label' => $isExport ? 'Pembeli (Buyer)' : 'Pengirim / Pemasok (Shipper)', 'value' => $raw['supplier_nama'] ?? $raw['buyer_nama'] ?? ($shipment->shippingVendor?->nama_vendor ?? 'Sesuai Commercial Invoice')],
                    ['label' => 'PPJK Pelaksana', 'value' => 'PT Agung Trans Solusindo'],
                    ['label' => 'PIC Klien / Email', 'value' => trim(($shipment->client?->pic_name ?? '-') . ' (' . ($shipment->client?->email ?? '-') . ')')],
                ],
            ],
            [
                'key' => 'transport',
                'order' => 3,
                'title' => '3. Sarana Pengangkut, Manifest & Kemasan',
                'left_title' => 'Kapal, Voyage & Dokumen Angkut',
                'left_fields' => [
                    ['label' => 'Nama Kapal / Pesawat', 'value' => $shipment->nama_kapal ?? '-'],
                    ['label' => 'Voyage / Flight No', 'value' => $shipment->voyage_no ?? '-'],
                    ['label' => 'No. B/L atau AWB', 'value' => $shipment->nomor_bl_awb ?? '-'],
                    ['label' => 'Tanggal B/L / ETA', 'value' => ($shipment->tgl_bl_awb?->format('d/m/Y') ?? '-') . ' / ETA: ' . ($shipment->eta_date?->format('d/m/Y') ?? '-')],
                ],
                'right_title' => 'Pelabuhan, Kontainer & Manifest',
                'right_fields' => [
                    ['label' => 'Pelabuhan Muat -> Bongkar', 'value' => ($shipment->pelabuhan_muat ?? '-') . ' -> ' . ($shipment->pelabuhan_bongkar ?? '-')],
                    ['label' => 'No. Kontainer', 'value' => $shipment->nomor_kontainer ?? ($shipment->total_kontainer ? $shipment->total_kontainer . ' Kontainer' : '-')],
                    ['label' => 'Total Kemasan', 'value' => number_format((int) ($shipment->total_kemasan ?? 0)) . ' ' . ($shipment->jenis_kemasan ?? 'PKG')],
                    ['label' => 'TPS / Gudang Timbun', 'value' => $shipment->tps_location ?? '-'],
                ],
            ],
            [
                'key' => 'valuation',
                'order' => 4,
                'title' => '4. Nilai Pabean, Kurs & Berat Total',
                'left_title' => 'Valuta, Kurs NDBM & Nilai FOB',
                'left_fields' => [
                    ['label' => 'Kode Valuta', 'value' => $shipment->kode_valuta ?? $ceisa?->kode_valuta ?? 'USD'],
                    ['label' => 'Kurs NDBM', 'value' => 'Rp ' . number_format((float) ($shipment->ndbm_kurs ?? $taxes['kurs'] ?? 15850), 2, ',', '.')],
                    ['label' => 'Total Nilai Valuta', 'value' => number_format((float) ($shipment->total_nilai_valuta ?? $ceisa?->total_nilai ?? 0), 2, ',', '.')],
                ],
                'right_title' => 'CIF Rupiah, Bruto & Netto',
                'right_fields' => [
                    ['label' => 'Nilai CIF (IDR)', 'value' => 'Rp ' . number_format((float) ($taxes['cif_idr'] ?? $shipment->total_nilai_idr ?? 0), 0, ',', '.')],
                    ['label' => 'Berat Kotor (Bruto)', 'value' => number_format((float) ($shipment->total_bruto ?? 0), 2, ',', '.') . ' Kg'],
                    ['label' => 'Berat Bersih (Netto)', 'value' => number_format((float) ($shipment->total_netto ?? 0), 2, ',', '.') . ' Kg'],
                ],
            ],
        ];

        $commentsBySlot = [];
        foreach ($shipment->reviewComments as $c) {
            $slotKey = $c->section_key . '|' . $c->side . '|' . ($c->shipment_item_id ?? 'section');
            $commentsBySlot[$slotKey][] = $c;
        }

        $mainChecklistItems = $isExport
            ? [
                ['key' => 'kantor_jenis', 'label' => 'Kantor pabean & nomor aju PEB', 'section' => 'header', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'eksportir', 'label' => 'Eksportir (1)', 'section' => 'parties', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'ppjk', 'label' => 'PPJK ekspor (2)', 'section' => 'parties', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'pembeli', 'label' => 'Pembeli luar negeri (3)', 'section' => 'parties', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'pengangkutan', 'label' => 'Sarana pengangkut & pelabuhan (4–5)', 'section' => 'transport', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'nilai', 'label' => 'Valuta, kurs & nilai FOB (D)', 'section' => 'valuation', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'pungutan', 'label' => 'Pungutan & pernyataan (F)', 'section' => 'summary', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
            ]
            : [
                ['key' => 'kantor_jenis', 'label' => 'Kantor pabean & jenis PIB', 'section' => 'header', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'pengirim', 'label' => 'Pengirim (1)', 'section' => 'parties', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'penjual', 'label' => 'Penjual (1a)', 'section' => 'parties', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'importir', 'label' => 'Importir (2–4)', 'section' => 'parties', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'pemilik', 'label' => 'Pemilik barang (2a–4a)', 'section' => 'parties', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'ppjk', 'label' => 'PPJK (6–8)', 'section' => 'parties', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'pengangkutan', 'label' => 'Pengangkutan & pelabuhan (9–14)', 'section' => 'transport', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'dokumen_pelengkap', 'label' => 'Invoice, B/L, BC 1.1 (15–18)', 'section' => 'transport', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'fasilitas', 'label' => 'Fasilitas & persyaratan (19)', 'section' => 'transport', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'tps', 'label' => 'Tempat penimbunan (20)', 'section' => 'transport', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'nilai', 'label' => 'Valuta, NDPBM & nilai (21–26)', 'section' => 'valuation', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'kemasan_berat', 'label' => 'Peti kemas, kemasan & berat (27–30)', 'section' => 'transport', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'pungutan', 'label' => 'Pungutan (37–44)', 'section' => 'summary', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
            ];

        $itemChecklist = [];
        foreach ($shipment->items as $idx => $item) {
            $itemTitle = Str::limit(trim((string) ($item->uraian_barang ?: $item->kode_hs)), 24);
            $itemChecklist[] = [
                'key' => 'item_' . $item->id,
                'label' => 'Barang ' . ($idx + 1) . ($itemTitle !== '' ? ' - ' . $itemTitle : ''),
                'section' => 'items',
                'side' => 'right',
                'item_id' => (string) $item->id,
                'margin' => 'right',
            ];
        }

        $attachmentChecklist = [
            [
                'key' => 'lampiran',
                'label' => 'Daftar dokumen lampiran',
                'section' => 'summary',
                'side' => 'right',
                'item_id' => '',
                'margin' => 'right',
            ],
        ];

        $checklistGroups = [
            ['group' => 'HALAMAN 1 - DATA UTAMA', 'items' => $mainChecklistItems],
            ['group' => 'BARANG (' . $shipment->items->count() . ' POS)', 'items' => $itemChecklist],
            ['group' => 'LAMPIRAN', 'items' => $attachmentChecklist],
        ];

        return [
            'docKind' => $docKind,
            'isExport' => $isExport,
            'sections' => $sections,
            'taxes' => $taxes,
            'commentsBySlot' => $commentsBySlot,
            'checklistGroups' => $checklistGroups,
            'checklistState' => is_array($shipment->doc_review_checklist) ? $shipment->doc_review_checklist : [],
        ];
    }

    public function show(string $id)
    {
        $shipment = Shipment::with(['client', 'shippingVendor', 'ceisaDocument', 'items', 'documents', 'itemCustomsDocuments', 'reviewComments'])->findOrFail($id);
        $structured = self::buildStructuredDraft($shipment);

        return view('core.document_preview_review', [
            'shipment' => $shipment,
            'docKind' => $structured['docKind'],
            'sections' => $structured['sections'],
            'taxes' => $structured['taxes'],
            'commentsBySlot' => $structured['commentsBySlot'],
            'structuredDraft' => $structured,
        ]);
    }

    public function storeComment(Request $request, string $id)
    {
        $shipment = Shipment::with('ceisaDocument')->findOrFail($id);
        $validated = $request->validate([
            'section_key' => 'required|string|max:60',
            'side' => 'required|in:left,right',
            'shipment_item_id' => 'nullable|uuid|exists:shipment_items,id',
            'field_label' => 'nullable|string|max:120',
            'checklist_key' => 'nullable|string|max:80',
            'comment' => 'required|string|max:2000',
            'request_revision' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $isSpv = $user->hasRole(['R-ADM', 'R-OWN', 'R-MGR', 'R-DOC-SPV']) || $user->isSuperAdmin();
        $jlUpper = strtoupper((string) $shipment->jenis_layanan);
        $isExport = strtoupper((string) $shipment->type) === 'EXPORT' || str_contains($jlUpper, 'EXPORT') || str_contains($jlUpper, 'EKSPORT');

        $comment = DocumentReviewComment::create([
            'shipment_id' => $shipment->id,
            'ceisa_document_id' => $shipment->ceisa_document_id,
            'document_kind' => $isExport ? 'PEB' : 'PIB',
            'revision_no' => (int) ($shipment->doc_review_revision ?? 1),
            'section_key' => $validated['section_key'],
            'side' => $validated['side'],
            'shipment_item_id' => $validated['shipment_item_id'] ?? null,
            'field_label' => $validated['field_label'] ?? null,
            'author_type' => $isSpv ? 'SPV_MANAGER' : 'STAFF',
            'author_name' => $user->name,
            'user_id' => $user->id,
            'comment' => $validated['comment'],
            'status' => DocumentReviewComment::STATUS_OPEN,
        ]);

        $checklist = is_array($shipment->doc_review_checklist) ? $shipment->doc_review_checklist : [];
        if (!empty($validated['checklist_key'])) {
            $checklist[$validated['checklist_key']] = [
                'status' => 'rejected',
                'updated_by' => $user->name,
                'updated_at' => now()->toIso8601String(),
            ];
            $shipment->doc_review_checklist = $checklist;
        }

        if (!empty($validated['request_revision'])) {
            $shipment->doc_review_status = 'CHANGES_REQUESTED';
            $shipment->doc_review_approved_at = null;
        }

        if ($shipment->isDirty(['doc_review_checklist', 'doc_review_status', 'doc_review_approved_at'])) {
            $shipment->save();
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_REVIEW_COMMENT',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'PENDING',
            'actor_id' => $user->id,
            'note' => "Komentar Review ({$comment->document_kind} - {$comment->section_key}/{$comment->side}): " . $validated['comment'],
            'created_at' => now(),
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'comment' => $comment], 201);
        }

        return back()->with('success', 'Catatan review berhasil ditambahkan pada draft ' . ($comment->document_kind ?? 'dokumen') . '.');
    }

    public function resolveComment(Request $request, string $id, string $commentId)
    {
        $shipment = Shipment::findOrFail($id);
        $comment = DocumentReviewComment::where('shipment_id', $shipment->id)->findOrFail($commentId);

        $comment->update([
            'status' => DocumentReviewComment::STATUS_RESOLVED,
            'resolved_at' => now(),
            'resolved_by_name' => $request->user()?->name ?? 'Tim Dokumen',
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'comment' => $comment]);
        }

        return back()->with('success', 'Komentar review ditandai selesai (Resolved).');
    }

    public function toggleChecklist(Request $request, string $id)
    {
        $shipment = Shipment::findOrFail($id);
        $validated = $request->validate([
            'item_key' => 'required|string|max:80',
            'status' => 'required|in:approved,rejected,pending',
        ]);

        $checklist = is_array($shipment->doc_review_checklist) ? $shipment->doc_review_checklist : [];
        if ($validated['status'] === 'pending') {
            unset($checklist[$validated['item_key']]);
        } else {
            $checklist[$validated['item_key']] = [
                'status' => $validated['status'],
                'updated_by' => $request->user()?->name ?? 'Tim Dokumen',
                'updated_at' => now()->toIso8601String(),
            ];
        }

        $shipment->update(['doc_review_checklist' => $checklist]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'checklist' => $checklist,
            ]);
        }

        return back()->with('success', 'Status checklist bagian draft diperbarui.');
    }

    public function createRevision(Request $request, string $id)
    {
        $shipment = Shipment::findOrFail($id);
        $nextRevision = ((int) ($shipment->doc_review_revision ?? 1)) + 1;

        $shipment->update([
            'doc_review_revision' => $nextRevision,
            'doc_review_status' => 'PENDING',
            'doc_review_approved_by_type' => null,
            'doc_review_approved_by_name' => null,
            'doc_review_approved_at' => null,
            'doc_review_checklist' => null,
        ]);

        DocumentReviewComment::where('shipment_id', $shipment->id)
            ->where('status', DocumentReviewComment::STATUS_OPEN)
            ->update([
                'status' => DocumentReviewComment::STATUS_RESOLVED,
                'resolved_at' => now(),
                'resolved_by_name' => $request->user()?->name . " (Revisi Rev-{$nextRevision})",
            ]);

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_REVIEW_REVISION',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'PENDING',
            'actor_id' => $request->user()?->id,
            'note' => "Draft Revisi Rev-{$nextRevision}: " . trim((string) $request->input('notes', 'Draft PIB/PEB diperbarui berdasarkan catatan review.')),
            'created_at' => now(),
        ]);

        try {
            app(\App\Services\Shipment\WorkflowStepKpiService::class)->incrementRevision(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_04_CLIENT_APPROVAL',
                "Revisi Draft Rev-{$nextRevision}.",
                $request->user()?->id ? (string) $request->user()->id : null
            );
        } catch (\Throwable) {
        }

        return back()->with('success', "Revisi Draft Rev-{$nextRevision} disimpan. Riwayat komentar sebelumnya tetap terdokumentasi.");
    }

    /**
     * Step 3 Tim Dok Drafter: Tandai hasil generate draft PIB/PEB telah dicek internal.
     */
    public function markChecked(Request $request, string $id)
    {
        $shipment = Shipment::findOrFail($id);

        try {
            app(\App\Services\Shipment\WorkflowStepKpiService::class)->completeStep(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_03_CHECK_DRAFT',
                $request->user()?->id ? (string) $request->user()->id : null,
                'Hasil generate draft PIB/PEB telah dicek internal Drafter.'
            );
        } catch (\Throwable) {
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_DRAFT_CHECKED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DRAFT_REVIEW',
            'actor_id' => $request->user()?->id,
            'note' => 'Drafter menandai hasil generate draft PIB/PEB telah diperiksa (Siap kirim approval customer).',
            'created_at' => now(),
        ]);

        return back()->with('success', 'Pengecekan hasil generate draft PIB/PEB dicatat ke KPI Step 3.');
    }

    public function approve(Request $request, string $id)
    {
        $shipment = Shipment::findOrFail($id);
        $user = $request->user();

        if (
            !$user->isSuperAdmin()
            && $shipment->doc_review_sent_by_id
            && (string) $shipment->doc_review_sent_by_id === (string) $user->id
        ) {
            return back()->with('error', 'Pelanggaran Segregation of Duties (SoD): Pengirim draft review tidak diizinkan menyetujui draft PIB/PEB sendiri.');
        }

        $shipment->update([
            'doc_review_status' => 'APPROVED',
            'doc_review_approved_by_type' => 'SPV_MANAGER',
            'doc_review_approved_by_name' => $user->name,
            'doc_review_approved_at' => now(),
        ]);

        DocumentReviewComment::where('shipment_id', $shipment->id)
            ->where('status', DocumentReviewComment::STATUS_OPEN)
            ->update([
                'status' => DocumentReviewComment::STATUS_RESOLVED,
                'resolved_at' => now(),
                'resolved_by_name' => $user->name . ' (Approved)',
            ]);

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_REVIEW_APPROVED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'APPROVED',
            'actor_id' => $user->id,
            'note' => "Draft PIB/PEB disetujui SPV/Manager ({$user->name}, Rev-" . ($shipment->doc_review_revision ?? 1) . '). Siap untuk submit & penagihan.',
            'created_at' => now(),
        ]);

        try {
            app(\App\Services\Shipment\WorkflowStepKpiService::class)->completeStep(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_04_CLIENT_APPROVAL',
                (string) $user->id,
                "Disetujui SPV/Manager ({$user->name}, Rev-" . ($shipment->doc_review_revision ?? 1) . ').'
            );
        } catch (\Throwable) {
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'doc_review_status' => 'APPROVED']);
        }

        return back()->with('success', 'Draft PIB/PEB resmi disetujui oleh SPV/Manager. Kunci penagihan dan pengajuan dibuka.');
    }

    public function sendReviewEmail(Request $request, string $id, EmailCenterService $emailCenter)
    {
        $shipment = Shipment::with(['client', 'ceisaDocument'])->findOrFail($id);
        $validated = $request->validate([
            'recipient_email' => 'nullable|email|max:160',
            'cc_emails' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:1000',
        ]);

        $recipient = $validated['recipient_email'] ?? $shipment->client?->email;
        if (empty($recipient)) {
            return back()->with('error', 'Email klien belum diisi. Lengkapi di Master Client atau ketik manual email tujuan.');
        }

        $ccList = $emailCenter->normalizeEmailList($validated['cc_emails'] ?? '');

        if (empty($shipment->portal_token) || ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast())) {
            $token = Str::random(36);
            $expiresAt = now()->addDays(30);
            $shipment->update([
                'portal_token' => $token,
                'portal_expires_at' => $expiresAt,
                'portal_duration_days' => 30,
            ]);

            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('client_portal_tokens')) {
                    DB::table('client_portal_tokens')->insert([
                        'id' => (string) Str::uuid(),
                        'token_hash' => hash('sha256', $token),
                        'shipment_id' => $shipment->id,
                        'client_id' => $shipment->client_id,
                        'expires_at' => $expiresAt,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } catch (\Throwable) {
            }
        }

        $reviewLink = route('portal.track', ['token' => $shipment->portal_token]) . '#pib-review';
        $jlUpper = strtoupper((string) $shipment->jenis_layanan);
        $isExport = strtoupper((string) $shipment->type) === 'EXPORT' || str_contains($jlUpper, 'EXPORT') || str_contains($jlUpper, 'EKSPORT');
        $docKind = $isExport ? 'PEB (BC 3.0)' : 'PIB (BC 2.0)';
        $notes = trim((string) ($validated['notes'] ?? ''));

        $account = EmailAccount::where('code', 'document')->where('is_active', true)->first()
            ?? EmailAccount::where('is_active', true)->first();

        $rawAttachments = [];
        try {
            if ($shipment->ceisaDocument) {
                $pdfView = $isExport ? 'pdf.peb' : 'pdf.pib';
                $pdfBytes = \Barryvdh\DomPDF\Facade\Pdf::loadView($pdfView, compact('shipment'))->setPaper('a4')->output();
                $rawAttachments[] = [
                    'filename' => ($isExport ? 'Draft_PEB_' : 'Draft_PIB_') . ($shipment->project_no ?: 'doc') . '.pdf',
                    'content' => $pdfBytes,
                    'mime_type' => 'application/pdf',
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Draft PDF generation for review email skipped: ' . $e->getMessage());
        }

        $emailSent = false;
        $emailError = null;
        $emailStatusMsg = 'Link review dicatat ke sistem.';
        if (!$account) {
            $emailError = 'Akun email Divisi Dokumen / default belum aktif.';
            $emailStatusMsg = "Link review dibuat untuk {$recipient}, NAMUN email gagal dikirim ({$emailError}).";
        } else {
            try {
                $bodyHtml = "<p>Yth. <strong>" . e($shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? 'Customer') . "</strong>,</p>"
                    . "<p>Mohon review dan persetujuan Draft <strong>{$docKind}</strong> untuk proyek <strong>" . e($shipment->project_no) . "</strong> (Rev-" . ($shipment->doc_review_revision ?? 1) . ").</p>"
                    . (!empty($rawAttachments) ? "<p>Terlampir dokumen PDF Draft {$docKind} untuk diperiksa bersama.</p>" : '')
                    . ($notes !== '' ? "<p><strong>Catatan Tim Dokumen:</strong> " . nl2br(e($notes)) . "</p>" : '')
                    . "<p><a href=\"" . e($reviewLink) . "\" style=\"display:inline-block;padding:10px 18px;background:#0284c7;color:#fff;border-radius:8px;text-decoration:none;font-weight:bold;\">Buka Preview &amp; Beri Komentar / Approve</a></p>"
                    . "<p>Tautan langsung: <br><a href=\"" . e($reviewLink) . "\">" . e($reviewLink) . "</a></p>";

                $emailCenter->compose($request->user(), $account, [
                    'to' => [$recipient],
                    'cc' => $ccList,
                    'subject' => "[Approval Draft {$docKind}] {$shipment->project_no} - Mohon Review & Persetujuan",
                    'body_html' => $bodyHtml,
                    'shipment_id' => $shipment->id,
                    'append_signature' => true,
                    'raw_attachments' => $rawAttachments,
                ]);
                $emailSent = true;
                $emailStatusMsg = "Email undangan review" . (!empty($rawAttachments) ? ' (+ Draft PDF)' : '') . " dikirim ke {$recipient} melalui akun {$account->email_address}.";
            } catch (\Throwable $e) {
                $emailError = $e->getMessage();
                Log::warning('Send review email fallback notice: ' . $emailError);
                $emailStatusMsg = "Link review dibuat untuk {$recipient}, NAMUN email gagal dikirim ({$emailError}).";
            }
        }

        $shipment->update([
            'doc_review_sent_at' => now(),
            'doc_review_sent_by_id' => $request->user()?->id,
            'doc_review_status' => $shipment->isDocReviewApproved() ? 'APPROVED' : 'PENDING',
        ]);

        try {
            $kpi = app(\App\Services\Shipment\WorkflowStepKpiService::class);
            $actorId = $request->user()?->id ? (string) $request->user()->id : null;
            $kpi->completeStep($shipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_03_CHECK_DRAFT', $actorId, 'Draft selesai dicek sebelum dikirim ke customer.');
            $kpi->startStep(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_04_CLIENT_APPROVAL',
                $actorId,
                $emailSent ? "Link approval (+ PDF) dikirim ke {$recipient}." : "Link approval dibuat (pengiriman email tertunda/gagal).",
                \App\Models\ShipmentStepLog::STATUS_WAITING_EXTERNAL
            );
        } catch (\Throwable) {
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_REVIEW_SENT',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'PENDING',
            'actor_id' => $request->user()?->id,
            'note' => "Link Review {$docKind} " . ($emailSent ? "dikirim ke {$recipient}" : "dibuat untuk {$recipient} [EMAIL GAGAL: {$emailError}]") . ": {$reviewLink}",
            'created_at' => now(),
        ]);

        return back()->with($emailSent ? 'success' : 'warning', $emailStatusMsg . ' Link review portal: ' . $reviewLink);
    }

    /**
     * Upload Packing List Excel (.xlsx / .xls / .csv) dengan format minimal {Item, Keterangan, Qty}
     * lalu otomatis cek & cocokkan terhadap master database HS Code.
     */
    public function importPackingListExcel(Request $request, string $id)
    {
        $shipment = Shipment::with('items')->findOrFail($id);
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv,txt|max:15360',
            'replace_existing' => 'nullable|boolean',
        ]);

        $file = $request->file('excel_file');
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true);

        if (count($rows) < 2) {
            return back()->with('error', 'File Packing List Excel kosong atau tidak memiliki baris data.');
        }

        // Map header column letters case-insensitively
        $headerRow = array_shift($rows);
        $colMap = [];
        foreach ($headerRow as $colLetter => $headerVal) {
            $norm = strtolower(trim((string) $headerVal));
            $colMap[$norm] = $colLetter;
        }

        $findCol = function (array $candidates) use ($colMap) {
            foreach ($candidates as $cand) {
                if (isset($colMap[$cand])) {
                    return $colMap[$cand];
                }
            }
            foreach ($colMap as $key => $letter) {
                foreach ($candidates as $cand) {
                    if (str_contains($key, $cand)) {
                        return $letter;
                    }
                }
            }
            return null;
        };

        $itemCol = $findCol(['item', 'nama barang', 'uraian', 'komoditas', 'description']) ?? 'A';
        $ketCol = $findCol(['keterangan', 'spesifikasi', 'spek', 'remark', 'notes']) ?? 'B';
        $qtyCol = $findCol(['qty', 'jumlah', 'quantity', 'jumlah kemasan']) ?? 'C';
        $hsCol = $findCol(['hs', 'hs code', 'kode_hs', 'pos tarif']);
        $unitCol = $findCol(['satuan', 'kemasan', 'unit']);
        $weightCol = $findCol(['berat', 'netto', 'weight']);
        $valueCol = $findCol(['nilai', 'fob', 'cif', 'price', 'amount']);

        if ($request->boolean('replace_existing')) {
            $shipment->items()->delete();
        }

        $nextUrut = ((int) $shipment->items()->max('nomor_urut')) + 1;
        $hsMaster = HsCode::all();
        $imported = 0;
        $matchedHsCount = 0;

        foreach ($rows as $row) {
            $itemName = trim((string) ($row[$itemCol] ?? ''));
            $ket = trim((string) ($row[$ketCol] ?? ''));
            $qty = (int) preg_replace('/[^0-9]/', '', (string) ($row[$qtyCol] ?? '0'));

            if ($itemName === '' && $ket === '') {
                continue;
            }
            if ($qty <= 0) {
                $qty = 1;
            }

            $explicitHs = $hsCol ? trim((string) ($row[$hsCol] ?? '')) : '';
            $matchedHs = null;

            if ($explicitHs !== '') {
                $cleanExplicit = str_replace(['.', ' ', '-'], '', $explicitHs);
                $matchedHs = $hsMaster->first(fn ($h) => $h->clean_code === $cleanExplicit || str_starts_with($h->clean_code, substr($cleanExplicit, 0, 6)));
            }

            if (!$matchedHs) {
                $searchText = strtolower(trim($itemName . ' ' . $ket));
                $tokens = array_values(array_filter(preg_split('/[\s,;\/\-]+/', $searchText), fn ($w) => strlen($w) >= 3));
                $bestScore = 0;
                foreach ($hsMaster as $cand) {
                    $desc = strtolower((string) $cand->description);
                    $score = 0;
                    foreach ($tokens as $tk) {
                        if (str_contains($desc, $tk)) {
                            $score++;
                        }
                    }
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $matchedHs = $cand;
                    }
                }
            }

            if ($matchedHs) {
                $matchedHsCount++;
            }

            $uraian = $ket !== '' ? "{$itemName} - {$ket}" : $itemName;
            ShipmentItem::create([
                'shipment_id' => $shipment->id,
                'nomor_urut' => $nextUrut++,
                'kode_hs' => $matchedHs?->code ?? ($explicitHs !== '' ? $explicitHs : '9999.00.00'),
                'uraian_barang' => $uraian,
                'spesifikasi_lain' => $ket ?: null,
                'jumlah_kemasan' => $qty,
                'jenis_kemasan' => $unitCol && !empty($row[$unitCol]) ? strtoupper(trim((string) $row[$unitCol])) : ($matchedHs?->satuan ?? 'CTN'),
                'berat_netto' => $weightCol ? (float) ($row[$weightCol] ?? 0) : 0,
                'berat_bruto' => $weightCol ? (float) ($row[$weightCol] ?? 0) : 0,
                'nilai_fob' => $valueCol ? (float) ($row[$valueCol] ?? 0) : 0,
                'tarif_bm_persen' => (float) ($matchedHs?->duty_bm ?? 5),
                'tarif_ppn_persen' => (float) ($matchedHs?->duty_ppn ?? 11),
                'tarif_pph_persen' => (float) ($matchedHs?->duty_pph ?? 2.5),
                'has_lartas' => (bool) ($matchedHs?->has_lartas ?? false),
            ]);

            $imported++;
        }

        if ($imported === 0) {
            return back()->with('error', 'Tidak ada baris item yang valid ditemukan pada Packing List Excel.');
        }

        $shipment->update([
            'total_kemasan' => (int) $shipment->items()->sum('jumlah_kemasan'),
            'total_bruto' => (float) $shipment->items()->sum('berat_bruto'),
            'total_netto' => (float) $shipment->items()->sum('berat_netto'),
            'total_nilai_valuta' => (float) $shipment->items()->sum('nilai_fob'),
        ]);

        return back()->with('success', "Berhasil mengimpor {$imported} item Packing List Excel ({$matchedHsCount} cocok otomatis dengan master HS Code).");
    }
}
