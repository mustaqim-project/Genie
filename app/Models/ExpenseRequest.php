<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpenseRequest extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'expense_requests';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'request_no',
        'shipment_id',
        'requester_division',
        'category',
        'description',
        'amount_idr',
        'payee_name',
        'payee_account',
        'attachment_path',
        'payment_proof_path',
        'status',
        'requested_by_user_id',
        'approved_by_user_id',
        'approved_at',
        'paid_at',
        'rejection_reason',
    ];

    protected $casts = [
        'amount_idr' => 'decimal:2',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public static function generateRequestNo(): string
    {
        $prefix = 'EXP-' . date('Ym') . '-';
        $latest = self::where('request_no', 'like', $prefix . '%')->orderByDesc('request_no')->value('request_no');
        $seq = $latest ? ((int) substr($latest, -4)) + 1 : 1;
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
