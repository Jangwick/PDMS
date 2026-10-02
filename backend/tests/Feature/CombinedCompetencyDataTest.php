<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CombinedCompetencyDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_combined_competency_data_uses_employee_competency_profiles(): void
    {
        // The payload holds every employee's assessments, so it is for Admins only.
        Role::create(['name' => 'Admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Admin');
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/combined/competency-data')
            ->assertOk()
            ->assertJsonStructure([
                'competencies',
                'categories',
                'profiles',
                'employees',
            ]);

        $other = User::factory()->create()->createToken('api')->plainTextToken;
        // The guard still holds the Admin from the request above; reset it last, creating a user re-reads it.
        $this->app['auth']->forgetGuards();
        $this->withToken($other)
            ->getJson('/api/combined/competency-data')
            ->assertForbidden();
    }
}
