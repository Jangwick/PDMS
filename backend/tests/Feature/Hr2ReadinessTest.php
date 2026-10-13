<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\IntegrationClient;
use App\Models\JobPosition;
use App\Models\SuccessionPosition;
use App\Models\SuccessorPool;
use App\Models\User;
use App\Models\WorkforceRecord;
use App\Services\ReadinessService;
use Database\Seeders\WorkforceDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Hr2ReadinessTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $admin;
    private User $employeeUser;
    private Employee $employee;
    private string $clientToken = 'pdms_test_client_token_1234567890';
    private IntegrationClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        // These tests assert the rule engine's numbers; the ML suggestion
        // path is covered by MlPipelineTest (committed models would flip
        // the suggested level here when the driver auto-resolves to 'ml').
        config(['ai.driver' => 'rules']);

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineering Manager', 'code' => 'ENG-MGR']);
        $this->admin = $this->userWithRole('Admin', 'admin@pdms.ph');

        $this->employeeUser = $this->userWithRole('Employee', 'employee.one@pdms.ph');
        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => 'EMP001',
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);

        $this->client = IntegrationClient::create([
            'name' => 'HR2 Suite',
            'system_code' => 'hr2',
            'token_hash' => hash('sha256', $this->clientToken),
            'abilities' => ['workforce:write'],
            'is_active' => true,
        ]);
    }

    public function test_ingest_rejects_missing_or_unknown_token(): void
    {
        $this->postJson('/api/integrations/hr2/workforce-records', ['records' => []])
            ->assertUnauthorized();

        $this->withToken('pdms_not_a_real_token')
            ->postJson('/api/integrations/hr2/workforce-records', ['records' => []])
            ->assertUnauthorized();
    }

    public function test_ingest_rejects_inactive_client(): void
    {
        $this->client->update(['is_active' => false]);

        $this->withToken($this->clientToken)
            ->postJson('/api/integrations/hr2/workforce-records', ['records' => [$this->record()]])
            ->assertUnauthorized();
    }

    public function test_ingest_rejects_client_without_workforce_ability(): void
    {
        $this->client->update(['abilities' => ['reports:read']]);

        $this->withToken($this->clientToken)
            ->postJson('/api/integrations/hr2/workforce-records', ['records' => [$this->record()]])
            ->assertForbidden();
    }

    public function test_ingest_upserts_and_replays_without_duplicates(): void
    {
        $payload = ['records' => [
            $this->record(),
            $this->record('2026-02-01', '2026-02-28'),
        ]];

        $this->withToken($this->clientToken)
            ->postJson('/api/integrations/hr2/workforce-records', $payload)
            ->assertOk()
            ->assertJsonPath('accepted', 2)
            ->assertJsonPath('rejected', []);

        $this->assertSame(2, WorkforceRecord::where('source', 'hr2_api')->count());

        // A replay updates the same dedup key instead of adding rows.
        $this->withToken($this->clientToken)
            ->postJson('/api/integrations/hr2/workforce-records', [
                'records' => [array_merge($this->record(), ['days_present' => 20])],
            ])
            ->assertOk()
            ->assertJsonPath('accepted', 1);

        $this->assertSame(2, WorkforceRecord::where('source', 'hr2_api')->count());
        $this->assertSame(20, (int) WorkforceRecord::whereDate('period_start', '2026-01-01')->value('days_present'));
        $this->assertNotNull($this->client->fresh()->last_used_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'hr2_workforce_ingest',
            'entity_type' => 'workforce_records',
            'status' => 'success',
        ]);
    }

    public function test_ingest_reports_per_row_rejections_without_killing_the_batch(): void
    {
        $bad = $this->record();
        $bad['employee_code'] = 'NOPE';

        $reversed = $this->record('2026-03-31', '2026-03-01');

        $this->withToken($this->clientToken)
            ->postJson('/api/integrations/hr2/workforce-records', [
                'records' => [$this->record(), $bad, $reversed, 'not-an-object'],
            ])
            ->assertOk()
            ->assertJsonPath('accepted', 1)
            ->assertJsonCount(3, 'rejected')
            ->assertJsonPath('rejected.0.row', 1)
            ->assertJsonPath('rejected.1.row', 2)
            ->assertJsonPath('rejected.2.row', 3);

        $this->assertSame(1, WorkforceRecord::count());
    }

    public function test_csv_preview_validates_every_row_without_writing(): void
    {
        $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->postJson('/api/workforce-records/import/preview', ['file' => $this->csvFile()])
            ->assertOk()
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.valid', 2)
            ->assertJsonPath('summary.errors', 1)
            ->assertJsonPath('rows.2.line', 4)
            ->assertJsonCount(1, 'rows.2.errors');

        $this->assertSame(0, WorkforceRecord::count());
    }

    public function test_csv_import_upserts_and_repeating_it_is_idempotent(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/workforce-records/import', ['file' => $this->csvFile()])
            ->assertOk()
            ->assertJsonPath('imported', 2)
            ->assertJsonCount(1, 'skipped');

        $this->assertSame(2, WorkforceRecord::where('source', 'csv_import')->count());

        $this->withToken($token)
            ->postJson('/api/workforce-records/import', ['file' => $this->csvFile()])
            ->assertOk()
            ->assertJsonPath('imported', 2);

        $this->assertSame(2, WorkforceRecord::where('source', 'csv_import')->count());
    }

    public function test_csv_import_flags_lines_repeated_inside_the_same_file(): void
    {
        $file = UploadedFile::fake()->createWithContent('workforce.csv', implode("\n", [
            'employee_code,period_start,period_end,scheduled_days,days_present,days_absent,late_count,total_late_minutes,overtime_hours,leave_days,unexcused_absences,disciplinary_actions,external_ref',
            'EMP001,2026-01-01,2026-01-31,22,21,1,1,12,3.5,1,0,0,HR2-JAN',
            'EMP001,2026-02-01,2026-02-28,20,19,1,0,0,0,0,0,0,HR2-FEB',
            // Same employee + period as line 2 — the file repeats itself.
            'EMP001,2026-01-01,2026-01-31,22,20,2,0,0,0,0,0,0,HR2-JAN-DUP',
        ]));

        $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->postJson('/api/workforce-records/import/preview', ['file' => $file])
            ->assertOk()
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.valid', 2)
            ->assertJsonPath('summary.duplicates', 1)
            ->assertJsonPath('rows.2.errors.0', 'Duplicate of line 2');

        $this->assertSame(0, WorkforceRecord::count());

        $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->postJson('/api/workforce-records/import', ['file' => $file])
            ->assertOk()
            ->assertJsonPath('imported', 2)
            ->assertJsonPath('duplicates', 1)
            ->assertJsonPath('skipped.0.line', 4)
            ->assertJsonPath('skipped.0.reason', 'Duplicate of line 2');

        $this->assertSame(2, WorkforceRecord::where('source', 'csv_import')->count());
    }

    public function test_workforce_records_index_filters_and_shows_employee_name(): void
    {
        WorkforceRecord::create($this->record() + [
            'employee_id' => $this->employee->id,
            'attendance_rate' => 95.45,
            'source' => 'hr2_api',
        ]);

        $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->getJson('/api/workforce-records?employee_id='.$this->employee->id.'&source=hr2_api')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.employee_name', $this->employeeUser->name);

        $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->getJson('/api/workforce-records?period_from=2026-02-01')
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_workforce_demo_seeder_writes_12_months_and_is_idempotent(): void
    {
        $this->seed(WorkforceDemoSeeder::class);

        $records = WorkforceRecord::where('employee_id', $this->employee->id)->where('source', 'demo')->get();
        $this->assertCount(12, $records);
        $this->assertTrue($records->every(fn ($row) => $row->days_present <= $row->scheduled_days && $row->attendance_rate >= 80));

        $this->seed(WorkforceDemoSeeder::class);
        $this->assertSame(12, WorkforceRecord::where('source', 'demo')->count());
    }

    public function test_readiness_service_scores_with_workforce_data(): void
    {
        foreach ([0, 1, 2] as $i) {
            WorkforceRecord::create([
                'employee_id' => $this->employee->id,
                'period_start' => now()->subMonths($i + 1)->startOfMonth()->toDateString(),
                'period_end' => now()->subMonths($i + 1)->endOfMonth()->toDateString(),
                'scheduled_days' => 22,
                'days_present' => 21,
                'days_absent' => 1,
                'late_count' => 0,
                'attendance_rate' => 95,
                'source' => 'hr2_api',
            ]);
        }

        $basis = app(ReadinessService::class)->calculate($this->employee, $this->position);

        $this->assertFalse($basis['partial']);
        $this->assertSame(100, $basis['coverage']);
        $this->assertContains($basis['level'], ['ready', 'high_potential', 'not_ready']);
        $this->assertGreaterThan(80, $basis['score']); // fit 100 + perf 50 + workforce ~97 + tenure 100
        $this->assertEquals(40, $basis['components']['competency_fit']['weight']);
        $this->assertEquals(25, $basis['components']['performance']['weight']);
        $this->assertEquals(20, $basis['components']['workforce']['weight']);
        $this->assertEquals(15, $basis['components']['tenure']['weight']);
        $this->assertSame(95.0, $basis['components']['workforce']['attendance_rate']);
        $this->assertSame('hr2_api', $basis['components']['workforce']['source']);
    }

    public function test_readiness_service_reports_partial_without_workforce_data(): void
    {
        $basis = app(ReadinessService::class)->calculate($this->employee, $this->position);

        $this->assertTrue($basis['partial']);
        $this->assertSame(80, $basis['coverage']);
        $this->assertNull($basis['components']['workforce']['score']);
        $this->assertSame('No HR2 data for the last 12 months.', $basis['components']['workforce']['detail']);
        // fit 40*100% + perf 25*50 + tenure 15*100 = 68 → high_potential
        $this->assertSame('high_potential', $basis['level']);
        $this->assertSame(68, $basis['score']);
    }

    public function test_recalculate_readiness_stores_basis_and_suggested_level(): void
    {
        $successor = $this->successor();

        $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->postJson("/api/successors/{$successor->id}/recalculate-readiness")
            ->assertOk()
            ->assertJsonPath('overridden', false);

        $fresh = $successor->fresh();
        $this->assertNotNull($fresh->basis);
        $this->assertNotNull($fresh->basis_calculated_at);
        $this->assertSame($fresh->basis['level'], $fresh->readiness_level);
        $this->assertTrue($fresh->basis['partial']);
    }

    public function test_update_readiness_requires_a_reason_to_override_the_suggestion(): void
    {
        $successor = $this->successor();
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/successors/{$successor->id}/recalculate-readiness")->assertOk();
        $suggested = $successor->fresh()->basis['level'];
        $different = collect(['not_ready', 'ready', 'high_potential'])->first(fn ($l) => $l !== $suggested);

        $this->withToken($token)
            ->putJson("/api/successors/{$successor->id}/readiness", ['readiness_level' => $different])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Give a reason for overriding the calculated readiness.');

        $this->withToken($token)
            ->putJson("/api/successors/{$successor->id}/readiness", [
                'readiness_level' => $different,
                'override_reason' => 'Panel decision pending final interview.',
            ])
            ->assertOk()
            ->assertJsonPath('readiness_level', $different)
            ->assertJsonPath('override_reason', 'Panel decision pending final interview.');

        // Returning to the suggested level clears the override flag.
        $this->withToken($token)
            ->putJson("/api/successors/{$successor->id}/readiness", ['readiness_level' => $suggested])
            ->assertOk()
            ->assertJsonPath('readiness_level', $suggested)
            ->assertJsonPath('override_reason', null);
    }

    public function test_integration_client_token_authenticates_ingest_and_deactivation_blocks_it(): void
    {
        // Client management endpoints were removed with the Users page; clients
        // are minted via tinker/seeder — this models that mint directly.
        $minted = 'pdms_'.Str::random(48);
        $client = IntegrationClient::create([
            'name' => 'HR2 Backup',
            'system_code' => 'hr2-b',
            'token_hash' => hash('sha256', $minted),
            'abilities' => ['workforce:write'],
        ]);

        // The serialized model never exposes the token or its hash.
        $this->assertArrayNotHasKey('token_hash', $client->toArray());

        $this->withToken($minted)
            ->postJson('/api/integrations/hr2/workforce-records', ['records' => [$this->record()]])
            ->assertOk();

        $client->update(['is_active' => false]);
        $this->withToken($minted)
            ->postJson('/api/integrations/hr2/workforce-records', ['records' => [$this->record()]])
            ->assertUnauthorized();
    }

    public function test_admin_only_gates(): void
    {
        $token = $this->employeeUser->createToken('api')->plainTextToken;
        $successor = $this->successor();

        $this->withToken($token)->getJson('/api/workforce-records')->assertForbidden();
        $this->withToken($token)->postJson('/api/workforce-records/import', ['file' => $this->csvFile()])->assertForbidden();
        $this->withToken($token)->postJson('/api/workforce-records/import/preview', ['file' => $this->csvFile()])->assertForbidden();
        $this->withToken($token)->postJson("/api/successors/{$successor->id}/recalculate-readiness")->assertForbidden();
        $this->withToken($token)->putJson("/api/successors/{$successor->id}/readiness", ['readiness_level' => 'ready'])->assertForbidden();
    }

    private function record(string $start = '2026-01-01', string $end = '2026-01-31'): array
    {
        return [
            'employee_code' => 'EMP001',
            'period_start' => $start,
            'period_end' => $end,
            'scheduled_days' => 22,
            'days_present' => 21,
            'days_absent' => 1,
            'late_count' => 1,
            'total_late_minutes' => 12,
            'overtime_hours' => 3.5,
            'leave_days' => 1,
            'unexcused_absences' => 0,
            'disciplinary_actions' => 0,
            'external_ref' => 'HR2-'.$start,
        ];
    }

    private function csvFile(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('workforce.csv', implode("\n", [
            'employee_code,period_start,period_end,scheduled_days,days_present,days_absent,late_count,total_late_minutes,overtime_hours,leave_days,unexcused_absences,disciplinary_actions,external_ref',
            'EMP001,2026-01-01,2026-01-31,22,21,1,1,12,3.5,1,0,0,HR2-JAN',
            'EMP001,2026-02-01,2026-02-28,20,19,1,0,0,0,0,0,0,HR2-FEB',
            'NOPE,2026-01-01,2026-01-31,22,21,1,0,0,0,0,0,0,BAD-CODE',
        ]));
    }

    private function successor(): SuccessorPool
    {
        $successionPosition = SuccessionPosition::create([
            'job_position_id' => $this->position->id,
            'is_critical' => true,
            'status' => 'active',
            'urgency' => 'medium',
        ]);

        return SuccessorPool::create([
            'succession_position_id' => $successionPosition->id,
            'employee_id' => $this->employee->id,
            'readiness_level' => 'not_ready',
            'status' => 'active',
            'added_by' => $this->admin->id,
        ]);
    }

    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);

        return $user;
    }
}
