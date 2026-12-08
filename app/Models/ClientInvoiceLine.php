<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClientInvoiceLine extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'client_invoice_lines';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'invoice_id',
        'description',
        'line_kind',
        'qty',
        'unit',
        'unit_price_idr',
        'hpp_idr',
        'amount',
        'cost_item_id',
        'proof_file_path',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
        'unit_price_idr' => 'decimal:2',
        'hpp_idr' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function invoice()
    {
        return $this->belongsTo(ClientInvoice::class, 'invoice_id');
    }

    public function costItem()
    {
        return $this->belongsTo(CostItem::class, 'cost_item_id');
    }
}
