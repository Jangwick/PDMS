<?php

namespace Database\Seeders;

use App\Models\Competency;
use App\Models\JobPosition;
use App\Models\PositionQualification;
use App\Models\Skill;
use App\Models\Training;
use Illuminate\Database\Seeder;

/**
 * Panel item 8 demo: two plant positions with open seats and a qualification
 * list each, so the Vacancies tab and the fit scores have something to chew
 * on. Idempotent — every write is firstOrCreate/update, safe to re-run on
 * the shared database. Refs are looked up by name and skipped when absent.
 */
class VacancyDemoSeeder extends Seeder
{
    public function run(): void
    {
        $positions = JobPosition::whereIn('code', ['PS-001', 'SO-001'])->orderBy('id')->get()->values();
        if ($positions->count() < 2) {
            $positions = JobPosition::where('is_active', true)->orderBy('id')->limit(2)->get();
        }
        if ($positions->isEmpty()) {
            return;
        }

        $vacancy = [
            ['headcount' => 3, 'vacancies' => 1, 'vacant_since' => now()->subDays(120)->toDateString()],
            ['headcount' => 3, 'vacancies' => 1, 'vacant_since' => now()->subDays(60)->toDateString()],
        ];

        foreach ($positions as $i => $position) {
            $position->update($vacancy[$i % 2] + [
                'education_requirement' => 'Bachelor\'s degree or equivalent experience',
                'experience_years_required' => 2,
            ]);
        }

        $requirements = [
            // First vacant position (Production Supervisor in the seeded set).
            [
                ['type' => 'competency', 'ref' => ['competency', 'name', 'Team Leadership'], 'min_level' => 3, 'is_required' => true, 'weight' => 3],
                ['type' => 'skill', 'ref' => ['skill', 'name', 'Decision Making'], 'min_level' => 3, 'is_required' => false, 'weight' => 1],
                ['type' => 'training', 'ref' => ['training', 'title', 'Effective Leadership Program'], 'is_required' => true, 'weight' => 2],
                ['type' => 'education', 'description' => 'Bachelor\'s degree in engineering or related field', 'is_required' => true, 'weight' => 1],
            ],
            // Second vacant position (Safety Officer in the seeded set).
            [
                ['type' => 'competency', 'ref' => ['competency', 'name', 'Safety and Compliance Discipline'], 'min_level' => 3, 'is_required' => true, 'weight' => 3],
                ['type' => 'training', 'ref' => ['training', 'title', 'Workplace Safety Training'], 'is_required' => true, 'weight' => 2],
                ['type' => 'experience', 'min_level' => 2, 'description' => 'At least 2 years in a plant or safety role', 'is_required' => false, 'weight' => 1],
                ['type' => 'certification', 'ref' => ['competency', 'name', 'Risk Management'], 'description' => 'Safety-related certification', 'is_required' => false, 'weight' => 1],
            ],
        ];

        foreach ($positions as $i => $position) {
            foreach ($requirements[$i % 2] as $requirement) {
                $attributes = ['job_position_id' => $position->id, 'type' => $requirement['type']];
                $values = [
                    'min_level' => $requirement['min_level'] ?? null,
                    'description' => $requirement['description'] ?? null,
                    'is_required' => $requirement['is_required'] ?? true,
                    'weight' => $requirement['weight'] ?? 1,
                ];

                if (isset($requirement['ref'])) {
                    [$kind, $column, $name] = $requirement['ref'];
                    $target = match ($kind) {
                        'competency' => Competency::where($column, $name)->first(),
                        'skill' => Skill::where($column, $name)->first(),
                        'training' => Training::where($column, $name)->first(),
                    };
                    if (! $target) {
                        continue;
                    }
                    $attributes[$kind.'_id'] = $target->id;
                }

                PositionQualification::firstOrCreate($attributes, $values);
            }
        }
    }
}
