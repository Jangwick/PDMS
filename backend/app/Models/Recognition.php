<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class Recognition extends Model
{
    use Archivable;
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
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'points' => 'integer',
        'recognized_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function fromEmployee()
    {
        return $this->belongsTo(Employee::class, 'from_employee_id')->with('user');
    }

    public function toEmployee()
    {
        return $this->belongsTo(Employee::class, 'to_employee_id')->with('user');
    }

    public function category()
    {
        return $this->belongsTo(RecognitionCategory::class, 'recognition_category_id');
    }

    public function badge()
    {
        return $this->belongsTo(Badge::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
