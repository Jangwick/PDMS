<?php

namespace Tests\Feature;

use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\JobPosition;
use App\Models\MlPrediction;
use App\Models\SuccessionPosition;
use App\Models\SuccessorPool;
use App\Models\User;
use App\Services\AiEngineService;
use App\Services\Ml\MlDriver;
use App\Services\Ml\MlPredictor;
use App\Services\ReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Phase 6 pipeline: a labelled CSV is trained into committed artifacts, the
 * predictor serves them, the driver picks ml vs rules, the Admin endpoints
 * expose the metrics, and every surfaced suggestion lands in ml_predictions.
 *
 * Fixtures are self-contained: the CSV + artifacts live in a unique temp dir
 * (never the real ml/) and FeatureBuilder is shimmed only while the parallel
 * workstream hasn't landed it — when the real class exists the shim stays out.
 */
class MlPipelineTest extends TestCase
{
    use RefreshDatabase;

    private string $mlPath;
    private string $csvPath;
    private User $admin;
    private User $employeeUser;
    private Employee $employee;
    private Department $department;
    private JobPosition $position;

    /**
     * Give FeatureBuilder a fixed vector. The container instance override
     * works whether or not the parallel workstream's real builder has
     * landed, and keeps the predicted labels deterministic.
     */
    private function shimFeatures(array $vector): void
    {
        $this->app->instance(\App\Services\Ml\FeatureBuilder::class, new class($vector) {
            public function __construct(private array $vector) {}

            public function forEmployee($employee, $asOf = null): array
            {
                return $this->vector;
            }
        });
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->mlPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pdms-ml-'.bin2hex(random_bytes(6));
        mkdir($this->mlPath.DIRECTORY_SEPARATOR.'datasets', 0777, true);
        mkdir($this->mlPath.DIRECTORY_SEPARATOR.'models', 0777, true);
        $this->csvPath = $this->mlPath.DIRECTORY_SEPARATOR.'datasets'.DIRECTORY_SEPARATOR.'fixture.csv';
        file_put_contents($this->csvPath, $this->fixtureCsv());

        Config::set('ai.ml_path', $this->mlPath);
        Config::set('ai.driver', null);
        MlPredictor::flushCache();

        foreach (['Employee', 'Admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->admin = $this->userWithRole('Admin', 'admin@example.com');
        $this->employeeUser = $this->userWithRole('Employee', 'employee@example.com');
        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => 'EMP-ML1',
            'hire_date' => '2021-06-01',
            'status' => 'active',
        ]);
    }

    protected function tearDown(): void
    {
        MlPredictor::flushCache();
        $this->rmDir($this->mlPath);
        parent::tearDown();
    }

