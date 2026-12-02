<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShippingVendor extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    public const TYPE_SHIPPING_LINE = 'SHIPPING_LINE';
    public const TYPE_TRUCKING = 'TRUCKING';

    public const VENDOR_TYPES = [
        self::TYPE_SHIPPING_LINE => 'Vendor Pelayaran (Shipping Line)',
        self::TYPE_TRUCKING => 'Vendor Pengiriman Truk (Trucking)',
    ];

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'code',
        'vendor_type',
        'name',
        'pic_name',
        'pic_email',
        'pic_phone',
        'portal_url',
        'address',
        'npwp',
        'fleet_types',
        'service_area',
        'bank_name',
        'bank_account_no',
        'bank_account_name',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function shipments()
    {
        return $this->hasMany(Shipment::class);
    }

    public function rates()
    {
        return $this->hasMany(VendorRate::class, 'shipping_vendor_id')->orderByDesc('is_active')->orderBy('service_type');
    }

    public function scopeShippingLines(Builder $query): Builder
    {
        return $query->where('vendor_type', self::TYPE_SHIPPING_LINE);
    }

    public function scopeTrucking(Builder $query): Builder
    {
        return $query->where('vendor_type', self::TYPE_TRUCKING);
    }

    public function getVendorTypeLabelAttribute(): string
    {
        return self::VENDOR_TYPES[$this->vendor_type ?? self::TYPE_SHIPPING_LINE] ?? 'Vendor Pelayaran (Shipping Line)';
    }

    public function isTrucking(): bool
    {
        return ($this->vendor_type ?? self::TYPE_SHIPPING_LINE) === self::TYPE_TRUCKING;
    }
}
