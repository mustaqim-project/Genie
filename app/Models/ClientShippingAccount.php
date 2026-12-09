<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClientShippingAccount extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'client_shipping_accounts';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'client_id',
        'shipping_vendor_id',
        'shipping_line_name',
        'account_code',
        'account_email',
        'account_status',
        'verified_at',
        'verified_by_user_id',
        'notes',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function shippingVendor()
    {
        return $this->belongsTo(ShippingVendor::class, 'shipping_vendor_id');
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }
}
