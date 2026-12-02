<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class VendorBill extends Model
{
    use HasFactory, HasUuids, Auditable, SoftDeletes;

    protected $table = 'vendor_bills';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'vendor_type', // SHIPPING_LINE, TRUCKING, TPS, CUSTOMS
        'shipment_id',
        'created_by_user_id',
        'ref_no',
        'invoice_file_path',
        'amount',
        'paid_amount_idr',
        'due_date',
        'status', // PENDING, APPROVED, PARTIAL, PAID, REJECTED
        'approved_by_id',
        'rejected_reason',
        'rejected_by_id',
        'rejected_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_amount_idr' => 'decimal:2',
        'due_date' => 'date',
        'rejected_at' => 'datetime',
    ];

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function rejectedBy()
    {
        return $this->belongsTo(User::class, 'rejected_by_id');
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function payments()
    {
        return $this->hasMany(VendorPayment::class, 'bill_id');
    }

    public function getPaidAmountAttribute(): float
    {
        return (float) $this->payments()->sum('amount');
    }

    public function getRemainingAmountAttribute(): float
    {
        return max(0, (float) $this->amount - $this->paid_amount);
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->status !== 'PAID' && $this->due_date && $this->due_date->isPast();
    }

    public function getVendorTypeLabelAttribute(): string
    {
        return match (strtoupper($this->vendor_type)) {
            'SHIPPING_LINE' => 'Pelayaran (Shipping Line)',
            'TRUCKING' => 'Subkon Trucking Inland',
            'TPS' => 'Terminal Petikemas TPS',
            'CUSTOMS' => 'Bea Cukai / Pabean',
            default => $this->vendor_type,
        };
    }
}
