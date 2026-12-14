<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Project;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class ProjectManagementController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:project.view|project.create|project.edit|project.manage|dashboard.view|document.view|hrm.view|crm.view', only: ['index']),
            new Middleware('permission:project.create|project.manage|document.create|hrm.manage|crm.manage|setting.manage', only: ['store', 'addTask']),
            new Middleware('permission:project.edit|project.manage|document.create|hrm.manage|crm.manage|setting.manage', only: ['updateStatus']),
        ];
    }

    public function index(Request $request)
    {
        $query = Project::with(['manager', 'client'])->withCount('tasks');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('code', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%");
            });
        }

        $projects = $query->latest()->paginate(12)->withQueryString();
        $users = User::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $clients = Client::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        $selectedProject = $request->filled('project_id')
            ? Project::with(['manager', 'client', 'tasks.assignee'])->find($request->project_id)
            : $projects->first();

        $user = auth()->user();
        $canViewBudget = $user && ($user->isSuperAdmin() || $user->hasAnyPermission(['project.manage', 'dashboard.financial', 'accounting.view', 'finance.view']));
        $stats = [
            'total' => Project::count(),
            'active' => Project::where('status', 'ACTIVE')->count(),
            'completed' => Project::where('status', 'COMPLETED')->count(),
            'overdue' => Project::whereNotIn('status', ['COMPLETED', 'CANCELLED'])->whereDate('due_date', '<', now()->toDateString())->count(),
            'total_budget_idr' => $canViewBudget ? (float) Project::sum('budget_idr') : 0.0,
        ];

        return view('projects.index', compact('projects', 'users', 'clients', 'selectedProject', 'stats'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'required|in:OPERATIONAL,INFRASTRUCTURE,IT,EXPANSION,COMPLIANCE',
            'priority' => 'required|in:LOW,MEDIUM,HIGH,CRITICAL',
            'manager_user_id' => 'nullable|uuid|exists:users,id',
            'client_id' => 'nullable|uuid|exists:clients,id',
            'start_date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:start_date',
            'budget_idr' => 'nullable|numeric|min:0',
        ]);

        $code = 'PRJ-' . date('Ym') . '-' . strtoupper(substr(uniqid(), -4));

        $project = Project::create([
            'code' => $code,
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'category' => $validated['category'],
            'priority' => $validated['priority'],
            'status' => 'ACTIVE',
            'manager_user_id' => $validated['manager_user_id'] ?? auth()->id(),
            'client_id' => $validated['client_id'] ?? null,
            'start_date' => $validated['start_date'] ?? now()->toDateString(),
            'due_date' => $validated['due_date'] ?? null,
            'budget_idr' => $validated['budget_idr'] ?? 0,
            'progress_pct' => 0,
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('projects.index', ['project_id' => $project->id])
            ->with('success', "Proyek [{$project->code}] {$project->name} berhasil dibuat.");
    }

    public function updateStatus(Request $request, Project $project)
    {
        $user = auth()->user();
        if (
            !$user->isSuperAdmin()
            && !$user->hasAnyPermission(['project.manage', 'setting.manage'])
            && (string) $project->manager_user_id !== (string) $user->id
            && (string) $project->created_by !== (string) $user->id
        ) {
            abort(403, 'Akses ditolak: Anda hanya boleh mengubah status proyek yang Anda kelola atau memiliki izin project.manage.');
        }

        $validated = $request->validate([
            'status' => 'required|in:PLANNING,ACTIVE,ON_HOLD,COMPLETED,CANCELLED',
        ]);

        $project->update([
            'status' => $validated['status'],
            'progress_pct' => $validated['status'] === 'COMPLETED' ? 100 : $project->progress_pct,
        ]);

        return back()->with('success', "Status proyek {$project->name} diperbarui ke {$validated['status']}.");
    }

    public function addTask(Request $request, Project $project)
    {
        $user = auth()->user();
        if (
            !$user->isSuperAdmin()
            && !$user->hasAnyPermission(['project.manage', 'setting.manage'])
            && (string) $project->manager_user_id !== (string) $user->id
            && (string) $project->created_by !== (string) $user->id
        ) {
            abort(403, 'Akses ditolak: Anda tidak berwenang menambahkan tugas ke proyek ini.');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'priority' => 'required|in:LOW,MEDIUM,HIGH,URGENT',
            'assigned_to_user_id' => 'nullable|uuid|exists:users,id',
            'due_date' => 'nullable|date',
        ]);

        Todo::create([
            'title' => $validated['title'],
            'priority' => $validated['priority'],
            'status' => 'TODO',
            'due_date' => $validated['due_date'] ?? $project->due_date,
            'assigned_to_user_id' => $validated['assigned_to_user_id'] ?? auth()->id(),
            'created_by_user_id' => auth()->id(),
            'project_id' => $project->id,
            'category' => $project->category,
        ]);

        $project->recalculateProgress();

        return redirect()->route('projects.index', ['project_id' => $project->id])
            ->with('success', 'Tugas proyek berhasil ditambahkan.');
    }
}
