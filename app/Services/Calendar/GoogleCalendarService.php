<?php

namespace App\Services\Calendar;

use App\Models\CalendarEvent;
use App\Models\GoogleCalendarToken;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class GoogleCalendarService
{
    public function isConfigured(): bool
    {
        return !empty($this->getClientId()) && !empty($this->getClientSecret());
    }

    public function getClientId(): ?string
    {
        return SystemSetting::get('google_calendar_client_id') ?: config('services.google.client_id');
    }

    public function getClientSecret(): ?string
    {
        return SystemSetting::get('google_calendar_client_secret') ?: config('services.google.client_secret');
    }

    public function getRedirectUri(): string
    {
        return route('calendar.google.callback');
    }

    /**
     * Buat URL OAuth 2.0 Google Calendar.
     */
    public function getAuthorizationUrl(string $state): string
    {
        $params = http_build_query([
            'client_id' => $this->getClientId(),
            'redirect_uri' => $this->getRedirectUri(),
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/calendar https://www.googleapis.com/auth/userinfo.email',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . $params;
    }

    /**
     * Tukar Authorization Code dengan Access Token & Refresh Token.
     */
    public function exchangeCodeForToken(User $user, string $code): GoogleCalendarToken
    {
        $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $this->getClientId(),
            'client_secret' => $this->getClientSecret(),
            'redirect_uri' => $this->getRedirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        if (!$response->successful()) {
            throw new \RuntimeException('Gagal menukar kode OAuth Google Calendar: ' . $response->body());
        }

        $data = $response->json();
        $googleEmail = null;
        if (!empty($data['access_token'])) {
            $userInfo = Http::withToken($data['access_token'])->timeout(15)->get('https://www.googleapis.com/oauth2/v2/userinfo');
            if ($userInfo->successful()) {
                $googleEmail = $userInfo->json('email');
            }
        }

        return GoogleCalendarToken::updateOrCreate(
            ['user_id' => $user->id],
            [
                'google_email' => $googleEmail,
                'access_token' => $data['access_token'],
                'refresh_token' => $data['refresh_token'] ?? null,
                'token_expires_at' => now()->addSeconds((int) ($data['expires_in'] ?? 3600)),
                'calendar_id' => 'primary',
                'is_active' => true,
            ]
        );
    }

    /**
     * Refresh access token jika sudah kedaluwarsa.
     */
    public function ensureValidToken(GoogleCalendarToken $token): string
    {
        if ($token->token_expires_at && $token->token_expires_at->isFuture()) {
            return $token->access_token;
        }

        if (empty($token->refresh_token)) {
            return $token->access_token;
        }

        $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $this->getClientId(),
            'client_secret' => $this->getClientSecret(),
            'refresh_token' => $token->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if ($response->successful()) {
            $data = $response->json();
            $token->update([
                'access_token' => $data['access_token'],
                'token_expires_at' => now()->addSeconds((int) ($data['expires_in'] ?? 3600)),
            ]);
        }

        return $token->access_token;
    }

    /**
     * Push 1 CalendarEvent ke Google Calendar API.
     */
    public function pushEventToGoogle(CalendarEvent $event, GoogleCalendarToken $token): bool
    {
        $accessToken = $this->ensureValidToken($token);
        $calendarId = urlencode($token->calendar_id ?: 'primary');

        $payload = [
            'summary' => $event->title,
            'description' => $event->description ?? '',
            'location' => $event->location ?? '',
            'start' => $event->all_day
                ? ['date' => $event->start_at->format('Y-m-d')]
                : ['dateTime' => $event->start_at->toRfc3339String(), 'timeZone' => config('app.timezone', 'Asia/Jakarta')],
            'end' => $event->all_day
                ? ['date' => ($event->end_at ?? $event->start_at)->format('Y-m-d')]
                : ['dateTime' => ($event->end_at ?? $event->start_at->copy()->addHour())->toRfc3339String(), 'timeZone' => config('app.timezone', 'Asia/Jakarta')],
        ];

        $url = "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events";
        $response = $event->google_event_id
            ? Http::withToken($accessToken)->timeout(15)->put("{$url}/{$event->google_event_id}", $payload)
            : Http::withToken($accessToken)->timeout(15)->post($url, $payload);

        if ($response->successful()) {
            $event->update([
                'google_event_id' => $response->json('id') ?? $event->google_event_id,
                'google_calendar_id' => $token->calendar_id ?: 'primary',
                'sync_status' => 'SYNCED',
                'last_synced_at' => now(),
            ]);
            return true;
        }

        $event->update(['sync_status' => 'ERROR']);
        return false;
    }

    /**
     * Pull agenda dari Google Calendar ke database lokal.
     */
    public function pullEventsFromGoogle(User $user, GoogleCalendarToken $token): int
    {
        $accessToken = $this->ensureValidToken($token);
        $calendarId = urlencode($token->calendar_id ?: 'primary');

        $response = Http::withToken($accessToken)->timeout(15)->get(
            "https://www.googleapis.com/calendar/v3/calendars/{$calendarId}/events",
            [
                'timeMin' => now()->subDays(7)->toRfc3339String(),
                'timeMax' => now()->addDays(60)->toRfc3339String(),
                'singleEvents' => 'true',
                'orderBy' => 'startTime',
                'maxResults' => 100,
            ]
        );

        if (!$response->successful()) {
            throw new \RuntimeException('Gagal menarik agenda dari Google Calendar: ' . $response->body());
        }

        $imported = 0;
        foreach ($response->json('items', []) as $item) {
            if (empty($item['id']) || empty($item['summary'])) {
                continue;
            }
            $startRaw = $item['start']['dateTime'] ?? $item['start']['date'] ?? null;
            $endRaw = $item['end']['dateTime'] ?? $item['end']['date'] ?? null;
            if (!$startRaw) {
                continue;
            }
            $allDay = isset($item['start']['date']) && !isset($item['start']['dateTime']);

            CalendarEvent::updateOrCreate(
                ['user_id' => $user->id, 'google_event_id' => $item['id']],
                [
                    'title' => $item['summary'],
                    'description' => $item['description'] ?? null,
                    'location' => $item['location'] ?? null,
                    'start_at' => \Carbon\Carbon::parse($startRaw),
                    'end_at' => $endRaw ? \Carbon\Carbon::parse($endRaw) : null,
                    'all_day' => $allDay,
                    'event_type' => 'MEETING',
                    'google_calendar_id' => $token->calendar_id ?: 'primary',
                    'sync_status' => 'SYNCED',
                    'last_synced_at' => now(),
                ]
            );
            $imported++;
        }

        $token->update(['last_synced_at' => now()]);
        return $imported;
    }

    /**
     * Generate RFC 5545 (.ics) iCalendar feed agar dapat di-subscribe langsung oleh Google Calendar / Apple Calendar / Outlook.
     */
    public function generateIcsFeed(Collection $events): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//GENIE ERP//Enterprise Calendar//ID',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
        ];

        foreach ($events as $event) {
            $uid = ($event->id ?? uniqid()) . '@genie-erp.local';
            $dtStart = $event->start_at ? $event->start_at->utc()->format('Ymd\THis\Z') : now()->utc()->format('Ymd\THis\Z');
            $dtEnd = $event->end_at ? $event->end_at->utc()->format('Ymd\THis\Z') : $event->start_at->copy()->addHour()->utc()->format('Ymd\THis\Z');
            $summary = str_replace(["\r", "\n", ',', ';'], [' ', ' ', '\,', '\;'], (string) $event->title);
            $desc = str_replace(["\r", "\n", ',', ';'], [' ', ' ', '\,', '\;'], (string) ($event->description ?? ''));
            $loc = str_replace(["\r", "\n", ',', ';'], [' ', ' ', '\,', '\;'], (string) ($event->location ?? ''));

            $lines[] = 'BEGIN:VEVENT';
            $lines[] = "UID:{$uid}";
            $lines[] = "DTSTAMP:" . now()->utc()->format('Ymd\THis\Z');
            $lines[] = "DTSTART:{$dtStart}";
            $lines[] = "DTEND:{$dtEnd}";
            $lines[] = "SUMMARY:{$summary}";
            if ($desc !== '') {
                $lines[] = "DESCRIPTION:{$desc}";
            }
            if ($loc !== '') {
                $lines[] = "LOCATION:{$loc}";
            }
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines) . "\r\n";
    }
}
