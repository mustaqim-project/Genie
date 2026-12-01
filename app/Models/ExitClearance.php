<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExitClearance extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'exit_clearances';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'employee_id',
        'resignation_date',
        'last_working_date',
        'reason',
        'checklist_json',
        'status',
        'cleared_by_user_id',
        'cleared_at',
        'notes',
    ];

    protected $casts = [
        'resignation_date' => 'date',
        'last_working_date' => 'date',
        'checklist_json' => 'array',
        'cleared_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
