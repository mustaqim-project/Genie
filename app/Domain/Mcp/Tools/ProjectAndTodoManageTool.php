<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\Project;
use App\Models\Todo;

class ProjectAndTodoManageTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'project_todo_manage';
    }

    public function getDescription(): string
    {
        return 'Kelola Project Management & To-Do List Enterprise: daftar proyek, buat proyek baru, tambah tugas ke proyek, daftar tugas, dan perbarui status tugas (otomatis hitung progres proyek).';
    }

    public function getCategory(): string
    {
        return 'Project & Tugas';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['list_projects', 'create_project', 'add_task', 'list_todos', 'update_todo_status'],
                ],
                'project_id' => ['type' => 'string'],
                'todo_id' => ['type' => 'string'],
                'name' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'category' => ['type' => 'string', 'enum' => ['OPERATIONAL', 'INFRASTRUCTURE', 'IT', 'EXPANSION', 'COMPLIANCE']],
                'priority' => ['type' => 'string', 'enum' => ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL', 'URGENT']],
                'status' => ['type' => 'string', 'enum' => ['TODO', 'IN_PROGRESS', 'WAITING_EXTERNAL', 'DONE', 'CANCELLED']],
                'budget_idr' => ['type' => 'number'],
                'due_date' => ['type' => 'string'],
                'assigned_to_user_id' => ['type' => 'string'],
            ],
            'required' => ['action'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $action = (string) ($arguments['action'] ?? 'list_projects');

        $user = auth()->user();
        $canManageProjects = $user && ($user->isSuperAdmin() || $user->hasAnyPermission(['project.manage', 'setting.manage']));

        if ($action === 'list_projects') {
            $q = Project::withCount('tasks')->latest();
            if ($user && !$canManageProjects && !$user->hasPermission('project.view')) {
                $q->where(function ($sub) use ($user): void {
                    $sub->where('manager_user_id', $user->id)
                        ->orWhere('created_by', $user->id);
                });
            }
            return ['success' => true, 'projects' => $q->take(30)->get()->toArray()];
        }

        if ($action === 'create_project') {
            if ($user && !$canManageProjects && !$user->hasPermission('project.create')) {
                throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Anda tidak memiliki izin membuat proyek.');
            }
            $project = Project::create([
                'code' => 'PRJ-' . date('Ym') . '-' . strtoupper(substr(uniqid(), -4)),
                'name' => (string) ($arguments['name'] ?? 'Proyek Baru'),
                'category' => (string) ($arguments['category'] ?? 'OPERATIONAL'),
                'priority' => (string) ($arguments['priority'] ?? 'MEDIUM'),
                'status' => 'ACTIVE',
                'manager_user_id' => auth()->id(),
                'start_date' => now()->toDateString(),
                'due_date' => $arguments['due_date'] ?? null,
                'budget_idr' => (float) ($arguments['budget_idr'] ?? 0),
                'progress_pct' => 0,
                'created_by' => auth()->id(),
            ]);
            return ['success' => true, 'project' => $project->toArray()];
        }

        if ($action === 'add_task') {
            $project = Project::findOrFail((string) ($arguments['project_id'] ?? ''));
            if (
                $user
                && !$canManageProjects
                && (string) $project->manager_user_id !== (string) $user->id
                && (string) $project->created_by !== (string) $user->id
            ) {
                throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Anda tidak memiliki hak menambah tugas pada proyek ini.');
            }
            $assignedTo = ($canManageProjects && !empty($arguments['assigned_to_user_id']))
                ? (string) $arguments['assigned_to_user_id']
                : auth()->id();
            $todo = Todo::create([
                'title' => (string) ($arguments['title'] ?? 'Tugas Proyek'),
                'priority' => (string) ($arguments['priority'] ?? 'MEDIUM'),
                'status' => 'TODO',
                'due_date' => $arguments['due_date'] ?? $project->due_date,
                'assigned_to_user_id' => $assignedTo,
                'created_by_user_id' => auth()->id(),
                'project_id' => $project->id,
                'category' => $project->category,
            ]);
            $project->recalculateProgress();
            return ['success' => true, 'todo' => $todo->toArray(), 'project_progress_pct' => $project->fresh()->progress_pct];
        }

        if ($action === 'list_todos') {
            $user = auth()->user();
            $q = Todo::with('project:id,code,name')->latest();
            if ($user && !$user->isSuperAdmin() && !$user->hasAnyPermission(['project.manage', 'setting.manage'])) {
                $q->where(function ($sub) use ($user): void {
                    $sub->where('assigned_to_user_id', $user->id)
                        ->orWhere('created_by_user_id', $user->id);
                });
            }
            if (!empty($arguments['project_id'])) {
                $q->where('project_id', $arguments['project_id']);
            }
            return ['success' => true, 'todos' => $q->take(40)->get()->toArray()];
        }

        if ($action === 'update_todo_status') {
            $user = auth()->user();
            $todo = Todo::findOrFail((string) ($arguments['todo_id'] ?? ''));
            if (
                $user
                && !$user->isSuperAdmin()
                && !$user->hasAnyPermission(['project.manage', 'setting.manage'])
                && (string) $todo->assigned_to_user_id !== (string) $user->id
                && (string) $todo->created_by_user_id !== (string) $user->id
            ) {
                throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Anda hanya boleh mengubah status tugas milik atau delegasi Anda sendiri.');
            }
            $status = (string) ($arguments['status'] ?? 'DONE');
            $todo->update([
                'status' => $status,
                'completed_at' => $status === 'DONE' ? now() : null,
            ]);
            if ($todo->project) {
                $todo->project->recalculateProgress();
            }
            return ['success' => true, 'todo' => $todo->fresh()->toArray()];
        }

        return ['success' => false, 'message' => "Aksi '{$action}' tidak dikenali."];
    }
}
