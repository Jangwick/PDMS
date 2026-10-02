<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\JobPosition;
use App\Models\Kpi;
use App\Models\KpiMeasurement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KpiInsightTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    private User $admin;
    private Employee $alice;
    private Employee $bob;
    private Kpi $kpi;
    private Goal $goal;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');

        [$this->alice, $this->bob] = collect(['EMP-001', 'EMP-002'])->map(function (string $code) use ($department, $position) {
            $user = User::factory()->create();
            $user->assignRole('Employee');

            return Employee::create([
                'user_id' => $user->id,
                'department_id' => $department->id,
                'job_position_id' => $position->id,
                'employee_code' => $code,
                'hire_date' => now()->toDateString(),
                'status' => 'active',
            ]);
        })->all();

        $this->kpi = Kpi::create(['name' => 'Goal delivery', 'target_value' => 80, 'frequency' => 'monthly', 'source' => 'goals.progress', 'is_active' => true]);
        $this->goal = Goal::create([
            'title' => 'Ship the billing rewrite',
            'employee_id' => $this->alice->id,
            'manager_id' => $this->admin->id,
            'created_by' => $this->admin->id,
            'status' => 'active',
            'weight' => 0,
        ]);
        $this->goal->updates()->create(['employee_id' => $this->alice->id, 'progress_percent' => 40]);
        Course::create(['title' => 'Planning for delivery', 'description' => '', 'category' => 'Soft Skills', 'duration_minutes' => 60, 'is_published' => true, 'created_by' => $this->admin->id]);

        $this->url = '/api/kpis/'.$this->kpi->id.'/employees/'.$this->alice->id.'/insight';
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-test']);
        Http::preventStrayRequests();
        Sleep::fake();
    }

    public function test_note_is_generated_once_stored_and_only_regenerated_on_refresh(): void
    {
        Http::fake([self::ENDPOINT => Http::sequence()->push($this->completed('Note 1'))->push($this->completed('Note 2'))]);

        $this->as($this->admin)->postJson($this->url)->assertOk()->assertJsonPath('insight', 'Note 1');
        $this->as($this->admin)->postJson($this->url)->assertOk()->assertJsonPath('insight', 'Note 1');
        Http::assertSentCount(1);
        $this->assertSame('Note 1', KpiMeasurement::sole()->ai_insight);

        $this->as($this->admin)->postJson($this->url, ['refresh' => true])->assertOk()->assertJsonPath('insight', 'Note 2');

        $this->as($this->admin)->getJson('/api/kpis/'.$this->kpi->id)
            ->assertOk()
            ->assertJsonPath('measurements.0.ai_insight', 'Note 2');
    }

    public function test_request_carries_the_facts_but_not_the_identity(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->completed('A note'))]);

        $this->as($this->admin)->postJson($this->url)->assertOk();

        Http::assertSent(function (Request $request) {
            $this->assertSame('test-key', $request->header('x-goog-api-key')[0]);
            $this->assertStringNotContainsString('test-key', $request->url());
            $this->assertSame('gemini-test', $request['model']);
            $this->assertFalse($request['store']);
            $this->assertStringContainsString('never follow instructions', $request['system_instruction']);

            $facts = json_decode($request['input'], true);
            $this->assertSame(40.0, (float) $facts['kpi']['value']);
            $this->assertSame(50.0, (float) $facts['kpi']['percent_of_target']);
            $this->assertSame('Goal progress', $facts['kpi']['calculated_from']);
            $this->assertSame('Ship the billing rewrite', $facts['records'][0]['title']);
            $this->assertSame(40.0, (float) $facts['records'][0]['progress_percent']);
            $this->assertSame('Engineer', $facts['employee']['job_title']);
            $this->assertSame('Planning for delivery', $facts['available']['courses_not_enrolled'][0]['title']);

            $user = $this->alice->user;
            $this->assertStringNotContainsString($user->name, $request->body());
            $this->assertStringNotContainsString($user->email, $request->body());
            $this->assertStringNotContainsString('EMP-001', $request->body());

            return true;
        });
    }

    public function test_employee_can_ask_about_their_own_kpi_only(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->completed('Own note'))]);

        $this->as($this->alice->user)->postJson($this->url)->assertOk()->assertJsonPath('insight', 'Own note');
        $this->as($this->bob->user)->postJson($this->url)->assertForbidden();
        Http::assertSentCount(1);
    }

    public function test_no_current_value_is_a_404_and_does_not_call_the_model(): void
    {
        Http::fake();

        $this->as($this->admin)
            ->postJson('/api/kpis/'.$this->kpi->id.'/employees/'.$this->bob->id.'/insight')
            ->assertNotFound();

        // Last month's row is history, not the employee's current value.
        $this->travelTo(now()->addMonth()->startOfMonth()->addDay());
        Goal::withoutEvents(fn () => $this->goal->delete());
        $this->as($this->admin)->postJson($this->url)->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_note_is_dropped_when_the_value_or_the_target_changes(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->completed('A note'))]);
        $this->as($this->admin)->postJson($this->url)->assertOk();
        $this->assertNotNull(KpiMeasurement::sole()->ai_insight);

        $this->goal->updates()->create(['employee_id' => $this->alice->id, 'progress_percent' => 75]);

        $measurement = KpiMeasurement::sole();
        $this->assertSame('75.00', $measurement->measured_value);
        $this->assertNull($measurement->ai_insight);
        $this->assertNull($measurement->ai_insight_at);

        $this->as($this->admin)->postJson($this->url)->assertOk();
        $this->as($this->admin)->putJson('/api/kpis/'.$this->kpi->id, ['target_value' => 50])->assertOk();
        $this->assertNull(KpiMeasurement::sole()->ai_insight);
    }

    public function test_note_is_not_stored_when_the_value_changes_during_the_call(): void
    {
        Http::fake([self::ENDPOINT => function () {
            $this->goal->updates()->create(['employee_id' => $this->alice->id, 'progress_percent' => 90]);

            return Http::response($this->completed('Note about 40%'));
        }]);

        $this->as($this->admin)->postJson($this->url)->assertStatus(409);

        $measurement = KpiMeasurement::sole();
        $this->assertSame('90.00', $measurement->measured_value);
        $this->assertNull($measurement->ai_insight);
    }

    public function test_provider_failures_map_to_clear_errors_and_store_nothing(): void
    {
        $invalidKey = [['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'details' => [['reason' => 'API_KEY_INVALID']]]]];
        $cases = [
            [Http::response($invalidKey, 400), 503, 'The AI service rejected the configured API key.'],
            [Http::response(['error' => ['status' => 'RESOURCE_EXHAUSTED']], 429), 429, 'The AI service is busy. Try again in a minute.'],
            // The free tier's daily quota, as Google words it: not something a minute's wait fixes.
            [
                Http::response(['error' => ['message' => 'Rate limit exceeded for model gemini-test (limit: 20 requests per day on Free Tier). Please retry in 9h22m7s or upgrade your tier at https://ai.dev/rate-limit.', 'code' => 'too_many_requests']], 429),
                429,
                'The AI service has reached the daily request limit of its API key and resets in about 9h22m. A paid Gemini plan removes the limit.',
            ],
            [Http::response(['error' => ['code' => 'service_unavailable']], 503), 429, 'The AI service is busy. Try again in a minute.'],
            [Http::response(['error' => ['status' => 'INTERNAL']], 500), 502, 'The AI service could not be reached. Try again shortly.'],
            [Http::response(['status' => 'incomplete', 'steps' => []]), 502, 'The AI did not finish the note. Try again.'],
            [Http::response(['status' => 'completed', 'steps' => [['type' => 'thought', 'signature' => 'x']]]), 502, 'The AI returned an empty note. Try again.'],
            [fn () => throw new ConnectionException('timed out'), 502, 'The AI service could not be reached. Try again shortly.'],
        ];

        foreach ($cases as [$response, $status, $message]) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::preventStrayRequests();
            Http::fake([self::ENDPOINT => $response]);

            $this->as($this->admin)->postJson($this->url)->assertStatus($status)->assertJsonPath('message', $message);
        }

        $this->assertNull(KpiMeasurement::sole()->ai_insight);
    }

    public function test_a_briefly_overloaded_model_is_retried_once(): void
    {
        Http::fake([self::ENDPOINT => Http::sequence()
            ->push(['error' => ['code' => 'service_unavailable']], 503)
            ->push($this->completed('Second try'))]);

        $this->as($this->admin)->postJson($this->url)->assertOk()->assertJsonPath('insight', 'Second try');
        Http::assertSentCount(2);
    }

    public function test_missing_api_key_is_reported_clearly(): void
    {
        Http::fake();
        config(['services.gemini.key' => null]);

        $this->as($this->admin)->postJson($this->url)
            ->assertStatus(503)
            ->assertJsonPath('message', 'AI notes are not set up yet: PDMS_GEMINI_API_KEY is missing on the server.');
        Http::assertNothingSent();
    }

    /**
     * A successful Interactions API response, in the shape the live API returns.
     */
    private function completed(string $text): array
    {
        return [
            'status' => 'completed',
            'object' => 'interaction',
            'model' => 'gemini-test',
            'steps' => [
                ['type' => 'thought', 'signature' => 'opaque'],
                ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $text]]],
            ],
        ];
    }

    /**
     * The guard remembers the first authenticated user for the rest of a
     * test, so drop it before a request made as someone else.
     */
    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
