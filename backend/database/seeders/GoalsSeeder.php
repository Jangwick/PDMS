<?php

namespace Database\Seeders;

use App\Models\Goal;
use Illuminate\Database\Seeder;

class GoalsSeeder extends Seeder
{
    public function run(): void
    {
        $goals = [
            ['title' => 'Complete Laravel migration to Supabase', 'description' => 'Migrate all database operations from Neon to Supabase PostgreSQL.', 'employee_id' => 5, 'manager_id' => 3, 'status' => 'completed', 'due_date' => '2026-08-15', 'weight' => 20],
            ['title' => 'Improve API response times by 50%', 'description' => 'Optimize backend caching and database queries to reduce average API response time.', 'employee_id' => 5, 'manager_id' => 3, 'status' => 'active', 'due_date' => '2026-10-01', 'weight' => 25],
            ['title' => 'Launch new onboarding flow', 'description' => 'Design and implement a new employee onboarding process.', 'employee_id' => 6, 'manager_id' => 3, 'status' => 'active', 'due_date' => '2026-09-30', 'weight' => 15],
            ['title' => 'Q3 Sales target: $500K', 'description' => 'Achieve $500K in new sales revenue for Q3 2026.', 'employee_id' => 8, 'manager_id' => 4, 'status' => 'active', 'due_date' => '2026-09-30', 'weight' => 30],
            ['title' => 'Expand customer base by 20%', 'description' => 'Acquire 50 new enterprise customers in Q3.', 'employee_id' => 9, 'manager_id' => 4, 'status' => 'active', 'due_date' => '2026-09-30', 'weight' => 25],
            ['title' => 'Complete HR compliance audit', 'description' => 'Pass the annual HR compliance audit with zero findings.', 'employee_id' => 2, 'manager_id' => 1, 'status' => 'completed', 'due_date' => '2026-07-31', 'weight' => 30],
            ['title' => 'Implement 360-degree feedback system', 'description' => 'Roll out the 360-degree feedback process for all managers.', 'employee_id' => 2, 'manager_id' => 1, 'status' => 'active', 'due_date' => '2026-10-15', 'weight' => 20],
            ['title' => 'Mentor 3 junior developers', 'description' => 'Provide weekly mentoring sessions to 3 junior team members.', 'employee_id' => 7, 'manager_id' => 3, 'status' => 'active', 'due_date' => '2026-12-31', 'weight' => 15],
            ['title' => 'Complete AWS certification', 'description' => 'Pass the AWS Solutions Architect Associate certification.', 'employee_id' => 10, 'manager_id' => 3, 'status' => 'active', 'due_date' => '2026-11-30', 'weight' => 20],
            ['title' => 'Reduce customer churn by 10%', 'description' => 'Implement retention strategies to reduce monthly churn rate.', 'employee_id' => 15, 'manager_id' => 21, 'status' => 'active', 'due_date' => '2026-10-31', 'weight' => 25],
            ['title' => 'Launch marketing campaign for Q4', 'description' => 'Plan and execute a multi-channel marketing campaign for Q4 product launch.', 'employee_id' => 11, 'manager_id' => 20, 'status' => 'active', 'due_date' => '2026-10-15', 'weight' => 20],
            ['title' => 'Automate financial reporting', 'description' => 'Build automated monthly financial dashboards.', 'employee_id' => 12, 'manager_id' => 1, 'status' => 'draft', 'due_date' => '2026-12-31', 'weight' => 15],
            ['title' => 'Improve test coverage to 80%', 'description' => 'Increase unit and integration test coverage across the codebase.', 'employee_id' => 19, 'manager_id' => 3, 'status' => 'active', 'due_date' => '2026-11-30', 'weight' => 20],
            ['title' => 'Redesign company intranet', 'description' => 'Modernize the internal company portal with new UX.', 'employee_id' => 18, 'manager_id' => 20, 'status' => 'active', 'due_date' => '2026-10-30', 'weight' => 25],
            ['title' => 'Complete security penetration test', 'description' => 'Conduct and remediate findings from annual security penetration test.', 'employee_id' => 14, 'manager_id' => 1, 'status' => 'active', 'due_date' => '2026-09-15', 'weight' => 30],
        ];

        foreach ($goals as $goal) {
            Goal::create(array_merge($goal, ['created_by' => $goal['manager_id']]));
        }
    }
}
