<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\CalendarEvent;
use App\Models\GoogleCalendarToken;
use App\Models\Project;
use App\Models\Todo;
use App\Services\Calendar\GoogleCalendarService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class CalendarController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:calendar.view|calendar.manage|dashboard.view|document.view|hrm.view|crm.view', only: ['index', 'exportIcs']),
            new Middleware('permission:calendar.manage|dashboard.view|document.view|hrm.view|crm.view', except: ['index', 'exportIcs']),
        ];
    }

    public function index(Request $request, GoogleCalendarService $googleService)
    {
        $user = auth()->user();
        $month = (int) $request->query('month', now()->month);
        $year = (int) $request->query('year', now()->year);

        $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        $events = CalendarEvent::with(['project', 'todo'])
            ->where('user_id', $user->id)
            ->whereBetween('start_at', [$startOfMonth->copy()->startOfDay(), $endOfMonth->copy()->endOfDay()])
            ->orderBy('start_at')
            ->get();

        // Agenda otomatis dari To-Do, Project & Maintenance Aset
        $todoDeadlines = Todo::where('assigned_to_user_id', $user->id)
            ->where('status', '!=', 'DONE')
            ->whereBetween('due_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
            ->get();

        $canViewProjects = $user->isSuperAdmin() || $user->hasAnyPermission(['project.view', 'project.manage', 'dashboard.view']);
        $projectDeadlines = $canViewProjects
            ? Project::whereNotIn('status', ['COMPLETED', 'CANCELLED'])
                ->whereBetween('due_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                ->get()
            : collect();

        $canViewAssets = $user->isSuperAdmin() || $user->hasAnyPermission(['asset.view', 'asset.create', 'asset.edit', 'hrm.view', 'hrm.manage']);
        $assetMaintenances = $canViewAssets
            ? Asset::whereBetween('maintenance_due_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])->get()
            : collect();

        $googleToken = GoogleCalendarToken::where('user_id', $user->id)->where('is_active', true)->first();
        $googleConfigured = $googleService->isConfigured();
        $projects = $canViewProjects
            ? Project::whereNotIn('status', ['CANCELLED'])->orderBy('name')->get(['id', 'code', 'name'])
            : collect();

        return view('calendar.index', compact(
            'month',
            'year',
            'startOfMonth',
            'endOfMonth',
            'events',
            'todoDeadlines',
            'projectDeadlines',
            'assetMaintenances',
            'googleToken',
            'googleConfigured',
            'projects'
        ));
    }

    public function store(Request $request, GoogleCalendarService $googleService)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'event_type' => 'required|in:MEETING,DEADLINE,AUDIT,FIELD_VISIT,MAINTENANCE,HOLIDAY,PERSONAL',
            'location' => 'nullable|string|max:200',
            'start_at' => 'required|date',
            'end_at' => 'nullable|date|after_or_equal:start_at',
            'all_day' => 'nullable|boolean',
            'project_id' => 'nullable|uuid|exists:projects,id',
            'sync_to_google' => 'nullable|boolean',
        ]);

        $user = auth()->user();
        if (!empty($validated['project_id'])) {
            $project = Project::findOrFail($validated['project_id']);
            if (
                !$user->isSuperAdmin()
                && !$user->hasAnyPermission(['project.view', 'project.manage', 'setting.manage'])
                && (string) $project->manager_user_id !== (string) $user->id
                && (string) $project->created_by !== (string) $user->id
            ) {
                abort(403, 'Akses ditolak: Anda tidak memiliki akses ke proyek tersebut.');
            }
        }
        $event = CalendarEvent::create([
            'user_id' => $user->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'event_type' => $validated['event_type'],
            'location' => $validated['location'] ?? null,
            'start_at' => Carbon::parse($validated['start_at']),
            'end_at' => !empty($validated['end_at']) ? Carbon::parse($validated['end_at']) : Carbon::parse($validated['start_at'])->addHour(),
            'all_day' => $request->boolean('all_day'),
            'project_id' => $validated['project_id'] ?? null,
            'sync_status' => 'LOCAL_ONLY',
            'created_by' => $user->id,
        ]);

        $token = GoogleCalendarToken::where('user_id', $user->id)->where('is_active', true)->first();
        if ($token && $request->boolean('sync_to_google', true)) {
            $googleService->pushEventToGoogle($event, $token);
        }

        return back()->with('success', "Agenda '{$event->title}' berhasil ditambahkan.");
    }

    public function destroy(CalendarEvent $event)
    {
        if ($event->user_id !== auth()->id()) {
            abort(403);
        }
        $event->delete();

        return back()->with('success', 'Agenda berhasil dihapus.');
    }

    public function connectGoogle(GoogleCalendarService $googleService)
    {
        if (!$googleService->isConfigured()) {
            return redirect()->route('setting.index', ['tab' => 'feature_modules'])
                ->with('error', 'Kredensial Google Calendar OAuth (Client ID & Secret) belum dikonfigurasi di Pengaturan.');
        }

        $state = bin2hex(random_bytes(16));
        session(['google_calendar_oauth_state' => $state]);

        return redirect()->away($googleService->getAuthorizationUrl($state));
    }

    public function callbackGoogle(Request $request, GoogleCalendarService $googleService)
    {
        $state = $request->query('state');
        if (!$state || $state !== session('google_calendar_oauth_state')) {
            return redirect()->route('calendar.index')->with('error', 'Sesi OAuth Google Calendar tidak valid.');
        }

        $code = $request->query('code');
        if (!$code) {
            return redirect()->route('calendar.index')->with('error', 'Otorisasi Google Calendar dibatalkan.');
        }

        $googleService->exchangeCodeForToken(auth()->user(), $code);

        return redirect()->route('calendar.index')->with('success', 'Google Calendar berhasil dihubungkan!');
    }

    public function syncGoogle(GoogleCalendarService $googleService)
    {
        $user = auth()->user();
        $token = GoogleCalendarToken::where('user_id', $user->id)->where('is_active', true)->first();

        if (!$token) {
            return back()->with('error', 'Akun Google Calendar belum terhubung.');
        }

        $pushed = 0;
        $localPending = CalendarEvent::where('user_id', $user->id)
            ->whereIn('sync_status', ['LOCAL_ONLY', 'PENDING_SYNC', 'ERROR'])
            ->get();

        foreach ($localPending as $ev) {
            if ($googleService->pushEventToGoogle($ev, $token)) {
                $pushed++;
            }
        }

        $pulled = $googleService->pullEventsFromGoogle($user, $token);

        return back()->with('success', "Sinkronisasi Google Calendar selesai ({$pushed} agenda dikirim, {$pulled} agenda ditarik).");
    }

    public function disconnectGoogle()
    {
        GoogleCalendarToken::where('user_id', auth()->id())->delete();
        return back()->with('success', 'Koneksi Google Calendar telah diputuskan.');
    }

    public function exportIcs(GoogleCalendarService $googleService)
    {
        $events = CalendarEvent::where('user_id', auth()->id())
            ->orderBy('start_at')
            ->get();

        $ics = $googleService->generateIcsFeed($events);

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="genie-calendar.ics"',
        ]);
    }
}
