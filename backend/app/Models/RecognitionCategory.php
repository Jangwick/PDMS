<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecognitionCategory extends Model
{
    protected $fillable = [
        'name',
        'description',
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
