<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmailAccount extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $keyType = 'string';
    public $incrementing = false;

    public const CODES = ['finance', 'document', 'traffic', 'hrm', 'do'];

    protected $fillable = [
        'code',
        'name',
        'email_address',
        'display_name',
        'reply_to',
        'signature_html',
        'default_template_id',
        'required_permission',
        'is_custom_smtp',
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'smtp_username',
        'smtp_password',
        'smtp_timeout',
        'is_imap_enabled',
        'imap_host',
        'imap_port',
        'imap_encryption',
        'imap_username',
        'imap_password',
        'imap_inbox_folder',
        'imap_sent_folder',
        'imap_timeout',
        'is_active',
        'connection_status',
        'last_error',
        'last_synced_at',
        'last_sent_at',
        'last_received_at',
    ];

    protected $hidden = [
        'smtp_password',
        'imap_password',
    ];

    protected $casts = [
        'is_custom_smtp' => 'boolean',
        'smtp_port' => 'integer',
        'smtp_timeout' => 'integer',
        'smtp_password' => 'encrypted',
        'is_imap_enabled' => 'boolean',
        'imap_port' => 'integer',
        'imap_timeout' => 'integer',
        'imap_password' => 'encrypted',
        'is_active' => 'boolean',
        'last_synced_at' => 'datetime',
        'last_sent_at' => 'datetime',
        'last_received_at' => 'datetime',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'email_account_id');
    }

    public function automationRules(): HasMany
    {
        return $this->hasMany(EmailAutomationRule::class, 'email_account_id');
    }

    public function defaultTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'default_template_id');
    }
}
