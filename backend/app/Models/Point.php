<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Point extends Model
{
    protected $fillable = [
        'employee_id',
        'points',
        'source_type',
        'source_id',
        'description',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
