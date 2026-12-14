<?php

namespace App\Http\Controllers;

use App\Models\ErpNotification;
use App\Models\Todo;
use App\Models\TodoChecklist;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Todo\DailyRoleTodoService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class TodoController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi level Controller (semua user login bisa mengakses To-Do miliknya).
     */
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
        ];
    }
    /**
     * Dashboard Kanban / List To-Do
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        try {
            app(DailyRoleTodoService::class)->syncHighEtaAlertsToTodos(now(), $user);
        } catch (\Throwable) {
        }

        $query = Todo::with(['assignee', 'creator', 'shipment.client', 'shipment.shippingVendor', 'project', 'checklists.completedBy']);

        // Filter status tab
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter pemisahan To-Do DO vs Traffic vs divisi lain agar DO & Traffic tidak tercampur
        $divisionFilter = strtoupper(trim((string) $request->get('division', '')));
        if ($divisionFilter === 'DO') {
            $query->where(function ($q) {
                $q->where('category', 'DO')
                    ->orWhere(function ($sub) {
                        $sub->where('category', 'ETA_ALERT_HIGH')
                            ->where('title', 'like', '%Tim DO%');
                    })
                    ->orWhereHas('checklists', function ($chk) {
                        $chk->where('item_text', 'like', '%Tim DO:%')
                            ->orWhere('item_text', 'like', '%Penebusan DO%')
                            ->orWhere('item_text', 'like', '%Demurrage%')
                            ->orWhere('item_text', 'like', '%[RUTIN DO]%');
                    });
            });
        } elseif ($divisionFilter === 'TRAFFIC') {
            $query->where(function ($q) {
                $q->where('category', 'TRAFFIC')
                    ->orWhere(function ($sub) {
                        $sub->where('category', 'ETA_ALERT_HIGH')
                            ->where('title', 'like', '%Tim Traffic%');
                    })
                    ->orWhereHas('checklists', function ($chk) {
                        $chk->where('item_text', 'like', '%Tim Traffic:%')
                            ->orWhere('item_text', 'like', '%Traffic Hold%')
                            ->orWhere('item_text', 'like', '%Dispatch Armada%')
                            ->orWhere('item_text', 'like', '%[RUTIN TRAFFIC]%')
                            ->orWhere('item_text', 'like', '%[RUTIN LAPANGAN]%');
                    });
            });
        } elseif (in_array($divisionFilter, ['CUSTOMS', 'FINANCE', 'OPERATIONAL'], true)) {
            $query->where('category', $divisionFilter);
        }

        // Scope filter: my tasks vs delegated by me vs all (if executive)
        $viewScope = $request->get('scope', 'my_tasks');
        if ($viewScope === 'my_tasks') {
            $query->where('assigned_to_user_id', $user->id);
        } elseif ($viewScope === 'delegated') {
            $query->where('created_by_user_id', $user->id)->where('assigned_to_user_id', '!=', $user->id);
        } elseif ($viewScope === 'all') {
            $canViewAllDivisions = $user->hasAnyPermission(['setting.manage', 'ai.approve', 'workflow.rollback_stage'])
                || ($user->hasPermission('dashboard.financial') && $user->hasPermission('document.view'));
            if (!$canViewAllDivisions) {
                $query->where(function ($q) use ($user) {
                    $q->where('assigned_to_user_id', $user->id)
                      ->orWhere('created_by_user_id', $user->id);
                });
            }
        }

        $todos = $query->orderBy('due_date', 'asc')->orderBy('priority', 'desc')->get();

        // Grouping for Kanban Board
        $kanban = [
            'TODO' => $todos->where('status', 'TODO'),
            'IN_PROGRESS' => $todos->where('status', 'IN_PROGRESS'),
            'DONE' => $todos->where('status', 'DONE'),
        ];

        $users = User::where('is_active', true)->orderBy('name')->get();
        $shipments = Shipment::with('ceisaDocument')->whereNull('closed_at')->orderBy('project_no')->limit(50)->get();

        return view('core.todos.index', compact('todos', 'kanban', 'users', 'shipments', 'viewScope', 'divisionFilter'));
    }

    /**
     * Simpan Tugas Baru
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'priority' => 'required|in:LOW,MEDIUM,HIGH,URGENT',
            'due_date' => 'nullable|date',
            'assigned_to_user_id' => 'nullable|exists:users,id',
            'shipment_id' => 'nullable|exists:shipments,id',
            'project_id' => 'nullable|exists:projects,id',
            'category' => 'required|string',
            'is_recurring' => 'nullable|boolean',
            'recurrence_interval' => 'nullable|string',
            'checklist_items' => 'nullable|array',
            'checklist_items.*' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();

        if (!empty($validated['project_id']) && (!$user->isSuperAdmin() && !$user->hasAnyPermission(['project.view', 'project.manage', 'setting.manage']))) {
            $project = \App\Models\Project::findOrFail($validated['project_id']);
            if ((string) $project->manager_user_id !== (string) $user->id && (string) $project->created_by !== (string) $user->id) {
                abort(403, 'Anda tidak memiliki akses menautkan tugas ke proyek tersebut.');
            }
        }

        $todo = DB::transaction(function () use ($validated, $user) {
            $todo = Todo::create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'priority' => $validated['priority'],
                'status' => 'TODO',
                'due_date' => $validated['due_date'] ?? null,
                'assigned_to_user_id' => $validated['assigned_to_user_id'] ?? $user->id,
                'created_by_user_id' => $user->id,
                'shipment_id' => $validated['shipment_id'] ?? null,
                'project_id' => $validated['project_id'] ?? null,
                'category' => $validated['category'] ?? 'OPERATIONAL',
                'is_recurring' => $validated['is_recurring'] ?? false,
                'recurrence_interval' => $validated['recurrence_interval'] ?? null,
            ]);

            if (!empty($validated['checklist_items'])) {
                foreach ($validated['checklist_items'] as $item) {
                    if (trim($item)) {
                        TodoChecklist::create([
                            'todo_id' => $todo->id,
                            'item_text' => trim($item),
                            'is_completed' => false,
                        ]);
                    }
                }
            }

            return $todo;
        });

        return redirect()->route('todos.index')->with('success', 'Tugas berhasil dibuat dan didelegasikan.');
    }

    /**
     * Update Status Tugas (Drag & Drop Kanban atau Klik Selesai)
     */
    public function updateStatus(Request $request, string $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:TODO,IN_PROGRESS,WAITING_EXTERNAL,DONE,CANCELLED',
        ]);

        $todo = Todo::findOrFail($id);
        $this->authorizeTodoMutation($todo);
        $todo->status = $validated['status'];
        if ($validated['status'] === 'DONE') {
            $todo->completed_at = now();
        } else {
            $todo->completed_at = null;
        }
        $todo->save();

        if ($todo->project_id && $todo->project) {
            $todo->project->recalculateProgress();
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'status' => $todo->status]);
        }

        return back()->with('success', 'Status tugas berhasil diperbarui.');
    }

    /**
     * Toggle Checklist Item
     */
    public function toggleChecklist(string $id)
    {
        $item = TodoChecklist::with('todo')->findOrFail($id);
        if ($item->todo) {
            $this->authorizeTodoMutation($item->todo);
        }
        $item->is_completed = !$item->is_completed;
        $item->completed_by_user_id = $item->is_completed ? auth()->id() : null;
        $item->completed_at = $item->is_completed ? now() : null;
        $item->save();

        return response()->json([
            'success' => true,
            'is_completed' => $item->is_completed,
            'completed_by' => $item->is_completed ? (auth()->user()?->name ?? null) : null,
            'completed_at' => $item->completed_at ? $item->completed_at->format('d M Y, H:i') : null,
        ]);
    }

    /**
     * Delegasikan Tugas ke Rekan Lain
     */
    public function delegate(Request $request, string $id)
    {
        $validated = $request->validate([
            'assigned_to_user_id' => 'required|exists:users,id',
            'reason' => 'nullable|string',
        ]);

        $todo = Todo::findOrFail($id);
        $this->authorizeTodoMutation($todo);
        $oldAssignee = $todo->assignee?->name ?? 'Belum Ditugaskan';
        $todo->assigned_to_user_id = $validated['assigned_to_user_id'];
        $todo->save();

        $newAssignee = User::find($validated['assigned_to_user_id'])->name;

        return back()->with('success', "Tugas berhasil dialihkan dari {$oldAssignee} ke {$newAssignee}.");
    }

    protected function authorizeTodoMutation(Todo $todo): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }
        if ($user->isSuperAdmin() || $user->hasAnyPermission(['project.manage', 'setting.manage'])) {
            return;
        }
        if ((string) $todo->assigned_to_user_id !== (string) $user->id && (string) $todo->created_by_user_id !== (string) $user->id) {
            abort(403, 'Akses ditolak: Anda hanya boleh mengubah atau mendelegasikan tugas milik atau buatan Anda sendiri.');
        }
    }

    /**
     * Trigger manual pengiriman To-Do List Harian 07:00 WIB ke seluruh pengguna sesuai permission aksesnya.
     */
    public function triggerDailyBriefing(Request $request, DailyRoleTodoService $briefingService)
    {
        $user = auth()->user();
        if (!$user->hasPermission('setting.manage')) {
            abort(403, 'Anda tidak memiliki izin (setting.manage) untuk menjalankan briefing To-Do harian seluruh pengguna.');
        }

        if ($request->boolean('sync_eta', false)) {
            \Illuminate\Support\Facades\Artisan::call('tracking:sync-live-eta');
            \Illuminate\Support\Facades\Artisan::call('ceisa:sync-released-eta');
        }

        $result = $briefingService->dispatchForAllUsers(
            roleFilter: $request->input('role'),
            force: $request->boolean('force', true),
        );

        return back()->with(
            'success',
            ($request->boolean('sync_eta', false) ? 'ETA & ' : '')
            . "Briefing To-Do Harian dikirim ke {$result['sent']} pengguna ({$result['todos_created']} kartu To-Do, {$result['emails_sent']} email, {$result['whatsapp_sent']} WhatsApp)."
        );
    }

    /**
     * Tandai notifikasi bell sebagai sudah dibaca.
     */
    public function markNotificationRead(string $id)
    {
        $notif = ErpNotification::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $notif->update(['read_at' => now()]);

        return back();
    }

    public function markAllNotificationsRead()
    {
        ErpNotification::where('user_id', auth()->id())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('success', 'Seluruh notifikasi ditandai telah dibaca.');
    }
}
