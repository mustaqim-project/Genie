<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ShipmentStepLog extends Model
{
    use HasFactory, HasUuids;

    public const TRACK_DRAFTER = 'DRAFTER';
    public const TRACK_DO = 'DO';

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_IN_PROGRESS = 'IN_PROGRESS';
    public const STATUS_WAITING_EXTERNAL = 'WAITING_EXTERNAL';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_SKIPPED = 'SKIPPED';

    protected $table = 'shipment_step_logs';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'shipment_id',
        'track',
        'step_number',
        'step_code',
        'step_title',
        'status',
        'actor_id',
        'started_at',
        'completed_at',
        'target_sla_minutes',
        'duration_minutes',
        'sla_status',
        'revision_count',
        'notes',
        'meta',
    ];

    protected $casts = [
        'step_number' => 'integer',
        'target_sla_minutes' => 'integer',
        'duration_minutes' => 'integer',
        'revision_count' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'meta' => 'array',
    ];

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
