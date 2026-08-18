<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompetencyCategory extends Model
{
    protected $fillable = [
        'name',
        'description',
    ];

    public function competencies()
    {
        return $this->hasMany(Competency::class);
    }
}
