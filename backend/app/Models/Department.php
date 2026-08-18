<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    protected $fillable = [
        'name',
        'code',
        'description',
        'manager_id',
        'is_active',
    ];

    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function positions()
    {
        return $this->hasMany(JobPosition::class);
    }

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }
}
