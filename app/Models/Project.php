<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'projects';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'code',
        'name',
        'description',
        'category',
        'manager_user_id',
        'client_id',
        'status',
        'priority',
        'start_date',
        'due_date',
        'budget_idr',
        'progress_pct',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'due_date' => 'date',
            'budget_idr' => 'float',
            'progress_pct' => 'integer',
        ];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Todo::class, 'project_id');
    }

    public function calendarEvents(): HasMany
    {
        return $this->hasMany(CalendarEvent::class, 'project_id');
    }

    public function recalculateProgress(): int
    {
        $total = $this->tasks()->count();
        if ($total === 0) {
            return (int) $this->progress_pct;
        }
        $done = $this->tasks()->where('status', 'DONE')->count();
        $pct = (int) round(($done / $total) * 100);
        $this->update(['progress_pct' => $pct]);

        return $pct;
    }
}
