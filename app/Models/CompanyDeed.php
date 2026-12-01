<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CompanyDeed extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'company_deeds';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'deed_number',
        'deed_title',
        'deed_date',
        'notary_name',
        'notary_city',
        'sk_kemenkumham_no',
        'authorized_capital_idr',
        'paid_up_capital_idr',
        'summary',
        'document_path',
    ];

    protected $casts = [
        'deed_date' => 'date',
        'authorized_capital_idr' => 'decimal:2',
        'paid_up_capital_idr' => 'decimal:2',
    ];

    public function shareholders()
    {
        return $this->hasMany(Shareholder::class, 'deed_id');
    }
}
