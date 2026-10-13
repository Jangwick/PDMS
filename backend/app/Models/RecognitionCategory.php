<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class RecognitionCategory extends Model
{
    use Archivable;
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
