<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Recognition extends Model
{
    protected $fillable = [
        'from_employee_id',
        'to_employee_id',
        'recognition_category_id',
        'badge_id',
        'title',
        'description',
        'points',
        'status',
        'recognized_at',
    ];

    protected $casts = [
        'points' => 'integer',
        'recognized_at' => 'datetime',
    ];

    public function fromEmployee()
    {
        return $this->belongsTo(Employee::class, 'from_employee_id');
    }

    public function toEmployee()
    {
        return $this->belongsTo(Employee::class, 'to_employee_id');
    }

    public function category()
    {
        return $this->belongsTo(RecognitionCategory::class, 'recognition_category_id');
    }

    public function badge()
    {
        return $this->belongsTo(Badge::class);
    }
}
