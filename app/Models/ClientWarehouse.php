<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientWarehouse extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'client_warehouses';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'client_id',
        'code',
        'name',
        'address',
        'city',
        'province',
        'postal_code',
        'pic_name',
        'pic_phone',
        'latitude',
        'longitude',
        'geofence_radius_m',
        'is_default',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'geofence_radius_m' => 'integer',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }
}
