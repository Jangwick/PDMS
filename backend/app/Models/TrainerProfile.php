<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The trainer-facing half of a user account. An internal trainer also has
 * an employee row; an external trainer (`is_external`) has none.
 */
class TrainerProfile extends Model
{
    use Archivable, HasFactory;

    protected $fillable = [
        'user_id',
        'employee_id',
        'specializations',
        'bio',
        'years_experience',
        'certifications',
        'availability_notes',
        'is_external',
    ];

    protected $casts = [
        'specializations' => 'array',
        'certifications' => 'array',
        'years_experience' => 'integer',
        'is_external' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
