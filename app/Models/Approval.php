<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Approval extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'approvals';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'object_type',
        'object_id',
        'module',
        'requester_id',
        'shipment_id',
        'step',
        'approver_role',
        'priority',
        'amount',
        'status', // PENDING, APPROVED, REJECTED, REVISION_REQUIRED
        'decided_by_id',
        'delegated_to_id',
        'decided_at',
        'reason',
        'decision_notes',
    ];

    protected $casts = [
        'step' => 'integer',
        'amount' => 'decimal:2',
        'decided_at' => 'datetime',
    ];

    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function delegatedTo()
    {
        return $this->belongsTo(User::class, 'delegated_to_id');
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }
}
