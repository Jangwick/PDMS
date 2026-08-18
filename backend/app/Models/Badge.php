<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Badge extends Model
{
    protected $fillable = [
        'name',
        'description',
        'icon',
        'criteria',
        'points',
    ];

    protected $casts = [
        'points' => 'integer',
    ];

    public function recognitions()
    {
        return $this->hasMany(Recognition::class);
    }
}
