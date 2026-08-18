<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Recommendation extends Model
{
    protected $fillable = [
        'employee_id',
        'type',
        'title',
        'description',
        'confidence',
        'reason',
        'is_accepted',
        'accepted_at',
    ];

    protected $casts = [
        'confidence' => 'decimal:2',
        'is_accepted' => 'boolean',
        'accepted_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
