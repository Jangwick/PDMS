<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An employee an Admin submitted to an HR1 job opening through the central gateway. */
class Hr1Referral extends Model
{
    protected $fillable = ['job_posting_id', 'job_title', 'employee_id', 'applicant_id', 'referred_by'];

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withArchived();
    }
}