    public function test_training_writes_versioned_artifacts_and_metrics(): void
    {
        $this->train('m1')->assertExitCode(0);

        $models = $this->mlPath.DIRECTORY_SEPARATOR.'models';
        $this->assertFileExists($models.DIRECTORY_SEPARATOR.'m1-v1.rbx');
        $this->assertFileExists($models.DIRECTORY_SEPARATOR.'m1-v1.metrics.json');

        $metrics = json_decode(file_get_contents($models.DIRECTORY_SEPARATOR.'m1-v1.metrics.json'), true);
        $this->assertSame('m1', $metrics['model']);
        $this->assertSame('m1-v1', $metrics['version']);
        $this->assertSame('fixture.csv', $metrics['dataset']);
        $this->assertSame(239, $metrics['rows']); // 240 lines minus the row with an empty m1 label
        $this->assertSame('80/20 stratified', $metrics['split']);
        $this->assertSame('5-fold', $metrics['cv']);
        $this->assertSame(42, $metrics['seed']);
        $this->assertContains($metrics['algorithm'], ['random_forest', 'logistic_regression']);
        $this->assertGreaterThanOrEqual(0.75, $metrics['accuracy']);
        $this->assertGreaterThanOrEqual(0.70, $metrics['macro']['f1']);
        $this->assertArrayHasKey('precision', $metrics['macro']);
        $this->assertArrayHasKey('recall', $metrics['macro']);
        $this->assertCount(3, $metrics['labels']);
        $this->assertCount(3, $metrics['per_class']);
        $this->assertCount(3, $metrics['confusion']);
        $this->assertCount(3, $metrics['confusion'][0]);
        $this->assertNotEmpty($metrics['class_balance']);
        $this->assertArrayHasKey('department', $metrics['categorical_encodings']);
        $this->assertArrayHasKey('position_level', $metrics['categorical_encodings']);
        $this->assertSame('rubix/ml', $metrics['library']);
        $this->assertNotEmpty($metrics['rubix_version']);
        $this->assertNotEmpty($metrics['trained_at']);

        $manifest = json_decode(file_get_contents($models.DIRECTORY_SEPARATOR.'manifest.json'), true);
        $this->assertSame('m1-v1', $manifest['m1']['active']);
        $this->assertSame(['m1-v1'], $manifest['m1']['versions']);

        // A second run bumps the version and keeps the first in history.
        $this->train('m1')->assertExitCode(0);
        $manifest = json_decode(file_get_contents($models.DIRECTORY_SEPARATOR.'manifest.json'), true);
        $this->assertSame('m1-v2', $manifest['m1']['active']);
        $this->assertSame(['m1-v1', 'm1-v2'], $manifest['m1']['versions']);
        $this->assertFileExists($models.DIRECTORY_SEPARATOR.'m1-v2.rbx');
    }

    public function test_predictor_serves_the_committed_model(): void
    {
        $this->train('m1');
        MlPredictor::flushCache();

        $this->assertTrue(MlPredictor::isAvailable('m1'));
        $this->assertFalse(MlPredictor::isAvailable('m2'));
        $this->assertSame('m1-v1', MlPredictor::modelVersion('m1'));

        $result = MlPredictor::predict('m1', $this->strongVector());

        $this->assertContains($result['label'], ['not_ready', 'high_potential', 'ready']);
        $this->assertSame('ready', $result['label']);
        $this->assertEqualsWithDelta(1.0, array_sum($result['probabilities']), 0.01);
        $this->assertSame('m1-v1', $result['model_version']);
        $this->assertGreaterThanOrEqual(0.75, $result['accuracy']);
        $this->assertNotEmpty($result['top_features']);
        $this->assertArrayHasKey('feature', $result['top_features'][0]);
        $this->assertArrayHasKey('importance', $result['top_features'][0]);
    }

    public function test_predict_rejects_malformed_features(): void
    {
        $this->train('m1');
        MlPredictor::flushCache();

        $missing = $this->strongVector();
        unset($missing['attendance_rate']);
        try {
            MlPredictor::predict('m1', $missing);
            $this->fail('missing numeric key did not throw');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('attendance_rate', $e->getMessage());
        }

        $nonNumeric = $this->strongVector();
        $nonNumeric['competency_avg'] = 'high';
        try {
            MlPredictor::predict('m1', $nonNumeric);
            $this->fail('non-numeric value did not throw');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('competency_avg', $e->getMessage());
        }

        $badCategorical = $this->strongVector();
        $badCategorical['department'] = 4;
        try {
            MlPredictor::predict('m1', $badCategorical);
            $this->fail('non-string categorical did not throw');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('department', $e->getMessage());
        }
    }

    public function test_driver_resolution_explicit_and_auto(): void
    {
        Config::set('ai.driver', 'rules');
        $this->assertSame('rules', MlDriver::driver());

        Config::set('ai.driver', 'ml');
        $this->assertSame('ml', MlDriver::driver());

        // Auto: no artifacts → rules with a notice.
        Config::set('ai.driver', null);
        $this->assertSame('rules', MlDriver::driver());
        $this->assertNotEmpty(MlDriver::notice());

        // Auto: a committed artifact → ml.
        $this->train('m1');
        MlPredictor::flushCache();
        $this->assertSame('ml', MlDriver::driver());
        $this->assertNull(MlDriver::notice());
    }

