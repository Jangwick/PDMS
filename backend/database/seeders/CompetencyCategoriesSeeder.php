<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CompetencyCategoriesSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('competency_categories')->insert([
            ['name' => 'Technical Skills', 'description' => 'Job-specific technical abilities', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Leadership', 'description' => 'Guiding teams and driving results', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Communication', 'description' => 'Verbal and written communication skills', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Problem Solving', 'description' => 'Analytical and critical thinking', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Domain Knowledge', 'description' => 'Understanding of industry and product', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}
