<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SuratTugasPengeluaran extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'surat_tugas_pengeluarans';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'shipment_id',
        'surat_no',
        'container_no',
        'bl_number',
        'aju_number',
        'client_name',
        'transport_mode',
        'vessel_flight_name',
        'cargo_type',
        'tonnage_kg',
        'volume_cbm',
        'warehouse_name',
        'notes',
        'created_by_user_id',
    ];

    protected $casts = [
        'tonnage_kg' => 'decimal:2',
        'volume_cbm' => 'decimal:2',
    ];

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public static function generateNo(): string
    {
        $prefix = 'ST-OUT-' . date('Ym') . '-';
        $latest = self::where('surat_no', 'like', $prefix . '%')->orderByDesc('surat_no')->value('surat_no');
        $seq = $latest ? ((int) substr($latest, -4)) + 1 : 1;
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