    public function test_ai_models_endpoint_is_admin_gated_and_returns_metrics(): void
    {
        $this->train('m1');
        MlPredictor::flushCache();

        $this->actingAs($this->employeeUser)
            ->getJson('/api/ai-models')
            ->assertForbidden();

        $response = $this->actingAs($this->admin)
            ->getJson('/api/ai-models')
            ->assertOk();

        $response->assertJsonPath('driver', 'ml')
            ->assertJsonPath('models.0.key', 'm1')
            ->assertJsonPath('models.0.name', 'Readiness classifier')
            ->assertJsonPath('models.0.version', 'm1-v1')
            ->assertJsonPath('models.0.dataset.name', 'fixture.csv')
            ->assertJsonPath('models.0.dataset.rows', 239)
            ->assertJsonPath('models.0.split', '80/20 stratified')
            ->assertJsonPath('models.0.cv', '5-fold')
            ->assertJsonPath('models.0.seed', 42);

        $model = $response->json('models.0');
        foreach (['algorithm', 'accuracy', 'macro', 'per_class', 'confusion', 'labels', 'feature_importances', 'usage', 'rubix_version', 'trained_at'] as $key) {
            $this->assertArrayHasKey($key, $model);
        }
        $this->assertGreaterThanOrEqual(0.75, $model['accuracy']);
        $this->assertCount(3, $model['labels']);
        $this->assertCount(3, $model['per_class']);
    }

