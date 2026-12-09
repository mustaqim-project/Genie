<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DoExtension extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'do_extensions';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'shipment_id',
        'extension_no',
        'previous_expired_at',
        'requested_expired_at',
        'approved_expired_at',
        'reason',
        'status',
        'invoice_file_path',
        'valid_do_file_path',
        'do_payment_request_id',
        'requested_by_user_id',
        'extended_at',
    ];

    protected $casts = [
        'extension_no' => 'integer',
        'previous_expired_at' => 'datetime',
        'requested_expired_at' => 'datetime',
        'approved_expired_at' => 'datetime',
        'extended_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function paymentRequest()
    {
        return $this->belongsTo(DoPaymentRequest::class, 'do_payment_request_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }
}
