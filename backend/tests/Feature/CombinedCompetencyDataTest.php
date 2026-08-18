<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CombinedCompetencyDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_combined_competency_data_uses_employee_competency_profiles(): void
    {
        $user = User::factory()->create();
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
    }
}
