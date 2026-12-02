<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmContact extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'crm_contacts';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'client_id',
        'name',
        'phone',
        'email',
        'position',
        'handle',
        'opt_in',
        'is_primary',
        'is_active',
    ];

    protected $casts = [
        'opt_in' => 'boolean',
        'is_primary' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function conversations()
    {
        return $this->hasMany(CrmConversation::class, 'contact_id');
    }
}
