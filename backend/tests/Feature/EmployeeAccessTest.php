<?php

namespace Tests\Feature;

use App\Models\CareerDevelopmentPlan;
use App\Models\Employee;
use App\Models\Evaluation;
use App\Models\Feedback;
use App\Models\PerformanceReview;
use App\Models\TrainingSession;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Row-level rules live in the controllers (the API connects to the database
 * as one privileged role), so they are checked here against seeded data: an
 * employee reads their own records and nobody else's.
 */
class EmployeeAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;
    private User $admin;
    private int $own;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Http::fake(['*' => Http::response(['error' => 'no outside calls in tests'], 500)]);

        $this->employee = User::where('email', 'employee.one@example.com')->firstOrFail();
        $this->admin = User::where('email', 'hr.admin@example.com')->firstOrFail();
        $this->own = $this->employee->employee->id;
    }

    public function test_no_read_route_hands_an_employee_another_employees_records(): void
    {
        $offenders = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $response = $this->as($this->employee)->getJson('/'.$this->pathAimedAtSomeoneElse($route));
            if ($response->status() !== 200) {
                continue;
            }

            $foreign = 0;
            $json = (array) $response->json();
            array_walk_recursive($json, function ($value, $key) use (&$foreign) {
                $foreign += (int) ($key === 'employee_id' && $value !== null && (int) $value !== $this->own);
            });
            if ($foreign > 0) {
                $offenders[] = $route->uri()." ($foreign rows)";
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_confidential_areas_are_for_admins_only(): void
    {
        $paths = [
            '/api/successors', '/api/audit-logs', '/api/employees/export',
            '/api/combined/recognition-data', '/api/combined/competency-data', '/api/combined/learning-data', '/api/combined/performance-data',
        ];

        foreach ($paths as $path) {
            $this->as($this->employee)->getJson($path)->assertForbidden();
            $this->as($this->admin)->get($path)->assertOk();
        }

        $colleague = Employee::where('id', '!=', $this->own)->value('id');
        $this->as($this->employee)->getJson("/api/ai/analyze/{$colleague}")->assertForbidden();
        $this->as($this->employee)->getJson("/api/competency-profiles/employee/{$colleague}")->assertForbidden();
        $this->as($this->employee)->getJson('/api/learning/courses/1/enrollments')->assertForbidden();

        // The positions being planned for are visible to everyone; the candidates are not.
        $positions = collect($this->as($this->employee)->getJson('/api/succession-positions')->assertOk()->json('data'));
        $this->assertNotEmpty($positions);
        $this->assertSame(0, $positions->sum(fn ($position) => count($position['successors']) + $position['successors_count']));
    }

    public function test_an_employee_reads_their_own_records(): void
    {
        $this->as($this->employee)->getJson("/api/ai/analyze/{$this->own}")->assertOk();
        $this->as($this->employee)->getJson("/api/employees/{$this->own}")->assertOk()->assertJsonStructure(['competencies']);

        $owned = [
            '/api/competency-profiles' => 'data',
            "/api/competency-profiles/employee/{$this->own}" => 'data',
            '/api/goals' => 'data',
            '/api/learning/enrollments' => 'data',
            '/api/performance-reviews' => 'data',
        ];
        foreach ($owned as $path => $key) {
            $rows = collect($this->as($this->employee)->getJson($path)->assertOk()->json($key));
            $this->assertNotEmpty($rows, "$path is empty for the employee");
            $this->assertSame([$this->own], $rows->pluck('employee_id')->unique()->values()->all(), $path);
        }

        // Their own attendance still comes with the training list; nobody else's does.
        $attendance = collect($this->as($this->employee)->getJson('/api/trainings')->assertOk()->json('data'))->pluck('sessions.*.attendances.*.employee_id')->flatten();
        $this->assertNotEmpty($attendance);
        $this->assertSame([$this->own], $attendance->unique()->values()->all());
    }

    public function test_admins_still_see_everyone(): void
    {
        $attendance = collect($this->as($this->admin)->getJson('/api/trainings')->assertOk()->json('data'))->pluck('sessions.*.attendances.*.employee_id')->flatten();
        $this->assertGreaterThan(5, $attendance->unique()->count());

        $this->assertGreaterThan(5, collect($this->as($this->admin)->getJson('/api/competency-profiles?per_page=100')->json('data'))->pluck('employee_id')->unique()->count());
        $this->assertGreaterThan(5, collect($this->as($this->admin)->getJson('/api/succession-positions')->assertOk()->json('data'))->sum('successors_count'));
    }

    public function test_feedback_and_career_plans_are_limited_to_the_people_involved(): void
    {
        $review = PerformanceReview::firstOrFail();
        $others = User::whereNotIn('id', [$this->employee->id])->limit(2)->pluck('id');
        $private = Feedback::create(['performance_review_id' => $review->id, 'from_user_id' => $others[0], 'to_user_id' => $others[1], 'feedback_type' => 'constructive', 'content' => 'Between two other people']);
        $mine = Feedback::create(['performance_review_id' => $review->id, 'from_user_id' => $others[0], 'to_user_id' => $this->employee->id, 'feedback_type' => 'positive', 'content' => 'For the employee']);

        $this->assertSame([$mine->id], collect($this->as($this->employee)->getJson('/api/feedbacks')->assertOk()->json('data'))->pluck('id')->all());
        $this->as($this->employee)->getJson("/api/feedbacks/{$private->id}")->assertForbidden();
        $this->as($this->employee)->getJson("/api/feedbacks/{$mine->id}")->assertOk();
        $this->assertCount(2, $this->as($this->admin)->getJson('/api/feedbacks')->json('data'));

        $colleague = Employee::where('id', '!=', $this->own)->value('id');
        $theirs = CareerDevelopmentPlan::create(['employee_id' => $colleague, 'title' => 'Colleague plan', 'status' => 'active']);
        $own = CareerDevelopmentPlan::create(['employee_id' => $this->own, 'title' => 'Own plan', 'status' => 'active']);

        $this->assertSame([$own->id], collect($this->as($this->employee)->getJson('/api/career-plans')->assertOk()->json('data'))->pluck('id')->all());
        $this->as($this->employee)->getJson("/api/career-plans/{$theirs->id}")->assertForbidden();
    }

    public function test_an_admin_can_save_and_change_a_career_plan(): void
    {
        $id = $this->as($this->admin)->postJson('/api/career-plans', ['employee_id' => $this->own, 'title' => 'Path to team lead', 'objectives' => 'Lead one project'])
            ->assertCreated()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('progress', 0)
            ->json('id');

        $this->as($this->admin)->putJson("/api/career-plans/{$id}", ['progress' => 40])->assertOk()->assertJsonPath('progress', 40);
        $this->as($this->admin)->putJson("/api/career-plans/{$id}", ['status' => 'draft'])->assertUnprocessable();
        $this->as($this->employee)->postJson('/api/career-plans', ['employee_id' => $this->own, 'title' => 'Mine'])->assertForbidden();
    }

    public function test_an_employee_cannot_evaluate_a_session_in_someone_elses_name(): void
    {
        $session = TrainingSession::firstOrFail();
        $colleague = Employee::where('id', '!=', $this->own)->value('id');
        Evaluation::where('training_session_id', $session->id)->delete();

        $this->as($this->employee)
            ->postJson("/api/training-sessions/{$session->id}/evaluations", ['employee_id' => $colleague, 'rating' => 5])
            ->assertCreated();

        $this->assertSame([$this->own], Evaluation::where('training_session_id', $session->id)->pluck('employee_id')->all());
    }

    private function as(User $user): static
    {
        // The guard caches the user of the previous request.
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    /** The route's path with every parameter pointing at a record that is not the employee's. */
    private function pathAimedAtSomeoneElse(\Illuminate\Routing\Route $route): string
    {
        $models = collect($route->signatureParameters(['subClass' => Model::class]))
            ->mapWithKeys(fn ($parameter) => [$parameter->getName() => $parameter->getType()->getName()]);

        return preg_replace_callback('/\{(\w+)\??\}/', function ($match) use ($models) {
            $class = $models->get($match[1]) ?? $models->get(Str::camel($match[1]));
            if (! $class) {
                return 1;
            }

            $table = (new $class)->getTable();
            $query = DB::table($table);
            if (Schema::hasColumn($table, 'employee_id')) {
                $query->where('employee_id', '!=', $this->own);
            } elseif ($table === 'employees') {
                $query->where('id', '!=', $this->own);
            }

            return $query->value('id') ?? 999999;
        }, $route->uri());
    }
}
