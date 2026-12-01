<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CeisaApiLog extends Model
{
    use HasFactory, HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'nomor_aju',
        'correlation_id',
        'actor_id',
        'endpoint',
        'method',
        'status_code',
        'request_header',
        'request_body',
        'response_body',
        'duration_ms',
        'is_success',
    ];

    protected $casts = [
        'is_success' => 'boolean',
        'duration_ms' => 'integer',
        'status_code' => 'integer',
        'request_header' => 'array',
        'request_body' => 'array',
        'response_body' => 'array',
    ];

    /**
     * Log integrasi kepabeanan bersifat immutable (append-only) dan tidak boleh dihapus.
     */
    public function delete(): ?bool
    {
        throw new \LogicException('CeisaApiLog bersifat immutable (append-only) dan tidak dapat dihapus.');
    }

    public function document()
    {
        return $this->belongsTo(CeisaDocument::class, 'nomor_aju', 'nomor_aju');
    }
}
