<?php

namespace Tests\Feature;

use App\Http\Controllers\IntegrationHubController;
use App\Models\Employee;
use App\Models\IntegrationClient;
use App\Models\IntegrationMessage;
use App\Models\WorkforceRecord;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class IntegrationHubTest extends TestCase
{
    use RefreshDatabase;

    private string $key = 'pdms_test_shared_cluster_key_1234567890';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        IntegrationClient::create([
            'name' => 'HRMS cluster (shared key)',
            'system_code' => 'cluster',
            'token_hash' => hash('sha256', $this->key),
            'abilities' => ['integration:receive', 'integration:send', 'workforce:write'],
            'is_active' => true,
        ]);
    }

    private function workforceRow(array $overrides = []): array
    {
        return [
            'employee_code' => Employee::first()->employee_code,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'scheduled_days' => 22,
            'days_present' => 21,
            'days_absent' => 1,
            ...$overrides,
        ];
    }

    public function test_both_endpoints_need_a_valid_active_key(): void
    {
        $body = ['source' => 'wfm', 'type' => 'anything', 'records' => [['a' => 1]]];

        $this->postJson('/api/integrations/receive', $body)->assertUnauthorized();
        $this->getJson('/api/integrations/send?type=employees')->assertUnauthorized();
        $this->withToken('pdms_wrong')->postJson('/api/integrations/receive', $body)->assertUnauthorized();

        IntegrationClient::where('system_code', 'cluster')->update(['is_active' => false]);
        $this->withToken($this->key)->getJson('/api/integrations/send?type=employees')->assertUnauthorized();
        $this->assertSame(0, IntegrationMessage::count());
    }

    public function test_a_key_without_the_ability_is_refused(): void
    {
        IntegrationClient::where('system_code', 'cluster')->update(['abilities' => ['integration:send']]);

        $this->withToken($this->key)
            ->postJson('/api/integrations/receive', ['source' => 'wfm', 'type' => 'x', 'records' => [['a' => 1]]])
            ->assertForbidden();
    }

    public function test_receive_applies_workforce_records_and_a_replay_does_not_duplicate(): void
    {
        $body = [
            'source' => 'WFM',
            'type' => 'workforce-records',
            'records' => [$this->workforceRow(), $this->workforceRow(['employee_code' => 'NOPE99'])],
        ];

        $this->withToken($this->key)->postJson('/api/integrations/receive', $body)
            ->assertOk()
            ->assertJsonPath('status', 'processed')
            ->assertJsonPath('accepted', 1)
            ->assertJsonPath('rejected.0.row', 1);

        $this->withToken($this->key)->postJson('/api/integrations/receive', $body)->assertOk();

        $this->assertSame(1, WorkforceRecord::where('source', 'hr2_api')->where('period_start', '2026-10-01 00:00:00')->count());
        $message = IntegrationMessage::latest('id')->first();
        $this->assertSame('wfm', $message->source);
        $this->assertSame(2, $message->record_count);
        $this->assertSame('NOPE99', $message->payload[1]['employee_code']);
        $this->assertSame(2, IntegrationMessage::count());
    }

    public function test_receive_keeps_types_pdms_does_not_apply_yet(): void
    {
        $records = [['employee_code' => 'EMP001', 'net_pay' => 25000], ['employee_code' => 'EMP002', 'net_pay' => 27000]];

        $this->withToken($this->key)
            ->postJson('/api/integrations/receive', ['source' => 'payroll', 'type' => 'payslips', 'records' => $records])
            ->assertOk()
            ->assertJsonPath('status', 'stored')
            ->assertJsonPath('accepted', 2)
            ->assertJsonPath('rejected', []);

        $message = IntegrationMessage::sole();
        $this->assertSame(['payroll', 'payslips', 'stored'], [$message->source, $message->type, $message->status]);
        $this->assertSame($records, $message->payload);
    }

    public function test_receive_checks_the_envelope(): void
    {
        $this->withToken($this->key)
            ->postJson('/api/integrations/receive', ['type' => 'x', 'records' => [['a' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('source');

        $this->withToken($this->key)
            ->postJson('/api/integrations/receive', ['source' => 'wfm', 'type' => 'x', 'records' => array_fill(0, 501, ['a' => 1])])
            ->assertUnprocessable()->assertJsonValidationErrors('records');
    }

    public function test_send_returns_every_type(): void
    {
        $expected = [
            'employees' => 'employee_code',
            'vacancies' => 'qualifications',
            'courses' => 'title',
            'trainings' => 'is_mandatory',
            'training-sessions' => 'attendees',
            'course-completions' => 'completed_at',
            'succession-readiness' => 'readiness_level',
            'performance-results' => 'overall_score',
            'recognition-awards' => 'points',
        ];
        $this->assertSame(array_values(array_diff(IntegrationHubController::SEND_TYPES, ['development', 'analytics-summary'])), array_keys($expected));

        foreach ($expected as $type => $field) {
            $response = $this->withToken($this->key)->getJson("/api/integrations/send?type={$type}&per_page=5")->assertOk();
            $this->assertNotEmpty($response->json('data'), "{$type} returned no rows");
            $this->assertArrayHasKey($field, $response->json('data.0'), $type);
            $this->assertSame(5, $response->json('meta.per_page'));
        }
    }

    public function test_send_one_record_types_and_internal_candidates(): void
    {
        $code = Employee::first()->employee_code;

        $this->withToken($this->key)->getJson("/api/integrations/send?type=development&employee_code={$code}")->assertOk()
            ->assertJsonPath('data.employee_code', $code)
            ->assertJsonStructure(['data' => ['goals', 'courses', 'trainings', 'competencies', 'recognition' => ['total_points', 'badges']]]);
        $this->withToken($this->key)->getJson('/api/integrations/send?type=development')->assertUnprocessable()->assertJsonValidationErrors('employee_code');
        $this->withToken($this->key)->getJson('/api/integrations/send?type=development&employee_code=NOPE')->assertNotFound();

        $this->withToken($this->key)->getJson('/api/integrations/send?type=analytics-summary&from=2020-01-01&to=2030-12-31')->assertOk()
            ->assertJsonPath('data.from', '2020-01-01')
            ->assertJsonStructure(['data' => ['headcount', 'reviews_completed', 'average_review_score', 'training_hours',
                'courses_completed', 'certificates_granted', 'critical_positions', 'positions_with_ready_successor', 'recognitions']]);
        $this->assertGreaterThan(0, $this->withToken($this->key)->getJson('/api/integrations/send?type=analytics-summary&from=2020-01-01&to=2030-12-31')->json('data.headcount'));

        $vacancy = $this->withToken($this->key)->getJson('/api/integrations/send?type=vacancies')->json('data.0');
        $this->assertIsArray($vacancy['qualified_employees']);
    }

    public function test_send_rejects_an_unknown_type_and_names_the_known_ones(): void
    {
        $this->withToken($this->key)->getJson('/api/integrations/send?type=salaries')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type' => 'employees, vacancies']);
    }

    public function test_the_key_command_replaces_the_shared_key(): void
    {
        Artisan::call('pdms:integration-key');
        preg_match('/pdms_\w+/', Artisan::output(), $first);

        $this->withToken($first[0])->getJson('/api/integrations/send?type=courses')->assertOk();
        $this->withToken($this->key)->getJson('/api/integrations/send?type=courses')->assertUnauthorized();

        Artisan::call('pdms:integration-key');
        $this->withToken($first[0])->getJson('/api/integrations/send?type=courses')->assertUnauthorized();
        $this->assertSame(1, IntegrationClient::where('system_code', 'cluster')->count());
    }
}
