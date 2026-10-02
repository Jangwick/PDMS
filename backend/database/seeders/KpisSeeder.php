<?php

namespace Database\Seeders;

use App\Models\Kpi;
use Illuminate\Database\Seeder;

class KpisSeeder extends Seeder
{
    public function run(): void
    {
        $kpis = [
            ['name' => 'Monthly Revenue', 'description' => 'Total monthly revenue across all channels', 'department_id' => 3, 'target_value' => 500000, 'unit' => 'USD', 'frequency' => 'monthly'],
            ['name' => 'Customer Acquisition Cost', 'description' => 'Average cost to acquire a new customer', 'department_id' => 4, 'target_value' => 250, 'unit' => 'USD', 'frequency' => 'monthly', 'direction' => 'lower'],
            ['name' => 'Employee Retention Rate', 'description' => 'Percentage of employees retained year over year', 'department_id' => 2, 'target_value' => 95, 'unit' => '%', 'frequency' => 'quarterly'],
            ['name' => 'Average Time to Hire', 'description' => 'Average days from job posting to offer acceptance', 'department_id' => 2, 'target_value' => 30, 'unit' => 'days', 'frequency' => 'monthly', 'direction' => 'lower'],
            ['name' => 'Code Deployment Frequency', 'description' => 'Number of production deployments per week', 'department_id' => 1, 'target_value' => 10, 'unit' => 'deployments', 'frequency' => 'weekly'],
            ['name' => 'Bug Escape Rate', 'description' => 'Percentage of bugs reaching production', 'department_id' => 12, 'target_value' => 2, 'unit' => '%', 'frequency' => 'monthly', 'direction' => 'lower'],
            ['name' => 'Customer Satisfaction Score', 'description' => 'Average CSAT score from customer surveys', 'department_id' => 8, 'target_value' => 4.5, 'unit' => 'rating', 'frequency' => 'monthly'],
            ['name' => 'Training Completion Rate', 'description' => 'Percentage of mandatory trainings completed on time', 'department_id' => 2, 'target_value' => 90, 'unit' => '%', 'frequency' => 'quarterly'],
            ['name' => 'Sales Conversion Rate', 'description' => 'Percentage of leads converted to customers', 'department_id' => 3, 'target_value' => 25, 'unit' => '%', 'frequency' => 'monthly'],
            ['name' => 'Average Response Time', 'description' => 'Average time to respond to customer support tickets', 'department_id' => 8, 'target_value' => 2, 'unit' => 'hours', 'frequency' => 'weekly', 'direction' => 'lower'],
            ['name' => 'Marketing ROI', 'description' => 'Return on marketing investment', 'department_id' => 4, 'target_value' => 300, 'unit' => '%', 'frequency' => 'quarterly'],
            ['name' => 'System Uptime', 'description' => 'Percentage of system availability', 'department_id' => 7, 'target_value' => 99.9, 'unit' => '%', 'frequency' => 'monthly'],
            ['name' => 'Employee Engagement Score', 'description' => 'Average engagement score from pulse surveys', 'department_id' => 2, 'target_value' => 4.0, 'unit' => 'rating', 'frequency' => 'quarterly'],
            ['name' => 'Cost per Lead', 'description' => 'Average cost per qualified marketing lead', 'department_id' => 4, 'target_value' => 50, 'unit' => 'USD', 'frequency' => 'monthly', 'direction' => 'lower'],
            ['name' => 'On-time Project Delivery', 'description' => 'Percentage of projects delivered on or before deadline', 'department_id' => 6, 'target_value' => 85, 'unit' => '%', 'frequency' => 'quarterly'],
            // Calculated from module data; DatabaseSeeder fills in the values once that data exists.
            ['name' => 'Goal Progress', 'description' => 'Weighted progress across each employee\'s active and completed goals', 'target_value' => 80, 'unit' => '%', 'frequency' => 'monthly', 'source' => 'goals.progress'],
            ['name' => 'Course Completion', 'description' => 'Share of enrolled courses each employee has completed', 'target_value' => 75, 'unit' => '%', 'frequency' => 'quarterly', 'source' => 'learning.courses_completed'],
            ['name' => 'Training Attendance', 'description' => 'Share of training sessions each employee attended', 'target_value' => 90, 'unit' => '%', 'frequency' => 'quarterly', 'source' => 'training.attendance_rate'],
        ];

        foreach ($kpis as $kpi) {
            Kpi::create(array_merge($kpi, ['is_active' => true]));
        }
    }
}
