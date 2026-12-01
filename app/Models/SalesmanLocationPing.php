<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesmanLocationPing extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'salesman_location_pings';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'sales_user_id',
        'employee_id',
        'latitude',
        'longitude',
        'accuracy_m',
        'speed_kmh',
        'heading',
        'battery_level',
        'is_mock_location',
        'activity_type',
        'current_client_id',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_m' => 'integer',
            'speed_kmh' => 'float',
            'heading' => 'integer',
            'battery_level' => 'integer',
            'is_mock_location' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }

    public function salesUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_user_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function currentClient(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'current_client_id');
    }
}
