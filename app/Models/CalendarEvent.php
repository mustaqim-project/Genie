<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CalendarEvent extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'calendar_events';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'title',
        'description',
        'event_type',
        'location',
        'start_at',
        'end_at',
        'all_day',
        'project_id',
        'todo_id',
        'google_event_id',
        'google_calendar_id',
        'sync_status',
        'last_synced_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'all_day' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function todo(): BelongsTo
    {
        return $this->belongsTo(Todo::class, 'todo_id');
    }

    /**
     * URL 1-klik "Add to Google Calendar" (berfungsi langsung tanpa OAuth sekalipun).
     */
    public function getGoogleCalendarTemplateUrlAttribute(): string
    {
        $start = $this->start_at ? $this->start_at->utc()->format('Ymd\THis\Z') : now()->utc()->format('Ymd\THis\Z');
        $end = $this->end_at ? $this->end_at->utc()->format('Ymd\THis\Z') : ($this->start_at ? $this->start_at->copy()->addHour()->utc()->format('Ymd\THis\Z') : now()->addHour()->utc()->format('Ymd\THis\Z'));

        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE',
            'text' => $this->title,
            'dates' => "{$start}/{$end}",
            'details' => $this->description ?? '',
            'location' => $this->location ?? '',
        ]);
    }
}
