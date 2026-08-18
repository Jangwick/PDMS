<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Evaluation extends Model
{
    protected $fillable = [
        'training_session_id',
        'employee_id',
        'rating',
        'comments',
        'evaluated_at',
    ];

    protected $casts = [
        'rating' => 'integer',
        'evaluated_at' => 'datetime',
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
