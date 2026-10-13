<?php

namespace App\Providers;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Badge;
use App\Models\CareerDevelopmentPlan;
use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\Enrollment;
use App\Models\Evaluation;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use App\Models\Feedback;
use App\Models\Goal;
use App\Models\GoalAssignee;
use App\Models\GoalUpdate;
use App\Models\JobPosition;
use App\Models\Kpi;
use App\Models\KpiMeasurement;
use App\Models\Lesson;
use App\Models\Notification;
use App\Models\PerformanceCycle;
use App\Models\PerformanceImprovementPlan;
use App\Models\PerformanceReview;
use App\Models\Point;
use App\Models\Progress;
use App\Models\Recognition;
use App\Models\RecognitionCategory;
use App\Models\Recommendation;
use App\Models\ReviewAssessor;
use App\Models\SuccessionPosition;
use App\Models\SuccessorPool;
use App\Models\TrainerProfile;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use App\Observers\AuditLogObserver;
use App\Observers\KpiSourceObserver;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [];

    public function boot(): void
    {
        $models = [
            Badge::class,
            CareerDevelopmentPlan::class,
            Competency::class,
            CompetencyCategory::class,
            Course::class,
            CourseModule::class,
            Department::class,
            Employee::class,
            EmployeeCompetency::class,
            Enrollment::class,
            Evaluation::class,
            Exam::class,
            ExamAttempt::class,
            ExamQuestion::class,
            Feedback::class,
            Goal::class,
            GoalAssignee::class,
            GoalUpdate::class,
            JobPosition::class,
            Kpi::class,
            KpiMeasurement::class,
            Lesson::class,
            Notification::class,
            PerformanceCycle::class,
            PerformanceImprovementPlan::class,
            PerformanceReview::class,
            Point::class,
            Progress::class,
            Recognition::class,
            RecognitionCategory::class,
            Recommendation::class,
            ReviewAssessor::class,
            SuccessionPosition::class,
            SuccessorPool::class,
            TrainerProfile::class,
            Training::class,
            TrainingSession::class,
            User::class,
        ];

        foreach ($models as $model) {
            $model::observe(AuditLogObserver::class);
        }

        $kpiSources = [
            Attendance::class,
            Competency::class,
            Course::class,
            CourseModule::class,
            Employee::class,
            EmployeeCompetency::class,
            Enrollment::class,
            Goal::class,
            GoalUpdate::class,
            Lesson::class,
            Progress::class,
            Training::class,
            TrainingSession::class,
        ];

        foreach ($kpiSources as $model) {
            $model::observe(KpiSourceObserver::class);
        }
    }
}
