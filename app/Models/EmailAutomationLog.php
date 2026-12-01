<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailAutomationLog extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'email_automation_logs';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'rule_id',
        'email_message_id',
        'event_key',
        'idempotency_key',
        'recipient',
        'status',
        'attempts',
        'error_message',
        'payload_snapshot',
        'executed_at',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'payload_snapshot' => 'array',
        'executed_at' => 'datetime',
    ];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(EmailAutomationRule::class, 'rule_id');
    }

    public function emailMessage(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class, 'email_message_id');
    }
}
