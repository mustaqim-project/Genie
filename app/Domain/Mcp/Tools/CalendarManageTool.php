<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\CalendarEvent;
use App\Models\GoogleCalendarToken;
use App\Services\Calendar\GoogleCalendarService;
use Carbon\Carbon;

class CalendarManageTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'calendar_manage';
    }

    public function getDescription(): string
    {
        return 'Kelola Kalender Kegiatan & Agenda serta Sinkronisasi Google Calendar: lihat agenda, buat agenda baru, dan jalankan sinkronisasi Google Calendar.';
    }

    public function getCategory(): string
    {
        return 'Kalender & Agenda';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['list_events', 'create_event', 'sync_google'],
                ],
                'title' => ['type' => 'string'],
                'event_type' => ['type' => 'string', 'enum' => ['MEETING', 'DEADLINE', 'AUDIT', 'FIELD_VISIT', 'MAINTENANCE', 'HOLIDAY', 'PERSONAL']],
                'start_at' => ['type' => 'string', 'description' => 'Format YYYY-MM-DD HH:MM:SS'],
                'end_at' => ['type' => 'string'],
                'location' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'project_id' => ['type' => 'string'],
            ],
            'required' => ['action'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $action = (string) ($arguments['action'] ?? 'list_events');
        $user = auth()->user();

        if ($action === 'list_events') {
            $q = CalendarEvent::orderBy('start_at');
            if ($user) {
                $q->where('user_id', $user->id);
            }
            return ['success' => true, 'events' => $q->take(40)->get()->toArray()];
        }

        if ($action === 'create_event') {
            if (!$user) {
                throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: User terautentikasi diperlukan untuk membuat agenda kalender.');
            }
            $projectId = !empty($arguments['project_id']) ? (string) $arguments['project_id'] : null;
            if ($projectId !== null) {
                $project = \App\Models\Project::find($projectId);
                if (!$project) {
                    return ['success' => false, 'error' => "Project '{$projectId}' tidak ditemukan."];
                }
                if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['project.view', 'project.manage', 'setting.manage']) && (string) $project->manager_user_id !== (string) $user->id && (string) $project->created_by !== (string) $user->id) {
                    throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Anda tidak memiliki akses menautkan agenda ke proyek tersebut.');
                }
            }
            $startAt = Carbon::parse((string) ($arguments['start_at'] ?? now()->addHour()));
            $endAt = !empty($arguments['end_at']) ? Carbon::parse((string) $arguments['end_at']) : $startAt->copy()->addHour();
            $event = CalendarEvent::create([
                'user_id' => $user->id,
                'title' => (string) ($arguments['title'] ?? 'Agenda Baru'),
                'event_type' => (string) ($arguments['event_type'] ?? 'MEETING'),
                'location' => $arguments['location'] ?? null,
                'description' => $arguments['description'] ?? null,
                'start_at' => $startAt,
                'end_at' => $endAt,
                'project_id' => $projectId,
                'sync_status' => 'LOCAL_ONLY',
                'created_by' => $user->id,
            ]);
            return ['success' => true, 'event' => $event->toArray(), 'google_template_url' => $event->google_calendar_template_url];
        }

        if ($action === 'sync_google') {
            if (!$user) {
                return ['success' => false, 'message' => 'User terautentikasi diperlukan untuk sinkronisasi Google Calendar.'];
            }
            $token = GoogleCalendarToken::where('user_id', $user->id)->where('is_active', true)->first();
            if (!$token) {
                return ['success' => false, 'message' => 'Token Google Calendar belum terhubung untuk user ini.'];
            }
            $googleService = app(GoogleCalendarService::class);
            $pushed = 0;
            foreach (CalendarEvent::where('user_id', $user->id)->whereIn('sync_status', ['LOCAL_ONLY', 'PENDING_SYNC', 'ERROR'])->get() as $ev) {
                if ($googleService->pushEventToGoogle($ev, $token)) {
                    $pushed++;
                }
            }
            $pulled = $googleService->pullEventsFromGoogle($user, $token);
            return ['success' => true, 'pushed' => $pushed, 'pulled' => $pulled];
        }

        return ['success' => false, 'message' => "Aksi '{$action}' tidak dikenali."];
    }
}
