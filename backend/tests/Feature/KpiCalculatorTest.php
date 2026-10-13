<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\Enrollment;
use App\Models\Goal;
use App\Models\JobPosition;
use App\Models\Kpi;
use App\Models\KpiMeasurement;
use App\Models\Lesson;
use App\Models\Progress;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\KpiCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KpiCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $admin;
    private Employee $employee;
    private KpiCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->admin = User::factory()->create();
        $this->employee = $this->employee('EMP-001');
        $this->calculator = app(KpiCalculator::class);
    }

    public function test_goal_progress_is_weighted_and_ignores_draft_and_cancelled_goals(): void
    {
        $kpi = $this->kpi('goals.progress');
        $this->assertNull($this->calculator->valueFor($kpi, $this->employee));

        $half = $this->goal('active', 60);
        $half->updates()->create(['employee_id' => $this->employee->id, 'progress_percent' => 20]);
        $half->updates()->create(['employee_id' => $this->employee->id, 'progress_percent' => 50]);
        $this->goal('completed', 40);
        $this->goal('draft', 100);
        $this->goal('cancelled', 100);

        // (50 x 60 + 100 x 40) / 100
        $this->assertSame(70.0, $this->calculator->valueFor($kpi, $this->employee));
        $this->assertSame(50.0, $this->calculator->valueFor($this->kpi('goals.completed'), $this->employee));
    }

    public function test_goal_progress_counts_goals_equally_when_none_has_a_weight(): void
    {
        $this->goal('active', 0)->updates()->create(['employee_id' => $this->employee->id, 'progress_percent' => 30]);
        $this->goal('active', 0)->updates()->create(['employee_id' => $this->employee->id, 'progress_percent' => 60]);
        $this->goal('active', 0);

        $this->assertSame(30.0, $this->calculator->valueFor($this->kpi('goals.progress'), $this->employee));
    }

    public function test_competency_average_level(): void
    {
        $kpi = $this->kpi('competency.avg_level');
        $this->assertNull($this->calculator->valueFor($kpi, $this->employee));

        $category = CompetencyCategory::create(['name' => 'Technical', 'description' => '']);
        foreach ([3, 4] as $index => $level) {
            $competency = Competency::create(['competency_category_id' => $category->id, 'name' => 'Skill '.$index, 'is_active' => true]);
            EmployeeCompetency::create(['employee_id' => $this->employee->id, 'competency_id' => $competency->id, 'proficiency_level' => $level]);
        }

        $this->assertSame(3.5, $this->calculator->valueFor($kpi, $this->employee));
    }

    public function test_learning_sources_exclude_dropped_enrollments(): void
    {
        $courses = $this->kpi('learning.courses_completed');
        $lessons = $this->kpi('learning.lessons_completed');
        $this->assertNull($this->calculator->valueFor($courses, $this->employee));
        $this->assertNull($this->calculator->valueFor($lessons, $this->employee));

        [$done, $doneLessons] = $this->courseWithLessons('Done', 1);
        [$started, $startedLessons] = $this->courseWithLessons('Started', 3);
        [$dropped] = $this->courseWithLessons('Dropped', 5);

        $completed = $this->enroll($done, 'completed');
        $inProgress = $this->enroll($started, 'in_progress');
        $this->enroll($dropped, 'dropped');

        Progress::create(['enrollment_id' => $completed->id, 'lesson_id' => $doneLessons[0]->id, 'is_completed' => true]);
        Progress::create(['enrollment_id' => $inProgress->id, 'lesson_id' => $startedLessons[0]->id, 'is_completed' => false]);

        $this->assertSame(50.0, $this->calculator->valueFor($courses, $this->employee));
        // 1 completed lesson out of 1 + 3
        $this->assertSame(25.0, $this->calculator->valueFor($lessons, $this->employee));
    }

    public function test_attendance_rate_counts_late_as_attended_and_ignores_excused(): void
    {
        $kpi = $this->kpi('training.attendance_rate');
        $this->assertNull($this->calculator->valueFor($kpi, $this->employee));

        $training = Training::create(['title' => 'Safety', 'description' => '', 'trainer' => 'Trainer', 'location' => 'HQ', 'is_mandatory' => true]);
        foreach (['present', 'late', 'absent', 'excused'] as $status) {
            $session = TrainingSession::create(['training_id' => $training->id, 'start_time' => now()->subDay(), 'end_time' => now(), 'capacity' => 20, 'status' => 'completed']);
            Attendance::create(['training_session_id' => $session->id, 'employee_id' => $this->employee->id, 'status' => $status]);
        }

        $this->assertSame(66.67, $this->calculator->valueFor($kpi, $this->employee));
    }

    public function test_recalculate_keeps_one_row_per_period_and_removes_it_when_data_is_gone(): void
    {
        $kpi = $this->kpi('goals.progress');
        $goal = Goal::withoutEvents(fn () => $this->goal('active', 0));

        $this->calculator->recalculate($kpi, $this->employee);
        $this->calculator->recalculate($kpi, $this->employee);

        $measurement = KpiMeasurement::sole();
        $this->assertSame('0.00', $measurement->measured_value);
        $this->assertTrue($measurement->measured_at->equalTo(now()->startOfMonth()));

        Goal::withoutEvents(fn () => $goal->update(['status' => 'completed']));
        $this->calculator->recalculate($kpi, $this->employee);
        $this->assertSame('100.00', KpiMeasurement::sole()->measured_value);

        Goal::withoutEvents(fn () => $goal->delete());
        $this->calculator->recalculate($kpi, $this->employee);
        $this->assertDatabaseCount('kpi_measurements', 0);
    }

    public function test_data_points_distinguishes_no_checkins_from_a_measured_zero(): void
    {
        $kpi = $this->kpi('goals.progress');
        $goal = Goal::withoutEvents(fn () => $this->goal('active', 0));

        // A goal exists but nobody checked in: the 0 carries zero data points.
        $this->calculator->recalculate($kpi, $this->employee);
        $measurement = KpiMeasurement::sole();
        $this->assertSame('0.00', $measurement->measured_value);
        $this->assertSame(0, $measurement->data_points);

        // A real check-in at 0% keeps the value but now counts as data.
        $goal->updates()->create(['employee_id' => $this->employee->id, 'progress_percent' => 0]);
        $this->calculator->recalculate($kpi, $this->employee);
        $measurement = KpiMeasurement::sole();
        $this->assertSame('0.00', $measurement->measured_value);
        $this->assertSame(1, $measurement->data_points);
    }

    public function test_recalculate_leaves_manual_and_inactive_kpis_alone(): void
    {
        $this->goal('completed', 0);
        $manual = Kpi::create(['name' => 'Manual', 'target_value' => 10, 'frequency' => 'monthly', 'is_active' => true]);
        $inactive = $this->kpi('goals.progress', ['is_active' => false]);

        $this->calculator->recalculate($manual, $this->employee);
        $this->calculator->recalculate($inactive, $this->employee);

        $this->assertDatabaseCount('kpi_measurements', 0);
    }

    public function test_backfill_covers_only_the_kpi_department(): void
    {
        $other = Department::create(['name' => 'Sales', 'code' => 'SAL']);
        $outsider = $this->employee('EMP-002', $other);
        $this->goal('completed', 0);
        $this->goal('completed', 0, $outsider);

        $this->calculator->backfill($this->kpi('goals.progress', ['department_id' => $this->department->id]));
        $this->assertSame([$this->employee->id], KpiMeasurement::pluck('employee_id')->all());

        $this->calculator->backfill($this->kpi('goals.completed'));
        $this->assertSame(3, KpiMeasurement::count());
    }

    private function kpi(string $source, array $overrides = []): Kpi
    {
        return Kpi::create([
            'name' => $source,
            'target_value' => 80,
            'frequency' => 'monthly',
            'source' => $source,
            'is_active' => true,
            ...$overrides,
        ]);
    }

    private function employee(string $code, ?Department $department = null): Employee
    {
        return Employee::create([
            'user_id' => User::factory()->create()->id,
            'department_id' => ($department ?? $this->department)->id,
            'job_position_id' => $this->position->id,
            'employee_code' => $code,
            'hire_date' => now()->toDateString(),
            'status' => 'active',
        ]);
    }

    private function goal(string $status, float $weight, ?Employee $employee = null): Goal
    {
        return Goal::create([
            'title' => 'Goal',
            'employee_id' => ($employee ?? $this->employee)->id,
            'manager_id' => $this->admin->id,
            'created_by' => $this->admin->id,
            'status' => $status,
            'weight' => $weight,
        ]);
    }

    private function courseWithLessons(string $title, int $lessonCount): array
    {
        $course = Course::create(['title' => $title, 'description' => '', 'category' => 'General', 'duration_minutes' => 60, 'is_published' => true, 'created_by' => $this->admin->id]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Module', 'order_index' => 1]);
        $lessons = [];
        for ($index = 1; $index <= $lessonCount; $index++) {
            $lessons[] = Lesson::create(['course_module_id' => $module->id, 'title' => 'Lesson '.$index, 'order_index' => $index]);
        }

        return [$course, $lessons];
    }

    private function enroll(Course $course, string $status): Enrollment
    {
        return Enrollment::create(['employee_id' => $this->employee->id, 'course_id' => $course->id, 'status' => $status, 'enrolled_at' => now()]);
    }
}
