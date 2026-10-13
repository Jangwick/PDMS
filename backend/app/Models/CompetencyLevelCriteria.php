<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The written criteria for one proficiency level of a competency: what the
 * assessor reads while picking that level.
 */
class CompetencyLevelCriteria extends Model
{
    protected $table = 'competency_level_criteria';

    protected $fillable = [
        'competency_id',
        'level',
        'label',
        'criteria',
        'evidence_examples',
    ];

    protected $casts = [
        'level' => 'integer',
    ];

    public function competency()
    {
        return $this->belongsTo(Competency::class);
    }
}
