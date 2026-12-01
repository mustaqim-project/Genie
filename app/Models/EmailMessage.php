<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmailMessage extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $keyType = 'string';
    public $incrementing = false;

    public const FOLDERS = ['inbox', 'sent', 'drafts', 'archive', 'trash', 'spam'];

    protected $fillable = [
        'email_account_id',
        'user_id',
        'direction',
        'folder',
        'status',
        'imap_uid',
        'imap_folder',
        'message_id',
        'in_reply_to',
        'references_header',
        'thread_id',
        'from_address',
        'from_name',
        'reply_to',
        'to_addresses',
        'cc_addresses',
        'bcc_addresses',
        'subject',
        'body_html',
        'body_text',
        'snippet',
        'is_read',
        'is_starred',
        'is_flagged',
        'has_attachments',
        'linked_module',
        'linkable_type',
        'linkable_id',
        'template_id',
        'scheduled_at',
        'sent_at',
        'received_at',
        'error_message',
        'headers_json',
    ];

    protected $casts = [
        'to_addresses' => 'array',
        'cc_addresses' => 'array',
        'bcc_addresses' => 'array',
        'headers_json' => 'array',
        'is_read' => 'boolean',
        'is_starred' => 'boolean',
        'is_flagged' => 'boolean',
        'has_attachments' => 'boolean',
        'scheduled_at' => 'datetime',
        'sent_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class, 'email_account_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class, 'email_message_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'template_id');
    }

    public function linkable(): MorphTo
    {
        return $this->morphTo();
    }
}
