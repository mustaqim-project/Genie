<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailAttachment extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'email_attachments';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'email_message_id',
        'filename',
        'mime_type',
        'size_bytes',
        'storage_disk',
        'storage_path',
        'content_id',
        'is_inline',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'is_inline' => 'boolean',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class, 'email_message_id');
    }
}
