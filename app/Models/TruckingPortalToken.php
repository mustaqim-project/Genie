<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TruckingPortalToken extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'trucking_portal_tokens';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'shipment_id',
        'vendor_id',
        'vendor_name',
        'token',
        'expires_at',
        'driver_name',
        'driver_phone',
        'truck_plate_number',
        'surat_jalan_path',
        'invoice_path',
        'lolo_path',
        'submitted_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function vendor()
    {
        return $this->belongsTo(ShippingVendor::class, 'vendor_id');
    }
}
