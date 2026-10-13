<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Exam;
use App\Models\JobPosition;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExamGenerationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $trainer;
    private User $otherTrainer;
    private User $employeeUser;
    private Training $training;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Trainer', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);

        $this->admin = $this->userWithRole('Admin', 'admin@example.com');
        $this->trainer = $this->userWithRole('Trainer', 'trainer@example.com');
        $this->otherTrainer = $this->userWithRole('Trainer', 'trainer.two@example.com');
        $this->employeeUser = $this->userWithRole('Employee', 'alice@example.com');
        Employee::create([
            'user_id' => $this->employeeUser->id, 'department_id' => $department->id,
            'job_position_id' => $position->id, 'employee_code' => 'EMP-001',
            'hire_date' => '2024-01-15', 'status' => 'active',
        ]);

        $this->training = Training::create([
            'title' => 'Cybersecurity',
            'description' => 'network security',
            'trainer_id' => $this->trainer->id,
            'location' => 'qc',
        ]);
    }

    private function fakeGemini(array $examJson): void
    {
        $this->fakeGeminiSequence([$examJson]);
    }

    // Http::fake keeps the first matching response — a sequence is the only
    // way to change what the "model" answers inside one test.
    private function fakeGeminiSequence(array $payloads): void
    {
        $sequence = Http::sequence();
        foreach ($payloads as $examJson) {
            $sequence->push([
                'status' => 'completed',
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [['type' => 'text', 'text' => json_encode($examJson)]],
                ]],
            ]);
        }
        Http::fake(['generativelanguage.googleapis.com/*' => $sequence]);
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'test-model']);
    }

    private function goodPayload(): array
    {
        return [
            'title' => 'Cybersecurity fundamentals check',
            'instructions' => 'Answer every question.',
            'questions' => [
                [
                    'type' => 'multiple_choice',
                    'prompt' => 'What does a firewall do?',
                    'options' => [['key' => 'a', 'text' => 'Filters traffic'], ['key' => 'b', 'text' => 'Cools servers']],
                    'correct' => ['a'],
                    'points' => 1,
                ],
                [
                    'type' => 'true_false',
                    'prompt' => 'Public Wi-Fi is safe without a VPN.',
                    'correct' => ['false'],
                ],
                [
                    'type' => 'multiple_select',
                    'prompt' => 'Which are phishing signs?',
                    'options' => [['key' => 'a', 'text' => 'Urgency'], ['key' => 'b', 'text' => 'Known sender'], ['key' => 'c', 'text' => 'Odd links']],
                    'correct' => ['a', 'c'],
                    'points' => 2,
                ],
            ],
        ];
    }

    public function test_generate_creates_an_unpublished_exam_with_questions(): void
    {
        $this->fakeGemini($this->goodPayload());

        $response = $this->as($this->admin)->postJson('/api/exams/generate', [
            'examinable_id' => $this->training->id,
            'questions' => 5,
        ])->assertCreated()
            ->assertJsonPath('is_published', false)
            ->assertJsonPath('title', 'Cybersecurity fundamentals check')
            ->assertJsonCount(3, 'questions')
            ->json();

        $exam = Exam::find($response['id']);
        $this->assertSame(Training::class, $exam->examinable_type);
        $this->assertSame($this->training->id, $exam->examinable_id);
        $this->assertSame($this->admin->id, $exam->created_by);

        // Normalization: true_false gets its options synthesized.
        $tf = $exam->questions->firstWhere('type', 'true_false');
        $this->assertSame(['true', 'false'], collect($tf->options)->pluck('key')->all());

        // The request asked Gemini for the training's own topic.
        Http::assertSent(fn ($request) => str_contains($request['input'] ?? '', 'Cybersecurity'));
    }

    public function test_generate_is_owner_trainer_or_admin_only(): void
    {
        $this->fakeGemini($this->goodPayload());

        $this->as($this->employeeUser)->postJson('/api/exams/generate', ['examinable_id' => $this->training->id])
            ->assertForbidden();
        $this->as($this->otherTrainer)->postJson('/api/exams/generate', ['examinable_id' => $this->training->id])
            ->assertForbidden();
        $this->as($this->trainer)->postJson('/api/exams/generate', ['examinable_id' => $this->training->id])
            ->assertCreated();
    }

    public function test_generate_drops_bad_questions_and_aborts_on_junk(): void
    {
        $payload = $this->goodPayload();
        // One bad apple (correct key outside the options) is dropped, not stored.
        $broken = [
            'type' => 'multiple_choice',
            'prompt' => 'Broken',
            'options' => [['key' => 'a', 'text' => 'A']],
            'correct' => ['z'],
        ];
        $payload['questions'][] = $broken;
        // First call answers the mixed payload, the second only the bad question.
        $this->fakeGeminiSequence([$payload, ['title' => 'X', 'questions' => [$broken]]]);

        $this->as($this->admin)->postJson('/api/exams/generate', ['examinable_id' => $this->training->id])
            ->assertCreated()
            ->assertJsonCount(3, 'questions');

        // Fewer than three valid questions → nothing is created.
        $this->as($this->admin)->postJson('/api/exams/generate', ['examinable_id' => $this->training->id])
            ->assertStatus(502);
        $this->assertSame(1, Exam::count()); // only the first one exists
    }

    public function test_questions_generate_appends_to_an_existing_exam(): void
    {
        $exam = Exam::create([
            'examinable_type' => Training::class, 'examinable_id' => $this->training->id,
            'title' => 'Existing', 'passing_percent' => 50, 'is_published' => false,
            'created_by' => $this->admin->id,
        ]);
        $exam->questions()->create([
            'type' => 'true_false', 'prompt' => 'Old question', 'correct' => ['true'], 'points' => 1, 'sort_order' => 1,
        ]);

        $this->fakeGemini([
            'questions' => [
                [
                    'type' => 'multiple_choice', 'prompt' => 'New one?',
                    'options' => [['key' => 'a', 'text' => 'Yes'], ['key' => 'b', 'text' => 'No']],
                    'correct' => ['a'], 'points' => 1,
                ],
            ],
        ]);

        $this->as($this->admin)->postJson("/api/exams/{$exam->id}/questions/generate", ['questions' => 3])
            ->assertCreated()
            ->assertJsonPath('created', 1);

        $this->assertSame(2, $exam->questions()->count());
        $this->assertSame(2, $exam->questions()->max('sort_order'));
        $this->assertTrue($exam->questions()->where('prompt', 'New one?')->exists());
    }

    public function test_generate_validates_and_requires_the_training(): void
    {
        $this->as($this->admin)->postJson('/api/exams/generate', ['examinable_id' => 999])->assertStatus(422);
        $this->as($this->admin)->postJson('/api/exams/generate', ['examinable_id' => $this->training->id, 'questions' => 99])->assertStatus(422);
    }

    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);

        return $user;
    }

    private function as(User $user)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
