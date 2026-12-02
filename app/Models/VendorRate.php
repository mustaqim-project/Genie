<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class VendorRate extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'vendor_rates';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'shipping_vendor_id',
        'rate_code',
        'service_type',
        'route_origin',
        'route_destination',
        'container_size',
        'unit',
        'currency',
        'rate_amount',
        'valid_from',
        'valid_to',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'rate_amount' => 'float',
        'valid_from' => 'date',
        'valid_to' => 'date',
        'is_active' => 'boolean',
    ];

    public function vendor()
    {
        return $this->belongsTo(ShippingVendor::class, 'shipping_vendor_id');
    }

    public function scopeActiveValid(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where(function ($q) use ($today) {
                $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $today);
            });
    }
}
