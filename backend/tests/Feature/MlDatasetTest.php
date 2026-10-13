<?php

namespace Tests\Feature;

use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\EmployeeSkill;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Goal;
use App\Models\JobPosition;
use App\Models\Kpi;
use App\Models\KpiMeasurement;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Models\PositionQualification;
use App\Models\Recognition;
use App\Models\Skill;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\SuccessionPosition;
use App\Models\SuccessorPool;
use App\Models\User;
use App\Models\WorkforceRecord;
use App\Services\Ml\FeatureBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class MlDatasetTest extends TestCase
{
    use RefreshDatabase;

    private string $datasetsDir;

    protected function setUp(): void
    {
        parent::setUp();

        // Commands write to PDMS_ML_DATASETS_DIR — point them at a throwaway
        // dir so tests never touch the committed ml/datasets/.
        $this->datasetsDir = storage_path('framework/testing/ml-datasets-'.uniqid());
        mkdir($this->datasetsDir, 0755, true);
        $_ENV['PDMS_ML_DATASETS_DIR'] = $this->datasetsDir;
        $_SERVER['PDMS_ML_DATASETS_DIR'] = $this->datasetsDir;
        putenv('PDMS_ML_DATASETS_DIR='.$this->datasetsDir);
    }

    protected function tearDown(): void
    {
        putenv('PDMS_ML_DATASETS_DIR');
        unset($_ENV['PDMS_ML_DATASETS_DIR'], $_SERVER['PDMS_ML_DATASETS_DIR']);
        foreach (glob($this->datasetsDir.'/*') ?: [] as $file) {
            unlink($file);
        }
        is_dir($this->datasetsDir) && rmdir($this->datasetsDir);

        parent::tearDown();
    }

    public function test_feature_builder_returns_all_17_features_with_right_types(): void
    {
        Carbon::setTestNow('2026-10-01 12:00:00');
        [$employee, $position] = $this->employeeWithData();
        $asOf = Carbon::parse('2026-06-30');

        $features = app(FeatureBuilder::class)->forEmployee($employee, $asOf);

        $this->assertSame(FeatureBuilder::FEATURES, array_keys($features));

        $numeric = array_diff(FeatureBuilder::FEATURES, ['department', 'position_level']);
        foreach ($numeric as $key) {
            $this->assertIsNumeric($features[$key], "{$key} should be numeric");
        }
        $this->assertIsString($features['department']);
        $this->assertIsString($features['position_level']);

        // Fixture maths: 2 competencies (3,5) → 4; skills (2,4) → 3;
        // 1 of 2 goals completed → 50; KPI 8 of target 10 → 80;
        // workforce avg rate (90+100)/2 → 95, lates 3, unexcused 1, leave 2.
        $this->assertSame(4.0, $features['competency_avg']);
        $this->assertSame(100, $features['position_fit']); // the one qualification is met
        $this->assertSame(3.0, $features['skills_avg']);
        $this->assertSame(50.0, $features['goal_completion_pct']);
        $this->assertSame(80.0, $features['kpi_attainment_pct']);
        $this->assertSame(1, $features['trainings_attended']);
        $this->assertSame(1, $features['exams_passed']);
        $this->assertSame(2, $features['exams_taken']);
        $this->assertSame(1, $features['courses_completed']);
        $this->assertSame(1, $features['recognitions_received']);
        $this->assertSame(95.0, $features['attendance_rate']);
        $this->assertSame(3, $features['late_count']);
        $this->assertSame(1, $features['unexcused_absences']);
        $this->assertSame(2, $features['leave_days']);
        $this->assertSame(17, $features['tenure_months']); // 2025-01-10 → 2026-06-30
        $this->assertSame('Engineering', $features['department']);
        $this->assertSame('Mid', $features['position_level']);
    }

    public function test_feature_builder_defaults_missing_data_to_zero(): void
    {
        $user = User::factory()->create();
        $department = Department::create(['name' => 'Ops', 'code' => 'OPS']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Operator', 'code' => 'OP', 'level' => 'Junior']);
        $employee = Employee::create([
            'user_id' => $user->id,
            'department_id' => $department->id,
            'job_position_id' => $position->id,
            'employee_code' => 'EMPTY1',
            'hire_date' => '2026-09-01',
            'status' => 'active',
        ]);

        $features = app(FeatureBuilder::class)->forEmployee($employee);

        foreach (array_diff(FeatureBuilder::FEATURES, ['department', 'position_level', 'tenure_months']) as $key) {
            $this->assertSame(0, is_int($features[$key]) ? $features[$key] : (int) $features[$key], "{$key} should be 0");
        }
        $this->assertIsInt($features['tenure_months']);
        $this->assertSame('Ops', $features['department']);
        $this->assertSame('Junior', $features['position_level']);
    }

    public function test_dataset_command_writes_one_row_per_employee_per_closed_cycle(): void
    {
        Carbon::setTestNow('2026-10-01 12:00:00');
        [$employee] = $this->employeeWithData();
        $admin = User::factory()->create();

        $closed = PerformanceCycle::create([
            'name' => 'H1 2026', 'start_date' => '2026-01-01', 'end_date' => '2026-06-30',
            'status' => 'closed', 'created_by' => $admin->id,
        ]);
        $next = PerformanceCycle::create([
            'name' => 'H2 2026', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
            'status' => 'active', 'created_by' => $admin->id,
        ]);
        PerformanceReview::create([
            'performance_cycle_id' => $next->id, 'employee_id' => $employee->id,
            'manager_id' => $admin->id, 'status' => 'completed', 'overall_score' => 85,
        ]);
        SuccessorPool::create([
            'succession_position_id' => SuccessionPosition::create(['job_position_id' => $employee->job_position_id])->id,
            'employee_id' => $employee->id, 'readiness_level' => 'high_potential', 'status' => 'active',
            'basis_calculated_at' => '2026-06-15 10:00:00',
        ]);

        $this->artisan('pdms:ml-dataset')->assertSuccessful();

        $path = $this->datasetsDir.'/employee-features.csv';
        $this->assertFileExists($path);
        $lines = array_map('str_getcsv', file($path));
        $this->assertSame(FeatureBuilder::HEADER, $lines[0]);
        $this->assertCount(2, $lines); // header + 1 row

        $row = array_combine($lines[0], $lines[1]);
        $this->assertSame($employee->employee_code, $row['employee_code']);
        $this->assertSame('H1 2026', $row['cycle']);
        $this->assertSame('real', $row['source']);
        $this->assertSame('high_potential', $row['readiness_level']);
        $this->assertSame('strong', $row['next_performance_band']);
        $this->assertSame('95', $row['attendance_rate']);
    }

    public function test_synthesize_is_deterministic_per_seed_and_covers_all_classes(): void
    {
        $this->artisan('pdms:ml-synthesize', ['--rows' => 120, '--seed' => 7])->assertSuccessful();
        $first = file_get_contents($this->datasetsDir.'/synthetic-v1.csv');

        $this->artisan('pdms:ml-synthesize', ['--rows' => 120, '--seed' => 7])->assertSuccessful();
        $this->assertSame($first, file_get_contents($this->datasetsDir.'/synthetic-v1.csv'));

        $this->artisan('pdms:ml-synthesize', ['--rows' => 120, '--seed' => 8])->assertSuccessful();
        $this->assertNotSame($first, file_get_contents($this->datasetsDir.'/synthetic-v1.csv'));

        $lines = array_map('str_getcsv', file($this->datasetsDir.'/synthetic-v1.csv'));
        $this->assertSame(FeatureBuilder::HEADER, $lines[0]);
        $this->assertCount(121, $lines);

        $rows = array_slice($lines, 1);
        $readiness = array_count_values(array_column($rows, 20));
        $bands = array_count_values(array_column($rows, 21));
        foreach (['ready', 'high_potential', 'not_ready'] as $class) {
            $this->assertArrayHasKey($class, $readiness);
            $this->assertGreaterThanOrEqual(6, $readiness[$class], "readiness {$class} under 5%");
        }
        foreach (['needs_attention', 'on_track', 'strong'] as $class) {
            $this->assertArrayHasKey($class, $bands);
            $this->assertGreaterThanOrEqual(6, $bands[$class], "band {$class} under 5%");
        }
        $this->assertContains('synthetic', array_unique(array_column($rows, 2)));
    }

    public function test_import_rejects_bad_header_and_accepts_contract_file(): void
    {
        $bad = $this->datasetsDir.'/bad.csv';
        file_put_contents($bad, "a,b,c\n1,2,3\n");
        $this->artisan('pdms:ml-import', ['file' => $bad])->assertFailed();

        $good = $this->datasetsDir.'/external.csv';
        $goodRow = array_fill(0, count(FeatureBuilder::HEADER), '1');
        $goodRow[0] = 'EXT-1';
        $goodRow[18] = 'HR';
        $goodRow[19] = 'Mid';
        $goodRow[20] = 'ready';
        $goodRow[21] = 'on_track';
        file_put_contents($good, implode(',', FeatureBuilder::HEADER)."\n".implode(',', $goodRow)."\n");

        $this->artisan('pdms:ml-import', ['file' => $good])->assertSuccessful();
        $this->assertFileExists($this->datasetsDir.'/external.csv');
        $this->assertSame(file_get_contents($good), file_get_contents($this->datasetsDir.'/external.csv'));

        // A label outside the class set is rejected.
        $badLabel = $this->datasetsDir.'/bad-label.csv';
        $row = $goodRow;
        $row[20] = 'super_ready';
        file_put_contents($badLabel, implode(',', FeatureBuilder::HEADER)."\n".implode(',', $row)."\n");
        $this->artisan('pdms:ml-import', ['file' => $badLabel])->assertFailed();
    }

    /**
     * One employee with a row in every feature source, so the assertions
     * above can check the real SQL paths rather than the zero defaults.
     */
    private function employeeWithData(): array
    {
        $user = User::factory()->create();
        $manager = User::factory()->create();
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create([
            'department_id' => $department->id, 'title' => 'Engineer', 'code' => 'ENGR',
            'level' => 'Mid',
        ]);
        $employee = Employee::create([
            'user_id' => $user->id, 'department_id' => $department->id,
            'job_position_id' => $position->id, 'employee_code' => 'EMP-T1',
            'hire_date' => '2025-01-10', 'status' => 'active',
        ]);

        $category = CompetencyCategory::create(['name' => 'Technical']);
        $competency = Competency::create(['name' => 'Welding', 'competency_category_id' => $category->id, 'is_active' => true]);
        EmployeeCompetency::create(['employee_id' => $employee->id, 'competency_id' => $competency->id, 'proficiency_level' => 3]);
        $competency2 = Competency::create(['name' => 'Safety', 'competency_category_id' => $category->id, 'is_active' => true]);
        EmployeeCompetency::create(['employee_id' => $employee->id, 'competency_id' => $competency2->id, 'proficiency_level' => 5]);

        $skill = Skill::create(['competency_id' => $competency->id, 'name' => 'Arc welding']);
        EmployeeSkill::create(['employee_id' => $employee->id, 'skill_id' => $skill->id, 'level' => 2, 'evidence' => 'seen']);
        $skill2 = Skill::create(['competency_id' => $competency->id, 'name' => 'TIG welding']);
        EmployeeSkill::create(['employee_id' => $employee->id, 'skill_id' => $skill2->id, 'level' => 4, 'evidence' => 'seen']);

        // One auto-verifiable qualification, met → fit 100.
        PositionQualification::create([
            'job_position_id' => $position->id, 'type' => 'competency',
            'competency_id' => $competency->id, 'min_level' => 2, 'is_required' => true, 'weight' => 1,
        ]);

        Goal::create(['title' => 'Done', 'employee_id' => $employee->id, 'manager_id' => $manager->id, 'created_by' => $manager->id, 'status' => 'completed']);
        Goal::create(['title' => 'Open', 'employee_id' => $employee->id, 'manager_id' => $manager->id, 'created_by' => $manager->id, 'status' => 'active']);

        $kpi = Kpi::create(['name' => 'Output', 'target_value' => 10, 'direction' => 'higher', 'is_active' => true, 'source' => 'manual']);
        KpiMeasurement::create(['kpi_id' => $kpi->id, 'employee_id' => $employee->id, 'measured_value' => 8, 'measured_at' => '2026-06-01']);

        $training = Training::create(['title' => 'Safety drills']);
        $session = TrainingSession::create(['training_id' => $training->id, 'start_time' => '2026-03-01 09:00:00', 'end_time' => '2026-03-01 17:00:00']);
        Attendance::create(['training_session_id' => $session->id, 'employee_id' => $employee->id, 'status' => 'present']);
        // This session is after asOf — must not count.
        $future = TrainingSession::create(['training_id' => $training->id, 'start_time' => '2026-09-01 09:00:00', 'end_time' => '2026-09-01 17:00:00']);
        Attendance::create(['training_session_id' => $future->id, 'employee_id' => $employee->id, 'status' => 'present']);

        $exam = Exam::create(['examinable_type' => $training->getMorphClass(), 'examinable_id' => $training->id, 'title' => 'Quiz', 'passing_percent' => 60]);
        ExamAttempt::create(['exam_id' => $exam->id, 'employee_id' => $employee->id, 'attempt_no' => 1, 'started_at' => '2026-03-02', 'submitted_at' => '2026-03-02', 'passed' => true, 'status' => 'graded']);
        ExamAttempt::create(['exam_id' => $exam->id, 'employee_id' => $employee->id, 'attempt_no' => 2, 'started_at' => '2026-04-02', 'submitted_at' => '2026-04-02', 'passed' => false, 'status' => 'graded']);

        $course = Course::create(['title' => 'Onboarding', 'created_by' => $manager->id]);
        Enrollment::create(['employee_id' => $employee->id, 'course_id' => $course->id, 'status' => 'completed', 'enrolled_at' => '2026-01-05', 'completed_at' => '2026-02-05']);
        $course2 = Course::create(['title' => 'Excel basics', 'created_by' => $manager->id]);
        Enrollment::create(['employee_id' => $employee->id, 'course_id' => $course2->id, 'status' => 'in_progress', 'enrolled_at' => '2026-03-05']);

        Recognition::create([
            'from_employee_id' => $employee->id, 'to_employee_id' => $employee->id,
            'title' => 'Good work', 'status' => 'approved',
            'approved_at' => '2026-05-01', 'recognized_at' => '2026-04-30',
        ]);
        Recognition::create([
            'from_employee_id' => $employee->id, 'to_employee_id' => $employee->id,
            'title' => 'Pending', 'status' => 'pending', 'recognized_at' => '2026-05-01',
        ]);

        // Two monthly HR2 records inside the 12-month window, one outside.
        foreach ([['2026-05-01', '2026-05-31', 90, 3, 1, 2], ['2026-04-01', '2026-04-30', 100, 0, 0, 0]] as [$s, $e, $rate, $late, $unexcused, $leave]) {
            WorkforceRecord::create([
                'employee_id' => $employee->id, 'period_start' => $s, 'period_end' => $e,
                'scheduled_days' => 22, 'days_present' => 21, 'attendance_rate' => $rate,
                'late_count' => $late, 'unexcused_absences' => $unexcused, 'leave_days' => $leave,
                'source' => 'hr2_api',
            ]);
        }
        WorkforceRecord::create([
            'employee_id' => $employee->id, 'period_start' => '2025-04-01', 'period_end' => '2025-04-30',
            'scheduled_days' => 22, 'days_present' => 10, 'attendance_rate' => 10,
            'late_count' => 20, 'unexcused_absences' => 9, 'leave_days' => 0, 'source' => 'hr2_api',
        ]);

        return [$employee->fresh(), $position];
    }
}
