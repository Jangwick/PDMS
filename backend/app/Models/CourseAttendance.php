<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One employee's attendance at one daily session of a course.
 *
 * session_date is deliberately left as a plain Y-m-d string: a date cast would
 * store a time part on SQLite and stop the same day from matching itself.
 */
class CourseAttendance extends Model
{
    public const STATUSES = ['present', 'late', 'absent', 'excused'];

    protected $fillable = [
        'course_id',
        'employee_id',
        'session_date',
        'status',
        'recorded_by',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