    public function test_predictions_endpoint_paginates_and_reports_follow_rate(): void
    {
        MlPrediction::create([
            'employee_id' => $this->employee->id,
            'model' => 'm1',
            'model_version' => 'm1-v1',
            'predicted_label' => 'ready',
            'probabilities' => ['ready' => 0.8],
            'top_features' => [],
            'followed' => true,
        ]);
        MlPrediction::create([
            'employee_id' => $this->employee->id,
            'model' => 'm2',
            'model_version' => 'm2-v1',
            'predicted_label' => 'on_track',
            'probabilities' => ['on_track' => 0.7],
            'top_features' => [],
            'followed' => false,
        ]);
        MlPrediction::create([
            'employee_id' => null,
            'model' => 'm1',
            'model_version' => 'm1-v1',
            'predicted_label' => 'not_ready',
            'probabilities' => ['not_ready' => 0.9],
            'top_features' => [],
            'followed' => null,
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/ai-models/predictions')
            ->assertOk();

        $this->assertSame(3, $response->json('total'));
        $this->assertSame(0.5, $response->json('followed_rate')); // 1 of 2 decided
        $this->assertSame('m1', $response->json('data.0.model')); // latest first
        $this->assertSame($this->employeeUser->name, $response->json('data.1.employee.name'));

        $this->actingAs($this->employeeUser)
            ->getJson('/api/ai-models/predictions')
            ->assertForbidden();
    }

    public function test_readiness_recalculation_logs_the_m1_suggestion(): void
    {
        $this->train('m1');
        MlPredictor::flushCache();
        $this->shimFeatures($this->weakVector());

        $basis = app(ReadinessService::class)->calculate($this->employee, $this->position);

        $this->assertSame('not_ready', $basis['level']);
        $this->assertSame('not_ready', $basis['ml']['level']);
        $this->assertSame('m1-v1', $basis['ml']['model_version']);
        $this->assertArrayHasKey('rule_level', $basis);
        $this->assertNotEquals($basis['rule_level'], $basis['level']); // rules said high_potential for a sparse record

        $row = MlPrediction::where('employee_id', $this->employee->id)->where('model', 'm1')->latest('id')->first();
        $this->assertNotNull($row);
        $this->assertSame('m1-v1', $row->model_version);
        $this->assertSame('not_ready', $row->predicted_label);
        $this->assertIsArray($row->probabilities);
        $this->assertNull($row->followed);
    }

    public function test_update_readiness_marks_whether_the_suggestion_was_followed(): void
    {
        $this->train('m1');
        MlPredictor::flushCache();
        $this->shimFeatures($this->weakVector());

        $successionPosition = SuccessionPosition::create([
            'job_position_id' => $this->position->id,
            'is_critical' => true,
            'status' => 'active',
            'urgency' => 'medium',
        ]);
        $successor = SuccessorPool::create([
            'succession_position_id' => $successionPosition->id,
            'employee_id' => $this->employee->id,
            'readiness_level' => 'not_ready',
            'status' => 'active',
            'added_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/successors/{$successor->id}/recalculate-readiness")
            ->assertOk();

        $prediction = MlPrediction::where('model', 'm1')->latest('id')->firstOrFail();
        $this->assertNull($prediction->followed);

        // Picking the suggested level → the suggestion was followed.
        $this->actingAs($this->admin)
            ->putJson("/api/successors/{$successor->id}/readiness", ['readiness_level' => 'not_ready'])
            ->assertOk();
        $this->assertTrue($prediction->fresh()->followed);

        // Overriding it (with a reason, as the endpoint requires) → not followed.
        $this->actingAs($this->admin)
            ->putJson("/api/successors/{$successor->id}/readiness", [
                'readiness_level' => 'ready',
                'override_reason' => 'Panel interview went well.',
            ])
            ->assertOk();
        $this->assertFalse($prediction->fresh()->followed);
    }

    public function test_analyze_adds_driver_and_logs_the_m2_suggestion(): void
    {
        $this->train('m2');
        MlPredictor::flushCache();
        $this->shimFeatures($this->weakVector());

        // A proficiency below 3 makes analyze() emit a training recommendation —
        // the item attention_risk should push to the front.
        $category = CompetencyCategory::create(['name' => 'Technical', 'description' => 'x']);
        $competency = Competency::create([
            'competency_category_id' => $category->id,
            'name' => 'Laravel',
            'description' => 'x',
            'proficiency_levels' => ['a', 'b', 'c'],
            'is_active' => true,
        ]);
        EmployeeCompetency::create([
            'employee_id' => $this->employee->id,
            'competency_id' => $competency->id,
            'proficiency_level' => 2,
            'assessed_at' => now(),
            'assessed_by' => $this->admin->id,
            'notes' => null,
        ]);

        $result = app(AiEngineService::class)->analyze($this->employee->fresh());

        $this->assertSame('ml', $result['driver']);
        $this->assertSame('needs_attention', $result['ml']['band']);
        $this->assertTrue($result['ml']['attention_risk']);
        $this->assertSame('m2-v1', $result['ml']['model_version']);
        $this->assertGreaterThanOrEqual(0.75, $result['ml']['accuracy']);
        $this->assertSame('training', $result['recommendations'][0]->type);

        $this->assertDatabaseHas('ml_predictions', [
            'employee_id' => $this->employee->id,
            'model' => 'm2',
            'model_version' => 'm2-v1',
            'predicted_label' => 'needs_attention',
        ]);
    }

    public function test_rules_driver_keeps_ml_out_and_writes_no_rows(): void
    {
        $this->train('m1');
        MlPredictor::flushCache();
        Config::set('ai.driver', 'rules');
        $this->shimFeatures($this->weakVector());

        $basis = app(ReadinessService::class)->calculate($this->employee, $this->position);

        $this->assertArrayNotHasKey('ml', $basis);
        $this->assertSame(0, MlPrediction::count());
    }

    // ---- helpers -----------------------------------------------------------

    private function train(string $model)
    {
        return $this->artisan('pdms:ml-train', [
            'model' => $model,
            '--dataset' => $this->csvPath,
        ]);
    }

    /** Matches the ready cluster of the fixture CSV. */
    private function strongVector(): array
    {
        return [
            'competency_avg' => 4.7,
            'position_fit' => 88.0,
            'skills_avg' => 4.5,
            'goal_completion_pct' => 95.0,
            'kpi_attainment_pct' => 92.0,
            'trainings_attended' => 5,
            'exams_passed' => 3,
            'exams_taken' => 3,
            'courses_completed' => 2,
            'recognitions_received' => 4,
            'attendance_rate' => 97.0,
            'late_count' => 0,
            'unexcused_absences' => 0,
            'leave_days' => 1,
            'tenure_months' => 60,
            'department' => 'Engineering',
            'position_level' => 'senior',
        ];
    }

    /** Matches the not_ready / needs_attention cluster of the fixture CSV. */
    private function weakVector(): array
    {
        return [
            'competency_avg' => 1.2,
            'position_fit' => 18.0,
            'skills_avg' => 1.1,
            'goal_completion_pct' => 22.0,
            'kpi_attainment_pct' => 25.0,
            'trainings_attended' => 1,
            'exams_passed' => 0,
            'exams_taken' => 2,
            'courses_completed' => 0,
            'recognitions_received' => 0,
            'attendance_rate' => 63.0,
            'late_count' => 8,
            'unexcused_absences' => 3,
            'leave_days' => 4,
            'tenure_months' => 8,
            'department' => 'Engineering',
            'position_level' => 'junior',
        ];
    }

    /**
     * ~240 labelled rows in three separable clusters on competency_avg +
     * attendance_rate + goal_completion_pct. m1 label = readiness_level,
     * m2 label = next_performance_band. One row has no m1 label and one has
     * no m2 label to prove per-model label skipping (hence 242 lines total).
     */
    private function fixtureCsv(): string
    {
        srand(7); // fixture values are identical on every run
        $depts = ['Engineering', 'HR', 'Sales'];
        $rows = ['employee_code,cycle,source,competency_avg,position_fit,skills_avg,goal_completion_pct,kpi_attainment_pct,trainings_attended,exams_passed,exams_taken,courses_completed,recognitions_received,attendance_rate,late_count,unexcused_absences,leave_days,tenure_months,department,position_level,readiness_level,next_performance_band'];

        for ($i = 0; $i < 240; $i++) {
            $c = $i % 3;
            if ($c === 2) {
                [$comp, $att, $goal, $level, $label, $band] = [4.0 + rand(0, 10) / 10, 92 + rand(0, 8), 80 + rand(0, 20), 'senior', 'ready', 'strong'];
            } elseif ($c === 1) {
                [$comp, $att, $goal, $level, $label, $band] = [2.9 + rand(0, 9) / 10, 80 + rand(0, 11), 55 + rand(0, 24), 'mid', 'high_potential', 'on_track'];
            } else {
                [$comp, $att, $goal, $level, $label, $band] = [1.0 + rand(0, 14) / 10, 60 + rand(0, 19), 20 + rand(0, 34), 'junior', 'not_ready', 'needs_attention'];
            }

            // Two rows exercise the empty-label skip path (one per model).
            if ($i === 0) {
                $label = '';
            }
            if ($i === 1) {
                $band = '';
            }

            $rows[] = implode(',', [
                'E'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), '2025', 'synthetic',
                round($comp, 2), round($comp * 18 + rand(-5, 5), 1), round($comp + rand(-5, 5) / 10, 2),
                $goal, $goal + rand(-5, 5), rand(1, 6), rand(0, 4), rand(2, 5), rand(0, 4), rand(0, 5),
                $att, rand(0, $c === 0 ? 8 : 2), rand(0, $c === 0 ? 3 : 0), rand(0, 5), rand(6, 120),
                $depts[$i % 3], $level, $label, $band,
            ]);
        }

        return implode("\n", $rows)."\n";
    }

    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);

        return $user;
    }

    private function rmDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.DIRECTORY_SEPARATOR.$item;
            is_dir($path) ? $this->rmDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
