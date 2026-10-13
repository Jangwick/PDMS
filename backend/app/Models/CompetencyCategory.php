<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class CompetencyCategory extends Model
{
    use Archivable;
    protected $fillable = [
        'name',
        'description',
    ];

    public function competencies()
    {
        return $this->hasMany(Competency::class);
    }
}
