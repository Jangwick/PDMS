<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CompetenciesSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $competencies = [
            ['category' => 1, 'name' => 'PHP & Laravel', 'desc' => 'Backend web development using PHP and Laravel', 'levels' => ['Beginner', 'Intermediate', 'Advanced']],
            ['category' => 2, 'name' => 'Team Leadership', 'desc' => 'Ability to lead and motivate a team', 'levels' => ['Developing', 'Proficient', 'Expert']],
            ['category' => 3, 'name' => 'Active Listening', 'desc' => 'Understanding and responding to others effectively', 'levels' => ['Basic', 'Competent', 'Mastery']],
            ['category' => 4, 'name' => 'Critical Thinking', 'desc' => 'Analyzing situations and making reasoned decisions', 'levels' => ['Novice', 'Practitioner', 'Expert']],
            ['category' => 5, 'name' => 'Product Knowledge', 'desc' => 'Understanding of the company product and market', 'levels' => ['Awareness', 'Working Knowledge', 'Expert']],
            ['category' => 6, 'name' => 'Agile Methodology', 'desc' => 'Managing projects using Agile and Scrum practices', 'levels' => ['Familiar', 'Practitioner', 'Coach']],
            ['category' => 7, 'name' => 'Cross-functional Collaboration', 'desc' => 'Working across teams and departments', 'levels' => ['Basic', 'Skilled', 'Expert']],
            ['category' => 8, 'name' => 'Change Management', 'desc' => 'Adapting to and leading organizational change', 'levels' => ['Aware', 'Capable', 'Champion']],
            ['category' => 9, 'name' => 'Client Relationship Management', 'desc' => 'Building and maintaining strong client relationships', 'levels' => ['Novice', 'Proficient', 'Expert']],
            ['category' => 10, 'name' => 'Creative Problem Solving', 'desc' => 'Generating innovative solutions to complex problems', 'levels' => ['Basic', 'Advanced', 'Visionary']],
            ['category' => 11, 'name' => 'Business Acumen', 'desc' => 'Understanding business operations and market dynamics', 'levels' => ['Learning', 'Competent', 'Strategic']],
            ['category' => 12, 'name' => 'Conflict Resolution', 'desc' => 'Managing and resolving workplace conflicts effectively', 'levels' => ['Aware', 'Skilled', 'Master']],
            ['category' => 1, 'name' => 'JavaScript & React', 'desc' => 'Frontend development with JavaScript and React', 'levels' => ['Beginner', 'Intermediate', 'Advanced']],
            ['category' => 1, 'name' => 'Database Design', 'desc' => 'Designing and optimizing database schemas', 'levels' => ['Junior', 'Mid', 'Senior']],
            ['category' => 6, 'name' => 'Risk Management', 'desc' => 'Identifying and mitigating project risks', 'levels' => ['Basic', 'Proficient', 'Expert']],
        ];

        $rows = [];
        foreach ($competencies as $c) {
            $rows[] = [
                'competency_category_id' => $c['category'],
                'name' => $c['name'],
                'description' => $c['desc'],
                'proficiency_levels' => json_encode($c['levels']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('competencies')->insert($rows);
    }
}
