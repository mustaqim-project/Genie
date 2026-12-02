<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmTemplate extends Model
{
    use HasUuids, SoftDeletes, Auditable;

    protected $table = 'crm_templates';

    protected $fillable = [
        'name',
        'language',
        'category',
        'header_text',
        'body',
        'footer_text',
        'buttons',
        'meta_status',
        'is_active',
    ];

    protected $casts = [
        'buttons' => 'array',
        'is_active' => 'boolean',
    ];
}
