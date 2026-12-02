<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmailAutomationRule extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'name',
        'code',
        'source_module',
        'trigger_event',
        'email_account_id',
        'template_id',
        'conditions_json',
        'recipient_mode',
        'custom_recipients',
        'cc_recipients',
        'bcc_recipients',
        'delay_minutes',
        'requires_approval',
        'is_active',
        'max_retries',
        'rate_limit_per_hour',
        'last_triggered_at',
    ];

    protected $casts = [
        'conditions_json' => 'array',
        'custom_recipients' => 'array',
        'cc_recipients' => 'array',
        'bcc_recipients' => 'array',
        'delay_minutes' => 'integer',
        'requires_approval' => 'boolean',
        'is_active' => 'boolean',
        'max_retries' => 'integer',
        'rate_limit_per_hour' => 'integer',
        'last_triggered_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class, 'email_account_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'template_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(EmailAutomationLog::class, 'rule_id');
    }
}
