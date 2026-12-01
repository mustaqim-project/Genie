<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MessengerTask extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'messenger_tasks';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'task_no',
        'shipment_id',
        'messenger_user_id',
        'messenger_name',
        'task_type',
        'destination',
        'document_item',
        'status',
        'photo_path',
        'gps_latitude',
        'gps_longitude',
        'completed_at',
        'notes',
    ];

    protected $casts = [
        'gps_latitude' => 'decimal:7',
        'gps_longitude' => 'decimal:7',
        'completed_at' => 'datetime',
    ];

    public function shipment()
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public static function generateNo(): string
    {
        $prefix = 'MSG-' . date('Ym') . '-';
        $latest = self::where('task_no', 'like', $prefix . '%')->orderByDesc('task_no')->value('task_no');
        $seq = $latest ? ((int) substr($latest, -4)) + 1 : 1;
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
