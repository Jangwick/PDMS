<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $table = 'attendance';

    protected $fillable = [
        'training_session_id',
        'employee_id',
        'status',
        'check_in',
        'notes',
    ];

    protected $casts = [
        'check_in' => 'datetime',
    ];

    public function session()
    {
        return $this->belongsTo(TrainingSession::class, 'training_session_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
