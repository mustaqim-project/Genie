<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DoDocument extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'do_documents';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'shipment_id',
        'title',
        'original_filename',
        'file_path',
        'mime_type',
        'file_size_kb',
        'uploaded_by_user_id',
    ];

    protected $casts = [
        'file_size_kb' => 'integer',
    ];

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }
}
