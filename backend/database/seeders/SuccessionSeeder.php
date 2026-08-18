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
                'job_position_id' => 5, 'status' => 'active', 'urgency' => 'high', 'is_critical' => true,
                'readiness_required' => 12, 'potential_successors' => 3,
                'notes' => 'Critical leadership position requiring immediate succession planning.',
                'target_date' => '2027-01-01',
                'successors' => [
                    ['employee_id' => 3, 'readiness_level' => 'ready', 'status' => 'active', 'match_score' => 85.5, 'notes' => 'Strong leadership skills demonstrated. Ready for promotion.'],
                    ['employee_id' => 4, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 72.0, 'notes' => 'High potential, needs leadership training.'],
                    ['employee_id' => 10, 'readiness_level' => 'not_ready', 'status' => 'active', 'match_score' => 55.0, 'notes' => 'Technical skills strong, needs management experience.'],
                ],
            ],
            [
                'job_position_id' => 3, 'status' => 'active', 'urgency' => 'medium', 'is_critical' => false,
                'readiness_required' => 6, 'potential_successors' => 2,
                'notes' => 'HR specialist role with moderate urgency.',
                'target_date' => '2027-06-01',
                'successors' => [
                    ['employee_id' => 5, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 68.0, 'notes' => 'Good interpersonal skills, needs HR certification.'],
                ],
            ],
            [
                'job_position_id' => 2, 'status' => 'active', 'urgency' => 'low', 'is_critical' => false,
                'readiness_required' => 18, 'potential_successors' => 4,
                'notes' => 'Senior technical role with longer runway.',
                'target_date' => '2027-12-01',
                'successors' => [
                    ['employee_id' => 5, 'readiness_level' => 'ready', 'status' => 'active', 'match_score' => 78.0, 'notes' => 'Strong technical skills, ready for senior role.'],
                    ['employee_id' => 6, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 65.0, 'notes' => 'Growing quickly, needs more project experience.'],
                    ['employee_id' => 7, 'readiness_level' => 'not_ready', 'status' => 'active', 'match_score' => 48.0, 'notes' => 'Junior, needs significant development.'],
                ],
            ],
            [
                'job_position_id' => 4, 'status' => 'filled', 'urgency' => 'low', 'is_critical' => false,
                'readiness_required' => 3, 'potential_successors' => 0,
                'notes' => 'Position has been filled. No active successors needed.',
                'target_date' => null, 'successors' => [],
            ],
            [
                'job_position_id' => 11, 'status' => 'active', 'urgency' => 'high', 'is_critical' => true,
                'readiness_required' => 9, 'potential_successors' => 2,
                'notes' => 'Critical product management role.',
                'target_date' => '2027-03-01',
                'successors' => [
                    ['employee_id' => 16, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 75.0, 'notes' => 'Strong product sense, needs more experience.'],
                    ['employee_id' => 20, 'readiness_level' => 'not_ready', 'status' => 'active', 'match_score' => 50.0, 'notes' => 'New to product, shows promise.'],
                ],
            ],
            [
                'job_position_id' => 10, 'status' => 'active', 'urgency' => 'medium', 'is_critical' => false,
                'readiness_required' => 6, 'potential_successors' => 2,
                'notes' => 'Customer Success leadership role.',
                'target_date' => '2027-06-01',
                'successors' => [
                    ['employee_id' => 15, 'readiness_level' => 'ready', 'status' => 'active', 'match_score' => 82.0, 'notes' => 'Excellent customer relationship skills.'],
                ],
            ],
            [
                'job_position_id' => 12, 'status' => 'active', 'urgency' => 'low', 'is_critical' => false,
                'readiness_required' => 24, 'potential_successors' => 1,
                'notes' => 'Legal counsel role, long runway.',
                'target_date' => '2028-01-01',
                'successors' => [
                    ['employee_id' => 17, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 60.0, 'notes' => 'Law background, needs corporate experience.'],
                ],
            ],
            [
                'job_position_id' => 15, 'status' => 'active', 'urgency' => 'medium', 'is_critical' => false,
                'readiness_required' => 12, 'potential_successors' => 3,
                'notes' => 'DevOps engineering role.',
                'target_date' => '2027-09-01',
                'successors' => [
                    ['employee_id' => 20, 'readiness_level' => 'ready', 'status' => 'active', 'match_score' => 80.0, 'notes' => 'Strong infrastructure skills.'],
                    ['employee_id' => 24, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 62.0, 'notes' => 'Learning quickly.'],
                ],
            ],
            [
                'job_position_id' => 13, 'status' => 'active', 'urgency' => 'low', 'is_critical' => false,
                'readiness_required' => 18, 'potential_successors' => 2,
                'notes' => 'UX Design role.',
                'target_date' => '2027-12-01',
                'successors' => [
                    ['employee_id' => 18, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 70.0, 'notes' => 'Creative and detail-oriented.'],
                ],
            ],
            [
                'job_position_id' => 14, 'status' => 'active', 'urgency' => 'medium', 'is_critical' => false,
                'readiness_required' => 9, 'potential_successors' => 2,
                'notes' => 'QA Engineering role.',
                'target_date' => '2027-06-01',
                'successors' => [
                    ['employee_id' => 19, 'readiness_level' => 'ready', 'status' => 'active', 'match_score' => 76.0, 'notes' => 'Thorough tester, ready for lead role.'],
                    ['employee_id' => 23, 'readiness_level' => 'not_ready', 'status' => 'active', 'match_score' => 45.0, 'notes' => 'Junior, needs training.'],
                ],
            ],
            [
                'job_position_id' => 7, 'status' => 'active', 'urgency' => 'low', 'is_critical' => false,
                'readiness_required' => 12, 'potential_successors' => 1,
                'notes' => 'Financial Analyst role.',
                'target_date' => '2027-09-01',
                'successors' => [
                    ['employee_id' => 12, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 68.0, 'notes' => 'Good analytical skills.'],
                ],
            ],
            [
                'job_position_id' => 6, 'status' => 'active', 'urgency' => 'low', 'is_critical' => false,
                'readiness_required' => 12, 'potential_successors' => 1,
                'notes' => 'Marketing Specialist role.',
                'target_date' => '2027-09-01',
                'successors' => [
                    ['employee_id' => 11, 'readiness_level' => 'high_potential', 'status' => 'active', 'match_score' => 65.0, 'notes' => 'Creative campaigns, needs more experience.'],
                ],
            ],
        ];

        $addedBy = 1;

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
