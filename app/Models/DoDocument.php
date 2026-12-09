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

    public const CATEGORY_INVOICE_DO = 'INVOICE_DO';
    public const CATEGORY_VALID_DO = 'VALID_DO';
    public const CATEGORY_EXT_INVOICE = 'EXTENSION_INVOICE';
    public const CATEGORY_EXT_DO = 'EXTENSION_DO';
    public const CATEGORY_OTHER = 'OTHER';

    protected $fillable = [
        'shipment_id',
        'title',
        'doc_category',
        'do_extension_id',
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

    public function extension()
    {
        return $this->belongsTo(DoExtension::class, 'do_extension_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
