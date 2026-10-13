<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\EmployeeSkill;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Panel demo: skill ratings for the seeded @example.com employees — the
 * Competency page's skill table, the suggested competency level and the ML
 * skills_avg feature all read employee_skills, which the base seeders leave
 * empty. Each employee gets a deterministic 4–8 skills at levels 1–5 that
 * loosely track a per-employee "quality" so the demo reads plausibly.
 * Idempotent: updateOrCreate on (employee_id, skill_id).
 */
class SkillsDemoSeeder extends Seeder
{
    use WithoutModelEvents;

    private const EVIDENCE = [
        1 => 'Needs close guidance; still learning the basics.',
        2 => 'Can do routine tasks; asks for help on edge cases.',
        3 => 'Works independently on standard assignments.',
        4 => 'Handles complex cases and reviews peers\' work.',
        5 => 'Reference point for the team; sets the standard.',
    ];

    public function run(): void
    {
        $assessor = User::whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->first();

        $skills = Skill::where('is_active', true)->orderBy('id')->pluck('id');
        if ($skills->isEmpty()) {
            return;
        }

        $written = 0;
        Employee::whereHas('user', fn ($q) => $q->where('email', 'like', '%@example.com'))
            ->orderBy('id')
            ->get()
            ->each(function (Employee $employee) use ($skills, $assessor, &$written) {
                $quality = 1 + ($employee->id * 37 % 5); // latent 1–5, deterministic
                $take = 4 + ($employee->id % 5); // 4–8 skills per employee

                $picked = $skills->sortBy(fn ($id) => (($id * 13 + $employee->id * 7) % 97))->take($take);

                foreach ($picked as $skillId) {
                    $jitter = (($skillId + $employee->id) % 3) - 1; // -1..1
                    $level = max(1, min(5, $quality + $jitter));

                    EmployeeSkill::updateOrCreate(
                        ['employee_id' => $employee->id, 'skill_id' => $skillId],
                        [
                            'level' => $level,
                            'assessed_at' => now()->subDays(($employee->id + $skillId) % 60),
                            'assessed_by' => $assessor?->id,
                            'evidence' => self::EVIDENCE[$level],
                        ]
                    );
                    $written++;
                }
            });

        $this->command?->info(sprintf('%4d skill ratings', $written));
    }
}
