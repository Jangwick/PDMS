<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\GatewayExport;
use App\Models\JobPosition;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Models\WorkforceRecord;
use App\Services\GatewaySync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GatewayIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const GW = 'https://gw.test/api/v1';
    private const DEPT = '11111111-aaaa-4bbb-8ccc-000000000001';
    private const POS = '22222222-aaaa-4bbb-8ccc-000000000002';
    private const EMP = '33333333-aaaa-4bbb-8ccc-000000000003';
    private const LEFT = '33333333-aaaa-4bbb-8ccc-000000000004';

    private User $admin;
    private array $employees;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Admin', 'Employee'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@pdms.ph', 'password' => bcrypt('password')]);
        $this->admin->assignRole('Admin');

        config([
            'services.gateway.url' => self::GW,
            'services.gateway.email' => 'pdms.service@archonnell.com',
            'services.gateway.password' => 'service-test-password',
            'services.gateway.cron_secret' => 'cron-test-secret',
            'app.login_otp' => 'off',
        ]);

        $this->employees = [
            ['id' => self::EMP, 'employee_no' => 'EMP-0007', 'first_name' => 'Ana', 'last_name' => 'Lim', 'email' => 'Ana.Lim@archonnell.com',
                'department_id' => self::DEPT, 'position_id' => self::POS, 'employment_status' => 'Regular', 'hire_date' => '2025-03-01'],
            ['id' => self::LEFT, 'employee_no' => 'EMP-0008', 'first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ben.cruz@archonnell.com',
                'department_id' => self::DEPT, 'position_id' => self::POS, 'employment_status' => 'Resigned'],
        ];
        // One router read at request time, so a test can change $employees or $override mid-way.
        Http::fake(fn (HttpRequest $r) => $this->gateway($r));
    }

    /** @var array<string, mixed> path => response that replaces the default */
    private array $override = [];

    private function gateway(HttpRequest $r)
    {
        $path = substr((string) parse_url($r->url(), PHP_URL_PATH), strlen('/api/v1'));

        if (isset($this->override[$path])) {
            return is_callable($this->override[$path]) ? ($this->override[$path])($r) : $this->override[$path];
        }

        return match ($path) {
            '/auth/login' => $r['password'] === 'wrong'
                ? Http::response(['success' => false], 401)
                : Http::response(['success' => true, 'data' => ['token' => 'jwt-for-'.$r['email'], 'user' => ['email' => $r['email']]]]),
            '/auth/me' => Http::response(['success' => true, 'data' => [
                'email' => 'ana.lim@archonnell.com',
                'employee' => ['id' => $r->hasHeader('Authorization', 'Bearer jwt-for-ana.lim@archonnell.com') ? self::EMP : 'someone-else'],
            ]]),
            '/hrms/departments' => Http::response(['success' => true, 'data' => [
                ['id' => self::DEPT, 'code' => 'TECH', 'name' => 'Technology & Systems', 'description' => 'IT', 'employee_count' => 2],
            ]]),
            '/hrms/positions' => Http::response(['success' => true, 'data' => [
                ['id' => self::POS, 'department_id' => self::DEPT, 'title' => 'Full Stack Engineer', 'salary_grade' => 'P3'],
            ]]),
            '/hrms/employees' => Http::response(['success' => true, 'data' => $this->employees]),
            '/pdms/workforce-records/sync-from-wfm' => Http::response(['success' => true, 'accepted' => 1, 'rejected' => []]),
            '/pdms/workforce-records' => Http::response(['success' => true, 'data' => [
                ['id' => 'wr-1', 'employee_code' => 'EMP-0007', 'first_name' => 'Ana', 'last_name' => 'Lim', 'period_start' => '2026-11-01',
                    'period_end' => '2026-11-15', 'scheduled_days' => 11, 'days_present' => 10, 'days_absent' => 1, 'late_count' => 2,
                    'total_late_minutes' => 25, 'overtime_hours' => '1.50', 'leave_days' => 0, 'unexcused_absences' => 0,
                    'disciplinary_actions' => 0, 'attendance_rate' => '90.91', 'external_ref' => 'HR2-2026-11-EMP-0007', 'source' => 'hr2_api'],
            ]]),
            '/hrms/jobs' => Http::response(['success' => true, 'data' => ['id' => 'job-77']], 201),
            '/pdms/performance-reviews' => Http::response(['success' => true, 'data' => []]),
            default => Http::response(['success' => false], 404),
        };
    }

    public function test_sync_creates_links_and_is_idempotent(): void
    {
        $this->actingAs($this->admin)->postJson('/api/integrations/gateway/sync')->assertOk()
            ->assertJsonPath('results.departments.created', 1)
            ->assertJsonPath('results.positions.created', 1)
            ->assertJsonPath('results.employees.created', 1)
            ->assertJsonPath('results.employees.skipped', 1)   // already resigned, never created
            ->assertJsonPath('results.workforce.created', 1);

        $employee = Employee::where('gateway_id', self::EMP)->with('user')->sole();
        $this->assertSame(['EMP-0007', 'ana.lim@archonnell.com', 'Ana Lim', '2025-03-01'],
            [$employee->employee_code, $employee->user->email, $employee->user->name, $employee->hire_date->toDateString()]);
        $this->assertTrue($employee->user->hasRole('Employee'));
        $this->assertSame('TECH', $employee->department->code);
        $this->assertStringStartsWith('GW-', $employee->jobPosition->code);

        $record = WorkforceRecord::sole();
        $this->assertSame([11, 10, 1, 25, 1.5, 'hr2_api'], [$record->scheduled_days, $record->days_present, $record->days_absent,
            $record->total_late_minutes, (float) $record->overtime_hours, $record->source]);

        app(GatewaySync::class)->run($this->admin);
        $this->assertSame(1, Department::where('code', 'TECH')->count());
        $this->assertSame(1, JobPosition::where('gateway_id', self::POS)->count());
        $this->assertSame(1, Employee::where('gateway_id', self::EMP)->count());
        $this->assertSame(1, WorkforceRecord::count());
        // One service login (then cached); each run asks the gateway to refresh WFM, then lists 4 endpoints.
        $this->assertSame(1, Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/auth/login'))->count());
        $this->assertSame(2, Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/sync-from-wfm') && $r['period_start'] !== null)->count());
    }

    public function test_sync_matches_existing_rows_and_archives_a_separation(): void
    {
        $department = Department::create(['name' => 'Tech', 'code' => 'tech']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'full stack engineer', 'code' => 'FSE-001']);
        $user = User::create(['name' => 'Ana', 'email' => 'ana.lim@archonnell.com', 'password' => bcrypt('Local-Pass-123!')]);
        $user->assignRole('Employee');
        $employee = Employee::create(['user_id' => $user->id, 'department_id' => $department->id, 'job_position_id' => $position->id,
            'employee_code' => 'EMP001', 'hire_date' => '2024-01-01', 'status' => 'active']);

        app(GatewaySync::class)->run($this->admin);

        $this->assertSame(self::DEPT, $department->fresh()->gateway_id);
        $this->assertSame('FSE-001', $position->fresh()->code);          // PDMS keeps its own code
        $this->assertSame(self::EMP, $employee->fresh()->gateway_id);
        $this->assertSame('EMP001', $employee->fresh()->employee_code);

        $this->employees[0]['employment_status'] = 'Terminated';
        app(GatewaySync::class)->run($this->admin);

        $employee = Employee::withArchived()->find($employee->id);
        $this->assertTrue($employee->isArchived());
        $this->assertSame('terminated', $employee->status);
    }

    public function test_a_gateway_side_wfm_error_is_marked_as_the_gateways_own(): void
    {
        $this->override['/pdms/workforce-records/sync-from-wfm'] = Http::response(['success' => false,
            'error' => ['message' => 'relation "wfm.overtime_requests" does not exist']], 500);

        $errors = implode(' ', app(GatewaySync::class)->run($this->admin)['workforce']['errors']);

        $this->assertStringContainsString('the gateway could not aggregate WFM attendance (its own server error', $errors);
        $this->assertStringContainsString('report to the WFM/gateway team', $errors);
    }

    public function test_a_sync_out_of_time_stops_cleanly_and_the_next_one_continues(): void
    {
        config(['services.gateway.time_budget' => 0]);

        $results = app(GatewaySync::class)->run($this->admin);

        $this->assertTrue($results['departments']['stopped']);
        $this->assertSame(0, $results['departments']['created']);
        $this->assertStringContainsString('next sync continues', $results['departments']['errors'][0]);
        $this->assertSame(1, AuditLog::where('action', 'gateway_sync')->count());   // the run still ends and logs

        config(['services.gateway.time_budget' => 240]);
        $this->assertSame(1, app(GatewaySync::class)->run($this->admin)['employees']['created']);
    }

    public function test_one_failing_endpoint_does_not_stop_the_rest(): void
    {
        $this->override['/pdms/workforce-records'] = fn () => Http::response(['success' => false, 'error' => ['message' => 'Forbidden']], 403);

        $results = app(GatewaySync::class)->run($this->admin);

        $this->assertSame(1, $results['employees']['created']);
        $this->assertStringContainsString('403', $results['workforce']['failed']);
        $this->assertSame('failure', AuditLog::where('action', 'gateway_sync')->sole()->status);
    }

    public function test_a_synced_employee_signs_in_with_the_gateway_password(): void
    {
        app(GatewaySync::class)->run($this->admin);

        $this->postJson('/api/login', ['email' => 'ana.lim@archonnell.com', 'password' => 'her-gateway-password'])
            ->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/login', ['email' => 'ana.lim@archonnell.com', 'password' => 'wrong'])->assertUnauthorized();
    }

    public function test_gateway_sign_in_needs_the_profile_to_be_linked_to_that_employee(): void
    {
        // A gateway customer account registered with an employee's email is not that employee.
        $this->override['/auth/me'] = Http::response(['success' => true, 'data' => ['email' => 'ana.lim@archonnell.com', 'employee' => null]]);
        app(GatewaySync::class)->run($this->admin);
        $this->postJson('/api/login', ['email' => 'ana.lim@archonnell.com', 'password' => 'anything'])->assertUnauthorized();

        // Accounts the sync did not link never use the gateway at all.
        $this->postJson('/api/login', ['email' => 'admin@pdms.ph', 'password' => 'not-the-pdms-password'])->assertUnauthorized();
        Http::assertNotSent(fn (HttpRequest $r) => $r->url() === self::GW.'/auth/login' && $r['email'] === 'admin@pdms.ph');
    }

    public function test_a_profile_with_another_email_or_employee_id_is_refused(): void
    {
        app(GatewaySync::class)->run($this->admin);

        $this->override['/auth/me'] = Http::response(['success' => true, 'data' => ['email' => 'someone@else.com', 'employee' => ['id' => self::EMP]]]);
        $this->postJson('/api/login', ['email' => 'ana.lim@archonnell.com', 'password' => 'x'])->assertUnauthorized();

        // An employee-looking id elsewhere in the profile does not count.
        $this->override['/auth/me'] = Http::response(['success' => true, 'data' => ['email' => 'ana.lim@archonnell.com', 'employee' => null,
            'preferences' => ['favorite_employee_id' => self::EMP]]]);
        $this->postJson('/api/login', ['email' => 'ana.lim@archonnell.com', 'password' => 'x'])->assertUnauthorized();
    }

    public function test_hr1_never_signs_in_renames_or_archives_an_admin_account(): void
    {
        $department = Department::create(['name' => 'Tech', 'code' => 'TECH']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Full Stack Engineer', 'code' => 'FSE-1']);
        $adminEmployee = Employee::create(['user_id' => $this->admin->id, 'department_id' => $department->id, 'job_position_id' => $position->id,
            'employee_code' => 'ADM-1', 'hire_date' => '2020-01-01', 'status' => 'active']);
        $this->employees[0]['email'] = 'admin@pdms.ph';           // an HR1 record that carries the PDMS admin's email
        app(GatewaySync::class)->run($this->admin);
        $this->assertSame(self::EMP, $adminEmployee->fresh()->gateway_id);

        $this->postJson('/api/login', ['email' => 'admin@pdms.ph', 'password' => 'a-gateway-password'])->assertUnauthorized();
        Http::assertNotSent(fn (HttpRequest $r) => $r->url() === self::GW.'/auth/login' && $r['email'] === 'admin@pdms.ph');

        $this->employees[0]['email'] = 'attacker@example.com';
        $this->employees[0]['employment_status'] = 'Terminated';
        app(GatewaySync::class)->run($this->admin);

        $this->assertSame('admin@pdms.ph', $this->admin->fresh()->email);
        $this->assertFalse(Employee::withArchived()->find($adminEmployee->id)->isArchived());
        $this->assertFalse($this->admin->fresh()->isArchived());
    }

    public function test_a_refused_service_login_says_why_without_the_password(): void
    {
        $this->override['/auth/login'] = fn () => Http::response(['success' => false, 'error' => ['code' => 'UNAUTHORIZED', 'message' => 'Invalid email or password.']], 401);
        config(['services.gateway.password' => 'service-test-password ']);

        $failed = app(GatewaySync::class)->run($this->admin)['departments']['failed'];

        $this->assertStringContainsString('answered 401 Invalid email or password.', $failed);
        $this->assertStringContainsString('starts or ends with a space or quote', $failed);
        $this->assertStringNotContainsString('service-test-password', $failed);
    }

    public function test_a_username_instead_of_an_email_is_named_before_calling_the_gateway(): void
    {
        config(['services.gateway.email' => 'Johnny5609']);

        $failed = app(GatewaySync::class)->run($this->admin)['departments']['failed'];

        $this->assertStringContainsString('PDMS_GATEWAY_EMAIL is not an email address (it reads "Johnny5609", which has no @, so it is a username', $failed);

        // A dot but no @: the @ was lost while typing it into the hidden prompt.
        config(['services.gateway.email' => 'pdmsexample.com']);
        $this->assertStringContainsString('whose @ was lost while typing', app(GatewaySync::class)->run($this->admin)['departments']['failed']);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/auth/login'));
    }

    public function test_quotes_around_the_stored_email_are_dropped_and_gateway_issues_are_shown(): void
    {
        config(['services.gateway.email' => ' "pdms.service@archonnell.com" ']);
        $this->assertSame(1, app(GatewaySync::class)->run($this->admin)['departments']['created']);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/auth/login') && $r['email'] === 'pdms.service@archonnell.com');

        Cache::forget('gateway:token');
        $this->override['/auth/login'] = fn () => Http::response(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR',
            'message' => 'Invalid request data provided.', 'issues' => [['field' => 'email', 'message' => 'Invalid email address']]]], 400);
        $failed = app(GatewaySync::class)->run($this->admin)['departments']['failed'];
        $this->assertStringContainsString('answered 400 Invalid request data provided (email: Invalid email address)', $failed);
    }

    public function test_a_login_without_a_token_lists_what_came_back(): void
    {
        $this->override['/auth/login'] = fn () => Http::response(['success' => true, 'data' => ['user' => ['id' => 9, 'role' => 'Admin']]]);

        $failed = app(GatewaySync::class)->run($this->admin)['departments']['failed'];

        $this->assertStringContainsString('sent no token (response fields: success, data.user.id, data.user.role; cookies: none)', $failed);
    }

    public function test_a_token_sent_as_a_cookie_is_used(): void
    {
        $this->override['/auth/login'] = fn () => Http::response(['success' => true, 'data' => ['user' => ['id' => 9]]], 200,
            ['Set-Cookie' => 'token=cookie-jwt; Path=/; HttpOnly; Secure']);

        $results = app(GatewaySync::class)->run($this->admin);

        $this->assertSame(1, $results['departments']['created']);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/hrms/departments?page=1&limit=500') && $r->hasHeader('Authorization', 'Bearer cookie-jwt'));
    }

    private function hr1Employee(): Employee
    {
        $department = Department::create(['name' => 'QA', 'code' => 'QA']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Analyst', 'code' => 'QA-1']);
        $user = User::create(['name' => 'Ana Maria Lim', 'email' => 'ana.lim@pdms.ph', 'password' => bcrypt('x')]);
        $user->assignRole('Employee');

        return Employee::create(['user_id' => $user->id, 'department_id' => $department->id, 'job_position_id' => $position->id,
            'employee_code' => 'EMP900', 'hire_date' => '2024-01-01', 'status' => 'active']);
    }

    private function fakeHr1(): void
    {
        $this->override['/hrms/jobs'] = fn () => Http::response(['success' => true, 'data' => [
            ['id' => 'job-open', 'title' => 'QA Specialist', 'department_name' => 'Quality', 'position_title' => 'QA Specialist', 'status' => 'Open', 'salary_min' => '36000.00'],
            ['id' => 'job-closed', 'title' => 'Old role', 'status' => 'Closed'],
        ]]);
        $this->override['/hrms/applicants'] = fn () => Http::response(['success' => true, 'data' => ['id' => 'app-1']], 201);
    }

    public function test_hr1_openings_are_listed_without_a_gateway_account(): void
    {
        config(['services.gateway.email' => null, 'services.gateway.password' => null]);
        $this->fakeHr1();

        $this->actingAs($this->admin)->getJson('/api/integrations/hr1/jobs')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'job-open')
            ->assertJsonPath('data.0.referrals', []);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/auth/login'));
    }

    public function test_an_admin_puts_an_employee_forward_once(): void
    {
        $this->fakeHr1();
        $employee = $this->hr1Employee();

        $this->actingAs($this->admin)->postJson('/api/integrations/hr1/jobs/job-open/refer', [
            'employee_id' => $employee->id, 'phone' => '0922-333-4444', 'job_title' => 'QA Specialist',
        ])->assertCreated()->assertJsonPath('referral.applicant_id', 'app-1');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/hrms/applicants') && $r->method() === 'POST'
            && $r['jobPostingId'] === 'job-open' && $r['firstName'] === 'Ana' && $r['lastName'] === 'Maria Lim'
            && $r['email'] === 'ana.lim@pdms.ph' && $r['phone'] === '0922-333-4444');

        $this->actingAs($this->admin)->postJson('/api/integrations/hr1/jobs/job-open/refer', ['employee_id' => $employee->id, 'phone' => '0922-333-4444'])
            ->assertStatus(409);
        $this->actingAs($this->admin)->getJson('/api/integrations/hr1/jobs')
            ->assertJsonPath('data.0.referrals.0.name', 'Ana Maria Lim');
    }

    public function test_a_referral_needs_a_phone_an_admin_and_reports_hr1_refusals(): void
    {
        $employee = $this->hr1Employee();
        $this->override['/hrms/applicants'] = fn () => Http::response(['success' => false, 'error' => ['message' => 'Invalid request data provided.',
            'issues' => [['field' => 'phone', 'message' => 'Invalid phone number']]]], 400);

        $this->actingAs($this->admin)->postJson('/api/integrations/hr1/jobs/job-open/refer', ['employee_id' => $employee->id])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->actingAs($this->admin)->postJson('/api/integrations/hr1/jobs/job-open/refer', ['employee_id' => $employee->id, 'phone' => '12345678'])
            ->assertStatus(502)->assertJsonPath('message', 'HR1 did not accept the application. Gateway answered 400: Invalid request data provided (phone: Invalid phone number)');
        $this->assertSame(0, \App\Models\Hr1Referral::count());

        $this->actingAs($employee->user)->getJson('/api/integrations/hr1/jobs')->assertForbidden();
    }

    public function test_post_a_vacancy_to_hr1_careers_once(): void
    {
        app(GatewaySync::class)->run($this->admin);
        $position = JobPosition::where('gateway_id', self::POS)->sole();
        $position->update(['vacancies' => 2, 'education_requirement' => 'BS Computer Science']);

        $this->actingAs($this->admin)->postJson("/api/job-positions/{$position->id}/post-to-hr1")->assertOk()
            ->assertJsonPath('gateway_job_id', 'job-77');

        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::GW.'/hrms/jobs' && $r->method() === 'POST'
            && $r['departmentId'] === self::DEPT && $r['positionId'] === self::POS && str_contains($r['requirements'], 'BS Computer Science'));

        $this->actingAs($this->admin)->postJson("/api/job-positions/{$position->id}/post-to-hr1")->assertStatus(409);
    }

    public function test_only_linked_vacant_positions_can_be_posted_and_only_by_an_admin(): void
    {
        $department = Department::create(['name' => 'Ops', 'code' => 'OPS']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Operator', 'code' => 'OP-1', 'vacancies' => 1]);

        $this->actingAs($this->admin)->postJson("/api/job-positions/{$position->id}/post-to-hr1")
            ->assertUnprocessable()->assertJsonPath('message', 'This position is not linked to HR1 yet. Run the gateway sync first.');

        $employee = User::create(['name' => 'E', 'email' => 'e@pdms.ph', 'password' => bcrypt('x')]);
        $employee->assignRole('Employee');
        $this->actingAs($employee)->postJson("/api/job-positions/{$position->id}/post-to-hr1")->assertForbidden();
        $this->actingAs($employee)->postJson('/api/integrations/gateway/sync')->assertForbidden();
    }

    public function test_performance_results_from_the_gateway_are_pulled_in_as_reviews(): void
    {
        // A review PDMS itself pushed earlier comes back on the same list; it must not be re-imported.
        GatewayExport::create(['model_type' => 'reviews', 'model_id' => 999, 'gateway_id' => 'rev-pdms-own']);
        $this->override['/pdms/performance-reviews'] = Http::response(['success' => true, 'data' => [
            ['id' => 'rev-esfa-1', 'employee_id' => self::EMP, 'cycle_name' => 'ESFA Support 2026-11',
                'score' => 92.5, 'status' => 'Completed', 'comments' => 'SLA met on 37 of 40.'],
            ['id' => 'rev-pdms-own', 'employee_id' => self::EMP, 'cycle_name' => 'PDMS cycle', 'score' => 80, 'status' => 'Completed'],
            ['id' => 'rev-orphan', 'employee_id' => 'nobody-uuid', 'cycle_name' => 'ESFA Support 2026-11', 'score' => 50, 'status' => 'Completed'],
            // The feed is untrusted, so these are refused rather than guessed at:
            ['id' => 'rev-badscore', 'employee_id' => self::EMP, 'cycle_name' => 'Bad A', 'score' => 250, 'status' => 'Completed'],
            ['id' => 'rev-badstatus', 'employee_id' => self::EMP, 'cycle_name' => 'Bad B', 'score' => 70, 'status' => 'Archived'],
            ['employee_id' => self::EMP, 'cycle_name' => 'Bad C', 'score' => 70, 'status' => 'Completed'],   // no id
        ]]);

        // The employee is created in the employees step of the same run, before the pull step.
        $results = app(GatewaySync::class)->run($this->admin);

        $this->assertSame(1, $results['review-results']['created']);                      // only the ESFA review
        $this->assertSame(5, $results['review-results']['skipped']);                      // own + orphan + bad score/status/id
        $this->assertNull(PerformanceCycle::where('name', 'PDMS cycle')->first());        // the skipped own review created no cycle
        $errors = implode(' ', $results['review-results']['errors']);
        $this->assertStringContainsString('outside the', $errors);                        // score range
        $this->assertStringContainsString('unrecognised status', $errors);
        $this->assertStringContainsString('no gateway id', $errors);

        $employee = Employee::where('gateway_id', self::EMP)->sole();
        $review = PerformanceReview::where('employee_id', $employee->id)->sole();
        $this->assertSame('completed', $review->status);
        $this->assertSame('92.50', (string) $review->overall_score);
        $this->assertStringContainsString('SLA met', $review->summary);
        $this->assertSame($this->admin->id, $review->manager_id);                         // the importing admin stands in as manager
        $this->assertSame('ESFA Support 2026-11', $review->cycle->name);
        $this->assertSame('closed', $review->cycle->status);                                // a finished external-results bucket, not an open PDMS cycle
        $this->assertSame(1, GatewayExport::where('model_type', 'review-cycle')->count());  // the imported cycle is tracked as an import

        // Idempotent: a second pull reuses the tracked cycle and updates in place, never duplicates.
        app(GatewaySync::class)->run($this->admin);
        $this->assertSame(1, PerformanceReview::where('employee_id', $employee->id)->count());
        $this->assertSame(1, PerformanceCycle::where('name', 'ESFA Support 2026-11')->count());
    }

    public function test_imported_reviews_go_to_a_separate_cycle_and_never_overwrite_internal_ones(): void
    {
        app(GatewaySync::class)->run($this->admin);                                        // link Ana to HR1
        $employee = Employee::where('gateway_id', self::EMP)->sole();

        // A review a manager authored internally, in a cycle whose name the gateway will also use.
        $internalCycle = PerformanceCycle::create(['name' => 'ESFA Support 2026-11', 'start_date' => '2026-11-01',
            'end_date' => '2026-11-30', 'status' => 'active', 'created_by' => $this->admin->id]);
        $internalReview = PerformanceReview::create(['performance_cycle_id' => $internalCycle->id, 'employee_id' => $employee->id,
            'manager_id' => $this->admin->id, 'status' => 'completed', 'overall_score' => 40, 'summary' => 'Internal review, do not touch.']);

        $this->override['/pdms/performance-reviews'] = Http::response(['success' => true, 'data' => [
            ['id' => 'rev-esfa-1', 'employee_id' => self::EMP, 'cycle_name' => 'ESFA Support 2026-11',
                'score' => 92.5, 'status' => 'Completed', 'comments' => 'External result.'],
        ]]);
        app(GatewaySync::class)->run($this->admin);

        // The internal review is left exactly as the manager wrote it.
        $internalReview->refresh();
        $this->assertSame('40.00', (string) $internalReview->overall_score);
        $this->assertSame('Internal review, do not touch.', $internalReview->summary);

        // The import landed in its own same-named cycle as a separate review.
        $this->assertSame(2, PerformanceCycle::where('name', 'ESFA Support 2026-11')->count());
        $this->assertSame(2, PerformanceReview::where('employee_id', $employee->id)->count());
        $imported = PerformanceReview::where('employee_id', $employee->id)->where('id', '!=', $internalReview->id)->sole();
        $this->assertSame('92.50', (string) $imported->overall_score);
        $this->assertNotSame($internalCycle->id, $imported->performance_cycle_id);
    }

    public function test_cron_needs_the_secret_and_status_reports_the_last_sync(): void
    {
        $this->getJson('/api/integrations/gateway/cron')->assertUnauthorized();
        $this->withToken('nope')->getJson('/api/integrations/gateway/cron')->assertUnauthorized();
        $this->withToken('cron-test-secret')->getJson('/api/integrations/gateway/cron')->assertOk()
            ->assertJsonPath('results.employees.created', 1);

        $this->actingAs($this->admin)->getJson('/api/integrations/gateway')->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('nightly', true)
            ->assertJsonPath('linked.employees', 1)
            ->assertJsonPath('last_sync.status', 'success');
    }
}
