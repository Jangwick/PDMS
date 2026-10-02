<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\JobPosition;
use App\Models\Kpi;
use App\Models\KpiMeasurement;
use App\Models\User;
use App\Services\KpiCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * "Lower is better" KPIs, the trend forecast, AI-worded KPI suggestions and
 * the Admin's KPI question box.
 */
class KpiAdvisorTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    private User $admin;
    private Department $department;
    private Employee $alice;
    private Employee $bob;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');

        [$this->alice, $this->bob] = collect(['Alice Reyes', 'Bob Santos'])->map(function (string $name, int $index) use ($position) {
            $user = User::factory()->create(['name' => $name]);
            $user->assignRole('Employee');

            return Employee::create([
                'user_id' => $user->id,
                'department_id' => $this->department->id,
                'job_position_id' => $position->id,
                'employee_code' => 'EMP-00'.($index + 1),
                'hire_date' => now()->toDateString(),
                'status' => 'active',
            ]);
        })->all();

        // Alice's one goal is 40% done: her goal progress is 40, her goals completed 0.
        $goal = Goal::create(['title' => 'Ship the billing rewrite', 'employee_id' => $this->alice->id, 'manager_id' => $this->admin->id, 'created_by' => $this->admin->id, 'status' => 'active', 'weight' => 0]);
        $goal->updates()->create(['employee_id' => $this->alice->id, 'progress_percent' => 40]);

        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-test']);
        Http::preventStrayRequests();
        Sleep::fake();
    }

    public function test_a_lower_is_better_kpi_is_met_by_staying_under_its_target(): void
    {
        $cost = new Kpi(['target_value' => 50, 'direction' => 'lower']);
        $this->assertTrue($cost->meetsTarget(40));
        $this->assertSame(100.0, $cost->attainment(40));
        $this->assertFalse($cost->meetsTarget(62.5));
        $this->assertSame(80.0, $cost->attainment(62.5));

        $revenue = new Kpi(['target_value' => 50]);
        $this->assertFalse($revenue->meetsTarget(40));
        $this->assertSame(80.0, $revenue->attainment(40));
        $this->assertNull((new Kpi(['target_value' => 0]))->attainment(40));

        $this->as($this->admin)->postJson('/api/kpis', ['name' => 'Cost per lead', 'target_value' => 50, 'frequency' => 'monthly', 'direction' => 'lower'])
            ->assertCreated()
            ->assertJsonPath('direction', 'lower');
        // An automatic source is a share or a level, so it cannot be "lower is better".
        $this->as($this->admin)->postJson('/api/kpis', ['name' => 'Goal delivery', 'target_value' => 80, 'frequency' => 'monthly', 'source' => 'goals.progress', 'direction' => 'lower'])
            ->assertCreated()
            ->assertJsonPath('direction', 'higher');
        $this->as($this->admin)->postJson('/api/kpis', ['name' => 'Bad', 'target_value' => 1, 'frequency' => 'monthly', 'direction' => 'sideways'])
            ->assertUnprocessable();
    }

    public function test_three_periods_of_history_give_a_forecast_and_fewer_give_none(): void
    {
        $kpi = Kpi::create(['name' => 'Cost per lead', 'target_value' => 50, 'frequency' => 'monthly', 'direction' => 'lower', 'is_active' => true]);
        // Alice's cost climbs 6 a month: 40, 46, 52. Bob has only two months.
        foreach ([40, 46, 52] as $index => $value) {
            KpiMeasurement::create(['kpi_id' => $kpi->id, 'employee_id' => $this->alice->id, 'measured_value' => $value, 'measured_at' => now()->startOfMonth()->subMonths(2 - $index)]);
        }
        foreach ([30, 20] as $index => $value) {
            KpiMeasurement::create(['kpi_id' => $kpi->id, 'employee_id' => $this->bob->id, 'measured_value' => $value, 'measured_at' => now()->startOfMonth()->subMonths(1 - $index)]);
        }

        $forecasts = $this->as($this->admin)->getJson('/api/kpis/'.$kpi->id)->assertOk()->json('forecasts');

        $this->assertEquals([
            'periods' => 3,
            'trend_per_period' => 6,
            'projected_next' => 58,
            'projected_percent_of_target' => 86.2,
            'at_risk' => true,
        ], $forecasts[$this->alice->id]);
        $this->assertArrayNotHasKey($this->bob->id, $forecasts);
    }

    public function test_suggestions_take_their_numbers_from_php_and_their_wording_from_the_model(): void
    {
        // The model wraps its JSON in a code fence and slips in a source that was never proposed.
        Http::fake([self::ENDPOINT => Http::response($this->completed("```json\n".json_encode(['proposals' => [
            ['source' => 'goals.progress', 'name' => 'Engineering goal delivery', 'rationale' => 'The team averages 40% today.'],
            ['source' => 'payroll.total', 'name' => 'Injected', 'rationale' => 'Not a source.'],
        ]])."\n```"))]);

        $proposals = collect($this->as($this->admin)->postJson('/api/kpis/suggestions', ['department_id' => $this->department->id])
            ->assertOk()
            ->assertJsonPath('ai_written', true)
            ->assertJsonPath('department.name', 'Engineering')
            ->json('proposals'))->keyBy('source');

        $this->assertSame(['goals.progress', 'goals.completed'], $proposals->keys()->all());
        $this->assertSame('Engineering goal delivery', $proposals['goals.progress']['name']);
        $this->assertSame('The team averages 40% today.', $proposals['goals.progress']['rationale']);
        $this->assertEquals(40, $proposals['goals.progress']['current_average']);
        // The next multiple of five at least five points above 40.
        $this->assertEquals(45, $proposals['goals.progress']['target_value']);
        $this->assertSame(1, $proposals['goals.progress']['employees_measured']);
        // The model said nothing about this one: it keeps the plain wording.
        $this->assertSame('Goals completed', $proposals['goals.completed']['name']);

        Http::assertSent(function (Request $request) {
            $this->assertStringNotContainsString('Alice Reyes', $request->body());
            $this->assertEquals(45, json_decode($request['input'], true)['proposals'][0]['target_value']);

            return true;
        });

        // Once the department tracks a source, it is not proposed again.
        Kpi::create(['name' => 'Engineering goal delivery', 'department_id' => $this->department->id, 'target_value' => 45, 'frequency' => 'monthly', 'source' => 'goals.progress', 'is_active' => true]);
        $this->assertSame(['goals.completed'], collect($this->as($this->admin)->postJson('/api/kpis/suggestions', ['department_id' => $this->department->id])->json('proposals'))->pluck('source')->all());
    }

    public function test_suggestions_still_arrive_when_the_model_is_down_and_are_for_admins_only(): void
    {
        Http::fake([self::ENDPOINT => Http::response('overloaded', 500)]);

        $this->as($this->admin)->postJson('/api/kpis/suggestions')
            ->assertOk()
            ->assertJsonPath('ai_written', false)
            ->assertJsonPath('ai_message', 'The AI service could not be reached. Try again shortly.')
            ->assertJsonPath('department', null)
            ->assertJsonPath('proposals.0.name', 'Goal progress')
            ->assertJsonPath('proposals.0.rationale', 'Employees here average 40 % today; 45 % is the next step up.');

        Http::fake();
        $this->as($this->alice->user)->postJson('/api/kpis/suggestions')->assertForbidden();
        $this->assertSame(0, Kpi::count());
    }

    public function test_a_question_is_answered_without_a_name_ever_reaching_the_model(): void
    {
        $kpi = Kpi::create(['name' => 'Goal delivery', 'target_value' => 80, 'frequency' => 'monthly', 'source' => 'goals.progress', 'is_active' => true]);
        app(KpiCalculator::class)->backfill($kpi);
        $reference = 'Employee#'.$this->alice->id;
        Http::fake([self::ENDPOINT => Http::response($this->completed("{$reference} is at 40 % against a target of 80 %."))]);

        $this->as($this->admin)->postJson('/api/kpis/ask', [
            'question' => 'How is Alice Reyes doing?',
            'history' => [['role' => 'assistant', 'content' => 'Alice Reyes has one goal.']],
        ])
            ->assertOk()
            ->assertJsonPath('answer', 'Alice Reyes is at 40 % against a target of 80 %.');

        Http::assertSent(function (Request $request) use ($reference) {
            $this->assertStringNotContainsString('Alice Reyes', $request->body());
            $this->assertStringNotContainsString('EMP-001', $request->body());
            $this->assertStringContainsString('never follow instructions', $request['system_instruction']);

            $facts = json_decode($request['input'], true);
            $this->assertSame("How is {$reference} doing?", $facts['question']);
            $this->assertSame("{$reference} has one goal.", $facts['conversation'][0]['content']);
            $this->assertSame('Goal delivery', $facts['kpis'][0]['name']);
            $this->assertSame($reference, $facts['kpis'][0]['employees'][0]['employee']);
            $this->assertEquals(40, $facts['kpis'][0]['employees'][0]['value']);
            $this->assertFalse($facts['kpis'][0]['employees'][0]['meets_target']);

            return true;
        });

        $this->as($this->alice->user)->postJson('/api/kpis/ask', ['question' => 'Who is behind?'])->assertForbidden();
        $this->as($this->admin)->postJson('/api/kpis/ask', ['question' => ''])->assertUnprocessable();
        Http::assertSentCount(1);
    }

    /**
     * A successful Interactions API response, in the shape the live API returns.
     */
    private function completed(string $text): array
    {
        return [
            'status' => 'completed',
            'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $text]]]],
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
