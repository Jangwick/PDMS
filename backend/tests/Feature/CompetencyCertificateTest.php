<?php

namespace Tests\Feature;

use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\JobPosition;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CompetencyCertificateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Employee $alice;
    private Employee $bob;
    private Competency $competency;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->admin = User::factory()->create(['name' => 'Hana Admin']);
        $this->admin->assignRole('Admin');

        [$this->alice, $this->bob] = collect(['Alice Reyes', 'Bob Cruz'])->map(function (string $name, int $index) use ($department, $position) {
            $user = User::factory()->create(['name' => $name]);
            $user->assignRole('Employee');

            return Employee::create([
                'user_id' => $user->id,
                'department_id' => $department->id,
                'job_position_id' => $position->id,
                'employee_code' => 'EMP-00'.($index + 1),
                'hire_date' => now()->toDateString(),
                'status' => 'active',
            ]);
        })->all();

        $category = CompetencyCategory::create(['name' => 'Technical', 'description' => '']);
        $this->competency = Competency::create(['competency_category_id' => $category->id, 'name' => 'Laboratory Safety', 'is_active' => true]);
    }

    public function test_admin_grants_a_certificate_for_a_competent_assessment(): void
    {
        $assessment = $this->assessment($this->alice, 4);
        $url = '/api/competency-profiles/'.$assessment->id.'/certificate';

        $this->as($this->alice->user)->getJson($url)->assertNotFound();

        $this->travelTo('2026-05-20 08:30:00');
        $this->as($this->admin)->postJson($url)
            ->assertOk()
            ->assertJsonPath('certified_at', '2026-05-20T08:30:00.000000Z')
            ->assertJsonPath('certified_by', $this->admin->id);

        $this->as($this->alice->user)->getJson($url)
            ->assertOk()
            ->assertJsonPath('certificate_number', sprintf('AN-C-2026-%06d', $assessment->id))
            ->assertJsonPath('employee_name', 'Alice Reyes')
            ->assertJsonPath('course_title', 'Laboratory Safety')
            ->assertJsonPath('course_category', 'Technical')
            ->assertJsonPath('proficiency_level', 4)
            ->assertJsonPath('certified_by', 'Hana Admin')
            ->assertJsonPath('completed_at', '2026-05-20T08:30:00.000000Z');

        $earned = Notification::where('type', 'certificate_earned');
        $this->assertSame([$this->alice->user_id], $earned->pluck('user_id')->all());

        // Granting again keeps the original date and stays quiet.
        $this->travelTo('2026-06-01 08:30:00');
        $this->as($this->admin)->postJson($url)->assertOk()->assertJsonPath('certified_at', '2026-05-20T08:30:00.000000Z');
        $this->assertSame(1, $earned->count());

        // The list the page reads shows it straight away.
        $this->as($this->admin)->getJson('/api/competency-profiles')
            ->assertOk()
            ->assertJsonPath('data.0.certified_at', '2026-05-20T08:30:00.000000Z');
    }

    public function test_only_an_admin_decides_and_only_above_the_bar(): void
    {
        $intermediate = $this->assessment($this->alice, 3);
        $expert = $this->assessment($this->bob, 5);

        $this->as($this->admin)->postJson('/api/competency-profiles/'.$intermediate->id.'/certificate')->assertUnprocessable();
        $this->as($this->bob->user)->postJson('/api/competency-profiles/'.$expert->id.'/certificate')->assertForbidden();
        $this->assertSame(0, EmployeeCompetency::whereNotNull('certified_at')->count());

        $this->as($this->admin)->postJson('/api/competency-profiles/'.$expert->id.'/certificate')->assertOk();
        $this->as($this->bob->user)->deleteJson('/api/competency-profiles/'.$expert->id.'/certificate')->assertForbidden();
        $this->as($this->alice->user)->getJson('/api/competency-profiles/'.$expert->id.'/certificate')->assertForbidden();
        $this->as($this->bob->user)->getJson('/api/competency-profiles/'.$expert->id.'/certificate')->assertOk();
    }

    public function test_certificate_is_withdrawn_by_revoking_or_by_changing_the_level(): void
    {
        $assessment = $this->assessment($this->alice, 5);
        $url = '/api/competency-profiles/'.$assessment->id.'/certificate';

        $this->as($this->admin)->postJson($url)->assertOk();
        $this->as($this->admin)->deleteJson($url)->assertOk()->assertJsonPath('certified_at', null);
        $this->as($this->alice->user)->getJson($url)->assertNotFound();

        // Editing notes at the same level keeps the certificate.
        $this->as($this->admin)->postJson($url)->assertOk();
        $this->as($this->admin)->putJson('/api/competency-profiles/'.$assessment->id, ['proficiency_level' => 5, 'notes' => 'Re-checked'])->assertOk();
        $this->as($this->alice->user)->getJson($url)->assertOk();

        // A different level, even a still-competent one, needs a fresh decision.
        $this->as($this->admin)->putJson('/api/competency-profiles/'.$assessment->id, ['proficiency_level' => 4])
            ->assertOk()
            ->assertJsonPath('certified_at', null);
        $this->as($this->alice->user)->getJson($url)->assertNotFound();
    }

    private function assessment(Employee $employee, int $level): EmployeeCompetency
    {
        return EmployeeCompetency::create([
            'employee_id' => $employee->id,
            'competency_id' => $this->competency->id,
            'proficiency_level' => $level,
            'assessed_at' => now(),
            'assessed_by' => $this->admin->id,
        ]);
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
