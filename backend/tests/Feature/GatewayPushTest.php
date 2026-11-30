<?php

namespace Tests\Feature;

use App\Models\Competency;
use App\Models\Employee;
use App\Models\GatewayExport;
use App\Models\Goal;
use App\Models\Kpi;
use App\Models\PerformanceReview;
use App\Models\Recognition;
use App\Models\User;
use App\Services\GatewaySync;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** PDMS → the gateway's PDMS module: each row once, only for employees linked to HR1. */
class GatewayPushTest extends TestCase
{
    use RefreshDatabase;

    private const GW = 'https://gw.test/api/v1';
    private int $next = 0;
    private ?int $refuse = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'services.gateway.url' => self::GW,
            'services.gateway.email' => 'pdms@archonnellincorporated.com',
            'services.gateway.password' => 'service-test-password',
        ]);

        Http::fake(function (HttpRequest $r) {
            $path = substr((string) parse_url($r->url(), PHP_URL_PATH), strlen('/api/v1'));
            if ($path === '/auth/login') {
                return Http::response(['success' => true, 'data' => ['token' => 'jwt']]);
            }
            if ($r->method() === 'GET') {
                return Http::response(['success' => true, 'data' => []]);   // nothing to pull in these tests
            }
            if ($this->refuse && str_starts_with($path, '/pdms/') && $path !== '/pdms/workforce-records/sync-from-wfm') {
                return Http::response(['success' => false, 'error' => ['message' => 'Forbidden']], $this->refuse);
            }

            return Http::response(['success' => true, 'data' => ['id' => 'gw-'.(++$this->next)]], 201);
        });
    }

    private function posts(string $path): array
    {
        return Http::recorded(fn (HttpRequest $r) => $r->method() === 'POST' && str_contains($r->url(), $path))
            ->map(fn ($pair) => $pair[0]->data())->values()->all();
    }

    public function test_pdms_rows_are_sent_once_and_only_for_linked_employees(): void
    {
        $linked = Employee::whereHas('goals')->whereHas('reviews')->firstOrFail();
        $linked->forceFill(['gateway_id' => 'hr1-emp-uuid'])->save();
        $admin = User::role('Admin')->first();

        $results = app(GatewaySync::class)->run($admin);

        $this->assertSame(Competency::where('is_active', true)->count(), $results['competencies']['created']);
        $this->assertSame(Kpi::where('is_active', true)->count(), $results['kpis']['created']);
        $this->assertSame(Goal::where('employee_id', $linked->id)->count(), $results['goals']['created']);
        $this->assertSame(PerformanceReview::where('employee_id', $linked->id)->count(), $results['reviews']['created']);
        $this->assertSame(Recognition::where('to_employee_id', $linked->id)->where('status', 'approved')->count(), $results['recognitions']['created']);
        $this->assertGreaterThan(0, $results['goals']['skipped']);   // other employees' goals wait for their HR1 link
        $this->assertStringContainsString('not an HR1 employee', implode(' ', $results['goals']['errors']));

        $goal = collect($this->posts('/pdms/goals'))->first();
        $this->assertSame('hr1-emp-uuid', $goal['employee_id']);
        $this->assertContains($goal['status'], ['In Progress', 'Completed', 'Draft', 'Cancelled']);
        $review = collect($this->posts('/pdms/performance-reviews'))->first();
        $this->assertSame('hr1-emp-uuid', $review['employee_id']);
        $this->assertArrayHasKey('cycle_name', $review);
        $this->assertStringStartsWith('PDMS-C-', collect($this->posts('/pdms/competencies'))->first()['code']);

        $sentBefore = count($this->posts('/pdms/'));
        $again = app(GatewaySync::class)->run($admin);
        $this->assertSame(0, $again['competencies']['created'] + $again['kpis']['created'] + $again['goals']['created']);
        $this->assertSame($sentBefore + 1, count($this->posts('/pdms/')));   // only the WFM refresh again
        $this->assertStringStartsWith('gw-', (string) GatewayExport::orderBy('id')->first()->gateway_id);
    }

    public function test_a_refused_push_stops_the_step_and_records_nothing(): void
    {
        $this->refuse = 403;

        $results = app(GatewaySync::class)->run(User::role('Admin')->first());

        $this->assertStringContainsString('403', $results['competencies']['failed']);
        $this->assertSame(1, count($this->posts('/pdms/competencies')));   // stopped after the first refusal
        $this->assertSame(0, GatewayExport::count());
    }
}
