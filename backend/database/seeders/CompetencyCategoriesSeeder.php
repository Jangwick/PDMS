<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CompetencyCategoriesSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $categories = [
            ['name' => 'Technical Skills', 'description' => 'Job-specific technical abilities'],
            ['name' => 'Leadership', 'description' => 'Guiding teams and driving results'],
            ['name' => 'Communication', 'description' => 'Verbal and written communication skills'],
            ['name' => 'Problem Solving', 'description' => 'Analytical and critical thinking'],
            ['name' => 'Domain Knowledge', 'description' => 'Understanding of industry and product'],
            ['name' => 'Project Management', 'description' => 'Planning, executing, and monitoring projects'],
            ['name' => 'Collaboration', 'description' => 'Working effectively with others'],
            ['name' => 'Adaptability', 'description' => 'Flexibility and resilience in changing environments'],
            ['name' => 'Customer Focus', 'description' => 'Understanding and serving customer needs'],
            ['name' => 'Innovation', 'description' => 'Creative thinking and process improvement'],
            ['name' => 'Strategic Thinking', 'description' => 'Long-term planning and vision'],
            ['name' => 'Emotional Intelligence', 'description' => 'Self-awareness and relationship management'],
        ];

        foreach ($categories as &$cat) {
            $cat['created_at'] = now();
            $cat['updated_at'] = now();
        }

        DB::table('competency_categories')->insert($categories);
    }
}
