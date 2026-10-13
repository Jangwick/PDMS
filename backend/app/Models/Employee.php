<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    use Archivable { archive as private archiveRow; restore as private restoreRow; }

    protected $fillable = [
        'user_id',
        'department_id',
        'job_position_id',
        'employee_code',
        'hire_date',
        'status',
    ];

    protected $casts = [
        'hire_date' => 'date',
    ];

    /**
     * Archiving an employee also deactivates the linked account (it cannot
     * sign in) and restoring reverses both. The user may already be archived,
     * so the relation is looked up past the scope.
     */
    public function archive(User $by, ?string $reason = null): bool
    {
        $this->user()->withArchived()->first()?->archive($by, 'Employee archived');

        return $this->archiveRow($by, $reason);
    }

    public function restore(): bool
    {
        $this->user()->withArchived()->first()?->restore();

        return $this->restoreRow();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function jobPosition()
    {
        return $this->belongsTo(JobPosition::class);
    }

    public function skills()
    {
        return $this->hasMany(EmployeeSkill::class);
    }

    public function competencies()
    {
        return $this->hasMany(EmployeeCompetency::class);
    }

    public function goals()
    {
        return $this->hasMany(Goal::class);
    }

    public function goalAssignees()
    {
        return $this->hasMany(GoalAssignee::class);
    }

    public function goalUpdates()
    {
        return $this->hasMany(GoalUpdate::class);
    }

    public function kpiMeasurements()
    {
        return $this->hasMany(KpiMeasurement::class);
    }

    public function reviews()
    {
        return $this->hasMany(PerformanceReview::class);
    }

    public function reviewAssessors()
    {
        return $this->hasMany(ReviewAssessor::class);
    }

    public function feedbacksReceived()
    {
        return $this->hasMany(Feedback::class, 'to_user_id', 'user_id');
    }

    public function feedbacksGiven()
    {
        return $this->hasMany(Feedback::class, 'from_user_id', 'user_id');
    }

    public function pips()
    {
        return $this->hasMany(PerformanceImprovementPlan::class);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function progress()
    {
        return $this->hasMany(Progress::class);
    }

    public function attendance()
    {
        return $this->hasMany(Attendance::class);
    }

    public function evaluations()
    {
        return $this->hasMany(Evaluation::class);
    }

    public function successorPools()
    {
        return $this->hasMany(SuccessorPool::class);
    }

    public function careerPlans()
    {
        return $this->hasMany(CareerDevelopmentPlan::class);
    }

    public function recognitionsReceived()
    {
        return $this->hasMany(Recognition::class, 'to_employee_id');
    }

    public function recognitions()
    {
        return $this->hasMany(Recognition::class, 'to_employee_id');
    }

    public function recognitionsGiven()
    {
        return $this->hasMany(Recognition::class, 'from_employee_id');
    }

    public function points()
    {
        return $this->hasMany(Point::class);
    }

    public function aiScores()
    {
        return $this->hasMany(AiScore::class);
    }

    public function recommendations()
    {
        return $this->hasMany(Recommendation::class);
    }
}
