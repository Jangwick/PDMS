<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class JobPosition extends Model
{
    use Archivable;
    protected $fillable = [
        'department_id',
        'title',
        'code',
        'description',
        'level',
        'is_active',
        'sort_order',
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }

    public function successionPositions()
    {
        return $this->hasMany(SuccessionPosition::class);
    }
}
