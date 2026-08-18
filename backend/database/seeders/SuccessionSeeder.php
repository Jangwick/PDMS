<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\SuccessionPosition;
use App\Models\SuccessorPool;
use Illuminate\Database\Seeder;

class SuccessionSeeder extends Seeder
{
    public function run(): void
    {
        $positions = [
            [
                'job_position_id' => 1, // Engineering Manager
                'status' => 'active',
                'urgency' => 'high',
                'is_critical' => true,
                'readiness_required' => 12,
                'potential_successors' => 3,
                'notes' => 'Critical leadership position requiring immediate succession planning.',
                'target_date' => '2027-01-01',
                'successors' => [
                    ['employee_id' => 3, 'readiness_level' => 'ready', 'status' => 'active', 'match_score' => 85.5, 'notes' => 'Strong leadership skills demonstrated. Ready for promotion.'],
                    ['employee_id' => 4, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 72.0, 'notes' => 'High potential, needs leadership training.'],
                    ['employee_id' => 10, 'readiness_level' => 'not_ready', 'status' => 'active', 'match_score' => 55.0, 'notes' => 'Technical skills strong, needs management experience.'],
                ],
            ],
            [
                'job_position_id' => 2, // HR Specialist
                'status' => 'active',
                'urgency' => 'medium',
                'is_critical' => false,
                'readiness_required' => 6,
                'potential_successors' => 2,
                'notes' => 'HR specialist role with moderate urgency.',
                'target_date' => '2027-06-01',
                'successors' => [
                    ['employee_id' => 5, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 68.0, 'notes' => 'Good interpersonal skills, needs HR certification.'],
                ],
            ],
            [
                'job_position_id' => 3, // Senior Software Engineer
                'status' => 'active',
                'urgency' => 'low',
                'is_critical' => false,
                'readiness_required' => 18,
                'potential_successors' => 4,
                'notes' => 'Senior technical role with longer runway.',
                'target_date' => '2027-12-01',
                'successors' => [
                    ['employee_id' => 5, 'readiness_level' => 'ready', 'status' => 'active', 'match_score' => 78.0, 'notes' => 'Strong technical skills, ready for senior role.'],
                    ['employee_id' => 6, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 65.0, 'notes' => 'Growing quickly, needs more project experience.'],
                    ['employee_id' => 7, 'readiness_level' => 'not_ready', 'status' => 'active', 'match_score' => 48.0, 'notes' => 'Junior, needs significant development.'],
                ],
            ],
            [
                'job_position_id' => 5, // Sales Representative
                'status' => 'filled',
                'urgency' => 'low',
                'is_critical' => false,
                'readiness_required' => 3,
                'potential_successors' => 0,
                'notes' => 'Position has been filled. No active successors needed.',
                'target_date' => null,
                'successors' => [],
            ],
        ];

        $addedBy = 1; // System Admin

        foreach ($positions as $positionData) {
            $successors = $positionData['successors'];
            unset($positionData['successors']);

            $position = SuccessionPosition::create($positionData);

            foreach ($successors as $successorData) {
                $successorData['succession_position_id'] = $position->id;
                $successorData['added_by'] = $addedBy;
                SuccessorPool::create($successorData);
            }
        }
    }
}
