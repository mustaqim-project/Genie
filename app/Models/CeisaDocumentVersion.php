<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CeisaDocumentVersion extends Model
{
    use HasUuids;

    protected $table = 'ceisa_document_versions';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'ceisa_document_id',
        'nomor_aju',
        'version_number',
        'action_type',
        'reason',
        'status_before',
        'status_after',
        'payload_sha256',
        'payload_snapshot',
        'ceisa_payload_snapshot',
        'actor_id',
        'created_at',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'payload_snapshot' => 'array',
        'ceisa_payload_snapshot' => 'array',
        'created_at' => 'datetime',
    ];

    public function document()
    {
        return $this->belongsTo(CeisaDocument::class, 'ceisa_document_id');
    }
}
