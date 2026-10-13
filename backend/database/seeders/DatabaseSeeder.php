<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            UsersSeeder::class,
            DepartmentsSeeder::class,
            JobPositionsSeeder::class,
            EmployeesSeeder::class,
            CompetencyCategoriesSeeder::class,
            CompetenciesSeeder::class,
            WorkEthicsSeeder::class,
            SkillSeeder::class,
            GoalsSeeder::class,
            KpisSeeder::class,
            PerformanceSeeder::class,
            CoursesSeeder::class,
            EnrollmentsSeeder::class,
            TrainingsSeeder::class,
            SuccessionSeeder::class,
            RecognitionsSeeder::class,
            NotificationsSeeder::class,
            // Trainer account + profile + assignments (needs trainings/courses seeded).
            TrainerDemoSeeder::class,
            // A published demo exam on the trainer's training.
            ExamDemoSeeder::class,
            // A published demo exam on the "Cybersecurity" training, when it exists.
            CybersecurityExamSeeder::class,
            // Seeding runs without model events, so this also calculates the sourced KPIs.
            KpiDemoSeeder::class,
            // Vacant positions + qualification lists; needs competencies, skills and trainings seeded.
            VacancyDemoSeeder::class,
            // 12 months of demo HR2 figures per @example.com employee (Phase 5).
            WorkforceDemoSeeder::class,
            // Skill ratings per demo employee — feeds competency suggestions + ML features.
            SkillsDemoSeeder::class,
        ]);
    }
}
