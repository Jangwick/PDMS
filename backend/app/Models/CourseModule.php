<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class CourseModule extends Model
{
    use Archivable;
    protected $fillable = [
        'course_id',
        'title',
        'order_index',
    ];

    /** A module always comes with the list of its materials (never their file contents). */
    protected $with = ['materials'];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function lessons()
    {
        return $this->hasMany(Lesson::class);
    }

    public function materials()
    {
        return $this->hasMany(ModuleMaterial::class)->select(ModuleMaterial::LISTED)->orderBy('id');
    }
}
