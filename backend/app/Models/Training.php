<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class Training extends Model
{
    use Archivable;
    protected $fillable = [
        'title',
        'description',
        'trainer',
        'location',
        'is_mandatory',
    ];

    protected $casts = [
        'is_mandatory' => 'boolean',
    ];

    public function sessions()
    {
        return $this->hasMany(TrainingSession::class);
    }
}
