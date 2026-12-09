<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DoPaymentRequest extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'do_payment_requests';

    protected $keyType = 'string';
    public $incrementing = false;

    public const OPTION_FINANCE_PAY = 'FINANCE_PAY';
    public const OPTION_CLIENT_PAY = 'CLIENT_PAY';

    protected $fillable = [
        'shipment_id',
        'request_no',
        'payment_option',
        'amount_idr',
        'vendor_name',
        'bank_account_info',
        'invoice_file_path',
        'proof_file_path',
        'status',
        'notes',
        'paid_by_remark',
        'is_extension',
        'do_extension_id',
        'requested_by_user_id',
        'approved_by_user_id',
        'approved_at',
        'paid_at',
        'email_sent_at',
    ];

    protected $casts = [
        'amount_idr' => 'decimal:2',
        'is_extension' => 'boolean',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
        'email_sent_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function extension()
    {
        return $this->belongsTo(DoExtension::class, 'do_extension_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public static function generateRequestNo(): string
    {
        $prefix = 'DOP-' . date('Ym') . '-';
        $latest = self::withTrashed()
            ->where('request_no', 'like', $prefix . '%')
            ->orderByDesc('request_no')
            ->value('request_no');
        $seq = $latest ? ((int) substr($latest, -4)) + 1 : 1;
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
