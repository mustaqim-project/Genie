<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentReviewComment extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'document_review_comments';

    protected $keyType = 'string';
    public $incrementing = false;

    public const SIDE_LEFT = 'left';
    public const SIDE_RIGHT = 'right';

    public const STATUS_OPEN = 'OPEN';
    public const STATUS_RESOLVED = 'RESOLVED';

    protected $fillable = [
        'shipment_id',
        'ceisa_document_id',
        'document_kind',
        'revision_no',
        'section_key',
        'side',
        'shipment_item_id',
        'field_label',
        'author_type',
        'author_name',
        'user_id',
        'comment',
        'status',
        'resolved_at',
        'resolved_by_name',
    ];

    protected $casts = [
        'revision_no' => 'integer',
        'resolved_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function item()
    {
        return $this->belongsTo(ShipmentItem::class, 'shipment_item_id');
    }
}
