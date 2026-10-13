<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class Lesson extends Model
{
    use Archivable;
    protected $fillable = [
        'course_module_id',
        'title',
        'content',
        'video_url',
        'order_index',
        'duration_minutes',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
    ];

    public function module()
    {
        return $this->belongsTo(CourseModule::class, 'course_module_id');
    }

    public function progress()
    {
        return $this->hasMany(Progress::class);
    }
}
