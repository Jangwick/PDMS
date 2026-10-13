<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One requirement on a job position — either auto-verifiable against the
 * employee record (competency, skill, training, certification, experience)
 * or reviewed by hand (education, other, or a row with no link filled in).
 */
class PositionQualification extends Model
{
    use Archivable, HasFactory;

    public const TYPES = ['competency', 'skill', 'training', 'certification', 'education', 'experience', 'other'];

    protected $fillable = [
        'job_position_id',
        'type',
        'competency_id',
        'skill_id',
        'training_id',
        'min_level',
        'description',
        'is_required',
        'weight',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'min_level' => 'integer',
        'weight' => 'integer',
    ];

    protected $appends = ['label'];

    /**
     * Display name for the Vacancies tab: the linked record's name or
     * title, then the free-text description, then the type itself.
     */
    public function getLabelAttribute(): string
    {
        $name = match ($this->type) {
            'competency', 'certification' => $this->competency?->name,
            'skill' => $this->skill?->name,
            'training' => $this->training?->title,
            default => null,
        };

        return $name ?? $this->description ?? ucfirst($this->type);
    }

    public function jobPosition()
    {
        return $this->belongsTo(JobPosition::class);
    }

    public function competency()
    {
        return $this->belongsTo(Competency::class);
    }

    public function skill()
    {
        return $this->belongsTo(Skill::class);
    }

    public function training()
    {
        return $this->belongsTo(Training::class);
    }
}
