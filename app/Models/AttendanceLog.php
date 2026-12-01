<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceLog extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'attendance_logs';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'employee_id',
        'kind',
        'at',
        'lat',
        'lng',
        'location_id',
        'face_match',
        'valid',
        'photo_url',
        'notes',
        'is_geofenced',
        'attendance_mode',
        'work_location_mode',
        'late_minutes',
        'late_fine_idr',
        'is_saturday_incentive',
        'saturday_incentive_idr',
        'accuracy_m',
        'is_mock_location',
        'distance_m',
        'device_info',
    ];

    protected function casts(): array
    {
        return [
            'at' => 'datetime',
            'lat' => 'float',
            'lng' => 'float',
            'face_match' => 'float',
            'valid' => 'boolean',
            'is_geofenced' => 'boolean',
            'accuracy_m' => 'integer',
            'is_mock_location' => 'boolean',
            'distance_m' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class, 'location_id');
    }

    public function scopeToday($query)
    {
        return $query->whereDate('at', now()->toDateString());
    }

    public function scopeClockIn($query)
    {
        return $query->where('kind', 'CLOCK_IN');
    }

    public function scopeClockOut($query)
    {
        return $query->where('kind', 'CLOCK_OUT');
    }

    public function scopeValid($query)
    {
        return $query->where('valid', true);
    }

    public function getFormattedTimeAttribute(): string
    {
        return $this->at ? $this->at->format('H:i:s') : '--:--:--';
    }

    public function getFaceMatchPercentageAttribute(): string
    {
        if (is_null($this->face_match)) {
            return 'N/A';
        }
        return number_format($this->face_match * 100, 1) . '%';
    }

    /**
     * URL streaming foto presensi aman melalui gate otorisasi PrivateMediaController (UU PDP No. 27/2022).
     */
    public function getSecurePhotoUrlAttribute(): ?string
    {
        if (empty($this->photo_url)) {
            return null;
        }

        if (str_starts_with($this->photo_url, 'data:image')) {
            return $this->photo_url;
        }

        return route('private.attendance-photo', $this->id);
    }
}
