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
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KpiAutoCalculationTest extends TestCase
{
    use RefreshDatabase;

    private Department $engineering;
    private JobPosition $position;
    private User $admin;
    private string $adminToken;
    private Employee $alice;
    private Employee $bob;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->engineering = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->engineering->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->adminToken = $this->admin->createToken('api')->plainTextToken;
        $this->alice = $this->employee('EMP-001');
        $this->bob = $this->employee('EMP-002');
    }

    public function test_creating_a_sourced_kpi_backfills_employees_who_have_data(): void
    {
        $this->goal($this->alice, 'completed');

        $kpiId = $this->as($this->adminToken)->postJson('/api/kpis', [
            'name' => 'Goal delivery',
            'target_value' => 80,
            'frequency' => 'monthly',
            'source' => 'goals.progress',
        ])->assertCreated()->json('id');

        $this->assertSame(['100.00'], KpiMeasurement::where('kpi_id', $kpiId)->pluck('measured_value')->all());
        $this->assertSame($this->alice->id, KpiMeasurement::sole()->employee_id);
    }

    public function test_goal_update_changes_the_kpi_and_the_cached_list(): void
    {
        $kpi = $this->kpi('goals.progress');
        $goal = $this->goal($this->alice, 'active');
        $this->assertSame('0.00', KpiMeasurement::sole()->measured_value);

        $this->as($this->adminToken)->getJson('/api/kpis')
            ->assertOk()
            ->assertJsonPath('data.0.current_average', 0)
            ->assertJsonPath('data.0.current_count', 1);

        $this->as($this->adminToken)->postJson('/api/goals/'.$goal->id.'/updates', [
            'progress_percent' => 40,
            'note' => 'Halfway there',
        ])->assertCreated();

        $this->assertSame('40.00', KpiMeasurement::sole()->measured_value);
        $this->as($this->adminToken)->getJson('/api/kpis')
            ->assertOk()
            ->assertJsonPath('data.0.current_average', 40);

        // Archiving the goal takes it out of the KPI input, so the measurement goes.
        $this->as($this->adminToken)->postJson('/api/goals/'.$goal->id.'/archive')->assertOk();
        $this->assertDatabaseCount('kpi_measurements', 0);
        $this->assertTrue($kpi->fresh()->isSourced());
    }

    public function test_marking_attendance_updates_the_attendance_kpi(): void
    {
        $this->kpi('training.attendance_rate');
        $training = Training::create(['title' => 'Safety', 'description' => '', 'trainer' => 'Trainer', 'location' => 'HQ', 'is_mandatory' => true]);
        $sessions = collect([1, 2])->map(fn () => TrainingSession::create([
            'training_id' => $training->id, 'start_time' => now()->subDay(), 'end_time' => now(), 'capacity' => 20, 'status' => 'completed',
        ]));

        $mark = fn (TrainingSession $session, string $status) => $this->as($this->adminToken)
            ->postJson('/api/training-sessions/'.$session->id.'/attendance', ['employee_id' => $this->alice->id, 'status' => $status])
            ->assertCreated();

        $mark($sessions[0], 'present');
        $this->assertSame('100.00', KpiMeasurement::sole()->measured_value);

        $mark($sessions[1], 'absent');
        $this->assertSame('50.00', KpiMeasurement::sole()->measured_value);

        // Correcting a mark updates the same period row rather than adding one.
        $mark($sessions[1], 'late');
        $this->assertSame('100.00', KpiMeasurement::sole()->measured_value);

        // Archiving a session takes its attendance out of the KPI input.
        $this->as($this->adminToken)->postJson('/api/training-sessions/'.$sessions[0]->id.'/archive')->assertOk();
        $this->as($this->adminToken)->postJson('/api/training-sessions/'.$sessions[1]->id.'/archive')->assertOk();
        $this->assertDatabaseCount('kpi_measurements', 0);
    }

    public function test_completing_lessons_and_adding_a_lesson_move_the_learning_kpis(): void
    {
        $lessons = $this->kpi('learning.lessons_completed');
        $courses = $this->kpi('learning.courses_completed');
        $course = Course::create(['title' => 'Onboarding', 'description' => '', 'category' => 'General', 'duration_minutes' => 60, 'is_published' => true, 'created_by' => $this->admin->id]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Module', 'order_index' => 1]);
        $first = Lesson::create(['course_module_id' => $module->id, 'title' => 'One', 'order_index' => 1]);
        Lesson::create(['course_module_id' => $module->id, 'title' => 'Two', 'order_index' => 2]);

        $this->as($this->adminToken)->postJson('/api/learning/enroll', [
            'employee_id' => $this->alice->id,
            'course_id' => $course->id,
        ])->assertCreated();
        $enrollment = Enrollment::sole();
        $value = fn (Kpi $kpi) => KpiMeasurement::where('kpi_id', $kpi->id)->sole()->measured_value;

        $this->assertSame('0.00', $value($lessons));
        $this->assertSame('0.00', $value($courses));

        $this->as($this->adminToken)->postJson('/api/learning/complete-lesson', [
            'enrollment_id' => $enrollment->id,
            'lesson_id' => $first->id,
        ])->assertCreated();
        $this->assertSame('50.00', $value($lessons));

        // A new lesson makes the course longer for everyone already enrolled.
        Lesson::create(['course_module_id' => $module->id, 'title' => 'Three', 'order_index' => 3]);
        $this->assertSame('33.33', $value($lessons));
    }

    public function test_kpi_for_another_department_is_not_touched(): void
    {
        $sales = Department::create(['name' => 'Sales', 'code' => 'SAL']);
        $this->kpi('goals.progress', ['department_id' => $sales->id]);

        $this->goal($this->alice, 'completed');

        $this->assertDatabaseCount('kpi_measurements', 0);
    }

    public function test_employee_sees_only_their_own_measurements(): void
    {
        $this->bob->user->assignRole('Employee');
        $bobToken = $this->bob->user->createToken('api')->plainTextToken;
        $kpi = $this->kpi('goals.progress');
        $this->goal($this->alice, 'completed');
        $bobsGoal = $this->goal($this->bob, 'active');
        $bobsGoal->updates()->create(['employee_id' => $this->bob->id, 'progress_percent' => 25]);

        $this->as($bobToken)->getJson('/api/kpis')
            ->assertOk()
            ->assertJsonPath('data.0.latest_measurement.measured_value', '25.00')
            ->assertJsonPath('data.0.measurements_count', 1)
            ->assertJsonPath('summary.measured', 1)
            ->assertJsonMissingPath('data.0.current_average');

        $this->as($bobToken)->getJson('/api/kpis/'.$kpi->id)
            ->assertOk()
            ->assertJsonCount(1, 'measurements')
            ->assertJsonPath('measurements.0.employee_id', $this->bob->id);

        $this->as($this->adminToken)->getJson('/api/kpis/'.$kpi->id)
            ->assertOk()
            ->assertJsonCount(2, 'measurements')
            ->assertJsonPath('current_period_start', now()->startOfMonth()->toJSON());

        // A user with no employee profile sees no one's values.
        $outsider = User::factory()->create();
        $outsider->assignRole('Employee');
        $this->as($outsider->createToken('api')->plainTextToken)->getJson('/api/kpis/'.$kpi->id)
            ->assertOk()
            ->assertJsonCount(0, 'measurements');
    }

    public function test_admin_can_recalculate_a_sourced_kpi_but_not_a_manual_one(): void
    {
        $kpi = $this->kpi('goals.completed');
        Goal::withoutEvents(fn () => $this->goal($this->alice, 'completed'));
        $this->assertDatabaseCount('kpi_measurements', 0);

        $this->as($this->adminToken)->postJson('/api/kpis/'.$kpi->id.'/recalculate')
            ->assertOk()
            ->assertJsonPath('measurements.0.measured_value', '100.00');

        $manual = Kpi::create(['name' => 'Manual', 'target_value' => 10, 'frequency' => 'monthly', 'is_active' => true]);
        $this->as($this->adminToken)->postJson('/api/kpis/'.$manual->id.'/recalculate')->assertUnprocessable();

        $this->bob->user->assignRole('Employee');
        $this->as($this->bob->user->createToken('api')->plainTextToken)
            ->postJson('/api/kpis/'.$kpi->id.'/recalculate')
            ->assertForbidden();
    }

    public function test_a_new_period_starts_for_everyone_on_the_first_read(): void
    {
        $this->kpi('goals.progress');
        $this->goal($this->alice, 'completed');
        $this->goal($this->bob, 'completed');
        $this->assertSame(2, KpiMeasurement::count());

        // Next month, and nobody has changed anything yet.
        $this->travelTo(now()->addMonth()->startOfMonth()->addDays(2));

        $this->as($this->adminToken)->getJson('/api/kpis')
            ->assertOk()
            ->assertJsonPath('data.0.current_average', 100)
            ->assertJsonPath('data.0.current_count', 2);
        $this->assertSame(2, KpiMeasurement::where('measured_at', now()->startOfMonth())->count());
        $this->assertSame(4, KpiMeasurement::count());

        // A second read finds the period already started and adds nothing.
        $this->as($this->adminToken)->getJson('/api/kpis')->assertOk();
        $this->assertSame(4, KpiMeasurement::count());
    }

    public function test_frequency_of_a_sourced_kpi_is_fixed(): void
    {
        $kpi = $this->kpi('goals.progress');

        $this->as($this->adminToken)->putJson('/api/kpis/'.$kpi->id, ['frequency' => 'quarterly'])->assertUnprocessable();
        $this->as($this->adminToken)->putJson('/api/kpis/'.$kpi->id, ['frequency' => 'monthly', 'name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('name', 'Renamed');

        $manual = Kpi::create(['name' => 'Manual', 'target_value' => 10, 'frequency' => 'monthly', 'is_active' => true]);
        $this->as($this->adminToken)->putJson('/api/kpis/'.$manual->id, ['frequency' => 'quarterly'])
            ->assertOk()
            ->assertJsonPath('frequency', 'quarterly');
    }

    public function test_narrowing_the_department_drops_values_outside_it(): void
    {
        $sales = Department::create(['name' => 'Sales', 'code' => 'SAL']);
        $kpi = $this->kpi('goals.progress');
        $this->goal($this->alice, 'completed');
        $this->goal($this->bob, 'completed');
        $this->bob->update(['department_id' => $sales->id]);
        $this->assertSame(2, KpiMeasurement::count());

        $this->as($this->adminToken)->putJson('/api/kpis/'.$kpi->id, ['department_id' => $this->engineering->id])->assertOk();

        $this->assertSame([$this->alice->id], KpiMeasurement::pluck('employee_id')->all());
        $this->as($this->adminToken)->getJson('/api/kpis')->assertOk()->assertJsonPath('data.0.current_count', 1);
    }

    public function test_moving_department_moves_the_employee_between_kpis(): void
    {
        $sales = Department::create(['name' => 'Sales', 'code' => 'SAL']);
        $engineeringKpi = $this->kpi('goals.progress', ['department_id' => $this->engineering->id]);
        $salesKpi = $this->kpi('goals.progress', ['department_id' => $sales->id]);
        $this->goal($this->alice, 'completed');
        $this->assertSame([$engineeringKpi->id], KpiMeasurement::pluck('kpi_id')->all());

        $this->alice->update(['department_id' => $sales->id]);

        $this->assertSame([$salesKpi->id], KpiMeasurement::pluck('kpi_id')->all());
    }

    public function test_deleting_a_training_or_a_competency_recalculates(): void
    {
        $attendance = $this->kpi('training.attendance_rate');
        $proficiency = $this->kpi('competency.avg_level');
        $value = fn (Kpi $kpi) => KpiMeasurement::where('kpi_id', $kpi->id)->sole()->measured_value;

        foreach (['present', 'absent'] as $status) {
            $training = Training::create(['title' => 'Training '.$status, 'description' => '', 'trainer' => 'Trainer', 'location' => 'HQ', 'is_mandatory' => true]);
            $session = TrainingSession::create(['training_id' => $training->id, 'start_time' => now()->subDay(), 'end_time' => now(), 'capacity' => 20, 'status' => 'completed']);
            Attendance::create(['training_session_id' => $session->id, 'employee_id' => $this->alice->id, 'status' => $status]);
        }
        $this->assertSame('50.00', $value($attendance));
        $training->delete();
        $this->assertSame('100.00', $value($attendance));

        $category = CompetencyCategory::create(['name' => 'Technical', 'description' => '']);
        foreach ([4, 2] as $level) {
            $competency = Competency::create(['competency_category_id' => $category->id, 'name' => 'Skill '.$level, 'is_active' => true]);
            EmployeeCompetency::create(['employee_id' => $this->alice->id, 'competency_id' => $competency->id, 'proficiency_level' => $level]);
        }
        $this->assertSame('3.00', $value($proficiency));
        $competency->delete();
        $this->assertSame('4.00', $value($proficiency));
    }

    /**
     * The guard remembers the first authenticated user for the rest of a
     * test, so drop it before a request made as someone else.
     */
    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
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

    private function employee(string $code): Employee
    {
        return Employee::create([
            'user_id' => User::factory()->create()->id,
            'department_id' => $this->engineering->id,
            'job_position_id' => $this->position->id,
            'employee_code' => $code,
            'hire_date' => now()->toDateString(),
            'status' => 'active',
        ]);
    }

    private function goal(Employee $employee, string $status): Goal
    {
        return Goal::create([
            'title' => 'Goal',
            'employee_id' => $employee->id,
            'manager_id' => $this->admin->id,
            'created_by' => $this->admin->id,
            'status' => $status,
            'weight' => 0,
        ]);
    }
}
