<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShipmentPic;
use App\Models\User;
use App\Services\Shipment\ShipmentWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;

class ProjectTrackingController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.view|traffic.view|do.view|dashboard.view|setting.view|setting.manage', only: ['index', 'show']),
            new Middleware('permission:document.edit|document.approve|traffic.manage|do.manage|workflow.rollback_stage', only: ['assignAutoPic', 'autoAssignAll']),
            new Middleware('permission:document.edit|traffic.manage|do.manage|workflow.rollback_stage|setting.manage', only: ['updateStageSla', 'storePrerequisite', 'updatePrerequisite', 'destroyPrerequisite']),
            new Middleware('permission:document.edit|traffic.manage|do.manage|workflow.rollback_stage', except: ['index', 'show', 'assignAutoPic', 'autoAssignAll', 'updateStageSla', 'storePrerequisite', 'updatePrerequisite', 'destroyPrerequisite']),
        ];
    }
    protected ShipmentWorkflowService $workflowService;

    public function __construct(ShipmentWorkflowService $workflowService)
    {
        $this->workflowService = $workflowService;
    }

    /**
     * Cockpit Tracking Project Terpadu (Matriks 11 Pos & Beban Kerja Tim)
     * Hak Akses: document.view | traffic.view | do.view | finance.view
     */
    public function index(Request $request)
    {
        $filter = $request->query('filter', 'all'); // 'all' atau 'me'
        $direction = $request->query('direction', 'all'); // 'all' | 'IMPORT' | 'EXPORT'
        $mode = $request->query('mode', 'tracking_dok'); // 'tracking_dok' | 'matrix'
        $search = $request->query('search');
        $authId = auth()->id();

        $query = Shipment::with([
            'client',
            'shippingVendor',
            'ceisaDocument',
            'documents',
            'inspectionPhotos',
            'pics.user.employee',
            'pics.backup.employee'
        ])->whereNull('closed_at');

        if ($direction === 'IMPORT') {
            $query->where('jenis_layanan', '!=', 'EKSPORT_BC30');
        } elseif ($direction === 'EXPORT') {
            $query->where('jenis_layanan', 'EKSPORT_BC30');
        }

        // Filter Tanggal Operasional (Sesuai MoM Poin 10)
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('project_no', 'like', "%{$search}%")
                  ->orWhere('nomor_bl_awb', 'like', "%{$search}%")
                  ->orWhere('spjm_ticket', 'like', "%{$search}%")
                  ->orWhere('nomor_kontainer', 'like', "%{$search}%")
                  ->orWhereHas('client', fn($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        $allActiveShipments = $query->latest()->get();

        // Filter Prioritas Kerja (Low, Medium, High, Urgent) - Sesuai MoM Poin 10
        if ($request->filled('priority')) {
            $pri = strtoupper($request->priority);
            $allActiveShipments = $allActiveShipments->filter(fn($s) => $s->priority_level === $pri);
        }

        // Filter Overdue Indicator (Sesuai MoM Poin 10)
        if ($request->filled('overdue') && $request->overdue == '1') {
            $allActiveShipments = $allActiveShipments->filter(fn($s) => $s->is_overdue);
        }

        // Filter 'me' (Tugas Saya)
        $shipments = $allActiveShipments;
        if ($filter === 'me') {
            $shipments = $allActiveShipments->filter(function ($s) use ($authId) {
                $currentStageMeta = $s->current_stage_meta;
                $currentKey = $currentStageMeta['key'] ?? 'doc';
                $pic = $s->pics->firstWhere('process_code', $currentKey);
                return $pic && ($pic->user_id === $authId || $pic->backup_id === $authId);
            });
        }

        // Perhitungan Executive KPI
        $stages = ($direction === 'EXPORT') ? Shipment::STAGES_PIPELINE_EXPORT : Shipment::STAGES_PIPELINE;
        $totalActive = $allActiveShipments->count();
        $lateCount = $allActiveShipments->filter(fn($s) => $s->sla_status === 'late')->count();
        
        $incompletePicCount = $allActiveShipments->filter(function ($s) use ($stages) {
            $assignedKeys = $s->pics->pluck('process_code')->toArray();
            foreach ($stages as $stg) {
                if (!in_array($stg['key'], $assignedKeys)) {
                    return true;
                }
            }
            return false;
        })->count();

        $myTasksCount = $allActiveShipments->filter(function ($s) use ($authId) {
            $currentStageMeta = $s->current_stage_meta;
            $currentKey = $currentStageMeta['key'] ?? 'doc';
            $pic = $s->pics->firstWhere('process_code', $currentKey);
            return $pic && ($pic->user_id === $authId || $pic->backup_id === $authId);
        })->count();

        $kpis = [
            'total_active' => $totalActive,
            'late_count' => $lateCount,
            'incomplete_pic_count' => $incompletePicCount,
            'my_tasks_count' => $myTasksCount,
        ];

        // Matriks Beban Kerja Tim per Karyawan (Workload Matrix)
        $todayStr = now()->toDateString();
        $leaveEmployeeIds = \App\Models\LeaveRequest::where('status', 'APPROVED')
            ->whereDate('from_date', '<=', $todayStr)
            ->whereDate('to_date', '>=', $todayStr)
            ->pluck('employee_id')
            ->filter()
            ->unique();

        $onLeaveUserIds = collect();
        if ($leaveEmployeeIds->isNotEmpty()) {
            $empUsers = Employee::whereIn('id', $leaveEmployeeIds)->whereNotNull('user_id')->pluck('user_id');
            $directUsers = User::whereIn('employee_id', $leaveEmployeeIds)->pluck('id');
            $onLeaveUserIds = $empUsers->merge($directUsers)->unique()->flip();
        }

        $employees = User::with(['roles', 'employee'])
            ->where('is_active', true)
            ->whereHas('roles', function ($rq) {
                $rq->whereIn('code', ['R-DOC', 'R-DOC-SPV', 'R-DO', 'R-TRF', 'R-FLD', 'R-FIN', 'R-CS']);
            })
            ->orderBy('name')
            ->get();

        $workloads = $employees->map(function ($emp) use ($allActiveShipments, $onLeaveUserIds) {
            $currentActiveCount = 0;
            $upcomingCount = 0;
            $handledProjects = collect();
            $assignedShipments = collect();

            foreach ($allActiveShipments as $s) {
                $currKey = $s->current_stage_meta['key'] ?? 'doc';
                $sPics = $s->pics;

                // Tahap sedang aktif ditangani karyawan ini
                $activePic = $sPics->firstWhere('process_code', $currKey);
                if ($activePic && ($activePic->user_id === $emp->id || $activePic->backup_id === $emp->id)) {
                    $currentActiveCount++;
                    $handledProjects->push($s->project_no);
                    $assignedShipments->put($s->id, $s);
                }

                // Tahap mendatang ditugaskan ke karyawan ini
                foreach ($sPics as $sp) {
                    if ($sp->user_id === $emp->id || $sp->backup_id === $emp->id) {
                        $assignedShipments->put($s->id, $s);
                        if ($sp->process_code !== $currKey) {
                            $upcomingCount++;
                            $handledProjects->push($s->project_no);
                        }
                    }
                }
            }

            $assignedCount = $assignedShipments->count();
            $slaRate = $assignedCount > 0
                ? round(($assignedShipments->filter(fn ($s) => $s->sla_status !== 'late')->count() / $assignedCount) * 100, 1)
                : 100.0;

            $primaryRole = $emp->roles->first()?->name ?? 'Staf Operasional';

            return [
                'user' => $emp,
                'role_name' => $primaryRole,
                'current_active' => $currentActiveCount,
                'upcoming' => $upcomingCount,
                'total_stages' => $currentActiveCount + $upcomingCount,
                'projects' => $handledProjects->unique()->values(),
                'on_leave' => $onLeaveUserIds->has($emp->id),
                'sla_rate' => $slaRate,
            ];
        });

        $shippingVendors = \App\Models\ShippingVendor::where('is_active', true)->orderBy('name')->get();

        \App\Models\ShipmentStageSla::ensureDefaultSlas();
        $slaServiceType = ($direction === 'EXPORT') ? 'EXPORT' : 'IMPORT';
        $slaConfigs = \App\Models\ShipmentStageSla::where('service_type', $slaServiceType)->get()->keyBy('process_key');

        // Rekap Pencapaian SLA per 11 Pos (berapa proyek di pos tsb, tepat waktu vs warning/late)
        $stageSlaReport = collect($stages)->map(function ($stg, $idx) use ($allActiveShipments, $slaConfigs) {
            $cfg = $slaConfigs->get($stg['key']);
            $targetH = $cfg ? (int) $cfg->target_hours : (int) ($stg['sla_hours'] ?? 8);
            $inStage = $allActiveShipments->filter(fn ($s) => $s->stage_index === $idx);
            $late = $inStage->filter(fn ($s) => $s->sla_status === 'late')->count();
            $warn = $inStage->filter(fn ($s) => $s->sla_status === 'warn')->count();
            $onTime = max(0, $inStage->count() - $late);

            return [
                'key' => $stg['key'],
                'title' => $stg['title'],
                'target_hours' => $targetH,
                'warning_pct' => $cfg ? (int) $cfg->warning_pct : 80,
                'is_active' => $cfg ? (bool) $cfg->is_active : true,
                'active_count' => $inStage->count(),
                'on_time_count' => $onTime,
                'warn_count' => $warn,
                'late_count' => $late,
            ];
        })->values();

        $stagePrerequisites = \App\Models\StagePrerequisite::orderBy('stage_number')->get();

        return view('core.tracking_index', compact(
            'shipments',
            'stages',
            'kpis',
            'workloads',
            'filter',
            'direction',
            'mode',
            'search',
            'shippingVendors',
            'slaConfigs',
            'slaServiceType',
            'stageSlaReport',
            'stagePrerequisites'
        ));
    }

    /**
     * Simpan Konfigurasi SLA 11 POS Tracking
     */
    public function updateStageSla(Request $request)
    {
        Gate::authorize('document.edit');

        $validated = $request->validate([
            'service_type' => 'required|in:IMPORT,EXPORT',
            'slas' => 'required|array',
            'slas.*.target_hours' => 'required|integer|min:1|max:720',
            'slas.*.warning_pct' => 'nullable|integer|min:10|max:99',
            'slas.*.is_active' => 'nullable|boolean',
        ]);

        \App\Models\ShipmentStageSla::ensureDefaultSlas();
        foreach ($validated['slas'] as $key => $row) {
            \App\Models\ShipmentStageSla::updateOrCreate(
                ['process_key' => $key, 'service_type' => $validated['service_type']],
                [
                    'title' => (string) ($row['title'] ?? strtoupper($key)),
                    'target_hours' => (int) $row['target_hours'],
                    'warning_pct' => (int) ($row['warning_pct'] ?? 80),
                    'is_active' => !empty($row['is_active']),
                ]
            );
        }
        \App\Models\ShipmentStageSla::flushCache();

        return back()->with('success', "Konfigurasi SLA 11 POS ({$validated['service_type']}) berhasil diperbarui.");
    }

    /**
     * Otomatis Tugaskan PIC Beban Terendah untuk 1 Proyek
     */
    public function assignAutoPic(string $id)
    {
        $shipment = Shipment::findOrFail($id);
        $assignments = $this->workflowService->autoAssignPics($shipment);

        // Catat Audit Event
        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'AUTO_ASSIGN',
            'to_status' => $shipment->status_tahap ?? 'ASSIGNED',
            'actor_id' => auth()->id(),
            'note' => 'Penugasan PIC 11 pos otomatis (beban kerja terendah).',
            'created_at' => now(),
        ]);

        return back()->with('success', "Penugasan PIC 11 pos berhasil diperbarui secara otomatis untuk project {$shipment->project_no}.");
    }

    /**
     * Otomatis Tugaskan PIC untuk SEMUA Proyek yang Belum Lengkap
     */
    public function autoAssignAll()
    {
        $stages = Shipment::STAGES_PIPELINE;
        $updatedCount = 0;

        Shipment::with('pics')
            ->whereNull('closed_at')
            ->orderBy('id')
            ->chunk(100, function ($activeShipments) use ($stages, &$updatedCount) {
                foreach ($activeShipments as $s) {
                    $assignedKeys = $s->pics->pluck('process_code')->toArray();
                    $needsAssign = false;
                    foreach ($stages as $stg) {
                        if (!in_array($stg['key'], $assignedKeys)) {
                            $needsAssign = true;
                            break;
                        }
                    }

                    if ($needsAssign) {
                        $this->workflowService->autoAssignPics($s);
                        $updatedCount++;
                    }
                }
            });

        return back()->with('success', "Berhasil menugaskan PIC secara otomatis untuk {$updatedCount} project aktif.");
    }

    /**
     * Tetapkan / Ubah PIC Pos Tertentu
     */
    public function setPic(string $id, Request $request)
    {
        $request->validate([
            'process_code' => 'required|string',
            'user_id' => 'required|uuid|exists:users,id',
            'backup_id' => 'nullable|uuid|exists:users,id|different:user_id',
        ]);

        $shipment = Shipment::findOrFail($id);

        $pic = ShipmentPic::updateOrCreate(
            [
                'shipment_id' => $shipment->id,
                'process_code' => $request->process_code,
            ],
            [
                'user_id' => $request->user_id,
                'backup_id' => $request->backup_id ?: null,
            ]
        );

        $assignedUser = User::find($request->user_id);

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => $request->process_code,
            'to_status' => 'PIC_ASSIGNED',
            'actor_id' => auth()->id(),
            'note' => "PIC tahap {$request->process_code} ditetapkan: {$assignedUser->name}.",
            'created_at' => now(),
        ]);

        return back()->with('success', "PIC tahap {$request->process_code} berhasil diperbarui.");
    }

    /**
     * Lepas Penugasan PIC Pos Tertentu
     */
    public function removePic(string $id, Request $request)
    {
        $request->validate([
            'process_code' => 'required|string',
        ]);

        $shipment = Shipment::findOrFail($id);
        ShipmentPic::where('shipment_id', $shipment->id)
            ->where('process_code', $request->process_code)
            ->delete();

        return back()->with('success', "Penugasan PIC untuk tahap {$request->process_code} berhasil dilepas.");
    }

    /**
     * Staf Mengambil Alih Penugasan PIC (Take Over PIC)
     */
    public function takeOverPic(string $id, Request $request)
    {
        $request->validate([
            'process_code' => 'required|string',
        ]);

        $shipment = Shipment::findOrFail($id);
        $user = auth()->user();

        $this->workflowService->takeOverPic($shipment, $request->process_code, $user->id);

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => $request->process_code,
            'to_status' => 'PIC_TAKEN_OVER',
            'actor_id' => $user->id,
            'note' => "Staf {$user->name} mengambil alih PIC tahap {$request->process_code}.",
            'created_at' => now(),
        ]);

        return back()->with('success', "Anda berhasil mengambil alih tugas PIC tahap {$request->process_code}.");
    }

    /**
     * Inline Quick Update untuk kolom Tracking Dok (Excel View):
     * - Toggle status SPJM / SPPB / NPD / DNP / NHI / Rekap Fisik
     * - Update inline ODOO No, Trucking Vendor, SPJM/SPPB No & Tgl, Catatan
     */
    public function quickUpdateTrackingDok(string $id, Request $request)
    {
        $shipment = Shipment::findOrFail($id);

        $validated = $request->validate([
            'action' => 'nullable|in:toggle_flag,update_fields',
            'field' => 'nullable|string|in:spjm,sppb,npe,ppb,pkbe,npd,dnp,nhi,odoo_synced,rekap_fisik',
            'customs_channel' => 'nullable|in:HIJAU,KUNING,MERAH',
            'spjm_ticket' => 'nullable|string|max:100',
            'spjm_received_at' => 'nullable|date',
            'inspection_scheduled_at' => 'nullable|date',
            'old_seal_number' => 'nullable|string|max:100',
            'new_seal_number' => 'nullable|string|max:100',
            'trucking_vendor_name' => 'nullable|string|max:150',
            'tps_location' => 'nullable|string|max:150',
            'delivery_date' => 'nullable|date',
            'odoo_synced' => 'nullable|boolean',
            'physical_doc_archived' => 'nullable|boolean',
        ]);

        if (($validated['action'] ?? null) === 'toggle_flag' && !empty($validated['field'])) {
            $flag = $validated['field'];
            $isExport = $shipment->is_export;

            if ($flag === 'spjm' || $flag === 'ppb') {
                $newVal = !$shipment->spjm_received;
                $updateData = [
                    'spjm_received' => $newVal,
                    'customs_channel' => $newVal ? 'MERAH' : $shipment->customs_channel,
                    'spjm_received_at' => $newVal ? ($shipment->spjm_received_at ?? now()) : null,
                ];
                if ($newVal && $shipment->stage_index < 6) {
                    $updateData['status_tahap'] = 'TRAFFIC_HOLD';
                }
                $shipment->update($updateData);

            } elseif ($flag === 'sppb' || $flag === 'npe') {
                $newVal = !$shipment->sppb_received;
                $updateData = [
                    'sppb_received' => $newVal,
                ];

                if ($newVal) {
                    // Majukan state mesin ke Pos 7 (SPPB & Gate Out / NPE)
                    $updateData['status_tahap'] = 'TRAFFIC_SPPB';
                    if ($shipment->ceisaDocument) {
                        $targetStatus = $isExport ? 'NPE' : 'SPPB';
                        $shipment->ceisaDocument->update([
                            'status' => $targetStatus,
                            'nomor_sppb_npe' => $shipment->ceisaDocument->nomor_sppb_npe ?: ($isExport ? 'NPE-' . date('Ymd') . '-001' : 'SPPB-' . date('Ymd') . '-001'),
                            'tanggal_sppb_npe' => $shipment->ceisaDocument->tanggal_sppb_npe ?: now(),
                        ]);
                    }
                } else {
                    // Rollback ke Pos 5 jika dicentang batal
                    if ($shipment->status_tahap === 'TRAFFIC_SPPB') {
                        $updateData['status_tahap'] = 'ARRIVED';
                    }
                }
                $shipment->update($updateData);

            } elseif ($flag === 'pkbe') {
                $steps = $shipment->customs_hold_steps ?? [];
                $steps['pkbe'] = !($steps['pkbe'] ?? false);
                $shipment->update(['customs_hold_steps' => $steps]);

            } elseif ($flag === 'npd') {
                $shipment->update(['npd_received' => !$shipment->npd_received]);
            } elseif ($flag === 'dnp') {
                $shipment->update(['dnp_received' => !$shipment->dnp_received]);
            } elseif ($flag === 'nhi') {
                $shipment->update(['nhi_received' => !$shipment->nhi_received]);
            } elseif ($flag === 'odoo_synced') {
                $shipment->update(['odoo_synced' => !$shipment->odoo_synced]);
            } elseif ($flag === 'rekap_fisik') {
                $shipment->update(['physical_doc_archived' => !$shipment->physical_doc_archived]);
            }
        } else {
            $updatable = collect($validated)->only([
                'customs_channel', 'spjm_ticket', 'spjm_received_at', 'inspection_scheduled_at',
                'old_seal_number', 'new_seal_number', 'trucking_vendor_name', 'tps_location',
                'delivery_date',
            ])->toArray();

            if ($request->has('odoo_synced')) {
                $updatable['odoo_synced'] = $request->boolean('odoo_synced');
            }
            if ($request->has('physical_doc_archived')) {
                $updatable['physical_doc_archived'] = $request->boolean('physical_doc_archived');
            }
            if (!empty($updatable['spjm_received_at']) || !empty($updatable['spjm_ticket'])) {
                $updatable['spjm_received'] = true;
                $updatable['customs_channel'] = $updatable['customs_channel'] ?? 'MERAH';
                if ($shipment->stage_index < 6) {
                    $updatable['status_tahap'] = 'TRAFFIC_HOLD';
                }
            }

            // Jika tanggal delivery diisi, sinkronkan tahapan ke Pos 9 (POD & Closing)
            if (!empty($updatable['delivery_date']) && $shipment->stage_index < 9) {
                $updatable['status_tahap'] = 'DELIVERY';
            }

            $shipment->update($updatable);
        }

        $fresh = $shipment->fresh();
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'shipment_id' => $fresh->id,
                'customs_responses' => $fresh->customs_responses,
                'customs_channel' => $fresh->customs_channel,
                'odoo_synced' => (bool) $fresh->odoo_synced,
                'physical_doc_archived' => (bool) $fresh->physical_doc_archived,
            ]);
        }

        return back()->with('success', "Tracking Dok {$shipment->project_no} berhasil diperbarui.");
    }

    public function storePrerequisite(Request $request)
    {
        Gate::authorize('document.edit');

        $validated = $request->validate([
            'stage_code' => 'required|string|max:50|unique:stage_prerequisites,stage_code',
            'stage_name' => 'required|string|max:100',
            'stage_number' => 'required|integer|min:1|max:50',
            'required_fields_csv' => 'nullable|string',
            'required_documents_csv' => 'nullable|string',
            'is_approval_required' => 'nullable|boolean',
            'approver_role' => 'nullable|string|max:50',
        ]);

        $fields = array_values(array_filter(array_map('trim', explode(',', (string) ($validated['required_fields_csv'] ?? '')))));
        $docs = array_values(array_filter(array_map('trim', explode(',', (string) ($validated['required_documents_csv'] ?? '')))));

        $pre = \App\Models\StagePrerequisite::create([
            'stage_code' => strtoupper(trim($validated['stage_code'])),
            'stage_name' => trim($validated['stage_name']),
            'stage_number' => (int) $validated['stage_number'],
            'required_fields' => $fields,
            'required_documents' => $docs,
            'is_approval_required' => (bool) ($validated['is_approval_required'] ?? false),
            'approver_role' => $validated['approver_role'] ?? null,
            'is_active' => true,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $pre]);
        }

        return back()->with('success', "Prasyarat Pos [{$pre->stage_code}] berhasil ditambahkan.");
    }

    public function updatePrerequisite(Request $request, string $id)
    {
        Gate::authorize('document.edit');

        $pre = \App\Models\StagePrerequisite::findOrFail($id);
        $validated = $request->validate([
            'stage_name' => 'required|string|max:100',
            'stage_number' => 'required|integer|min:1|max:50',
            'required_fields_csv' => 'nullable|string',
            'required_documents_csv' => 'nullable|string',
            'is_approval_required' => 'nullable|boolean',
            'approver_role' => 'nullable|string|max:50',
            'is_active' => 'nullable|boolean',
        ]);

        $fields = array_values(array_filter(array_map('trim', explode(',', (string) ($validated['required_fields_csv'] ?? '')))));
        $docs = array_values(array_filter(array_map('trim', explode(',', (string) ($validated['required_documents_csv'] ?? '')))));

        $pre->update([
            'stage_name' => trim($validated['stage_name']),
            'stage_number' => (int) $validated['stage_number'],
            'required_fields' => $fields,
            'required_documents' => $docs,
            'is_approval_required' => (bool) ($validated['is_approval_required'] ?? false),
            'approver_role' => $validated['approver_role'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? $pre->is_active),
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $pre->fresh()]);
        }

        return back()->with('success', "Prasyarat Pos [{$pre->stage_code}] berhasil diperbarui.");
    }

    public function destroyPrerequisite(string $id)
    {
        Gate::authorize('document.edit');

        $pre = \App\Models\StagePrerequisite::findOrFail($id);
        $pre->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Prasyarat Pos dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Prasyarat Pos [{$pre->stage_code}] dipindahkan ke Recycle Bin.");
    }
}
