<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CompetenciesSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('competencies')->insert([
            [
                'competency_category_id' => 1,
                'name' => 'PHP & Laravel',
                'description' => 'Backend web development using PHP and Laravel',
                'proficiency_levels' => json_encode(['Beginner', 'Intermediate', 'Advanced']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'competency_category_id' => 2,
                'name' => 'Team Leadership',
                'description' => 'Ability to lead and motivate a team',
                'proficiency_levels' => json_encode(['Developing', 'Proficient', 'Expert']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'competency_category_id' => 3,
                'name' => 'Active Listening',
                'description' => 'Understanding and responding to others effectively',
                'proficiency_levels' => json_encode(['Basic', 'Competent', 'Mastery']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'competency_category_id' => 4,
                'name' => 'Critical Thinking',
                'description' => 'Analyzing situations and making reasoned decisions',
                'proficiency_levels' => json_encode(['Novice', 'Practitioner', 'Expert']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'competency_category_id' => 5,
                'name' => 'Product Knowledge',
                'description' => 'Understanding of the company product and market',
                'proficiency_levels' => json_encode(['Awareness', 'Working Knowledge', 'Expert']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
