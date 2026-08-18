<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiScore extends Model
{
    protected $fillable = [
        'employee_id',
        'metric_type',
        'score',
        'factors',
        'calculated_at',
    ];

    protected $casts = [
        'factors' => 'array',
        'score' => 'decimal:2',
        'calculated_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
