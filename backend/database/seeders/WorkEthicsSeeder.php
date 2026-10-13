<?php

namespace Database\Seeders;

use App\Models\Competency;
use App\Models\CompetencyCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class WorkEthicsSeeder extends Seeder
{
    use WithoutModelEvents;

    private const LEVEL_LABELS = ['Beginner', 'Basic', 'Intermediate', 'Advanced', 'Expert'];

    public function run(): void
    {
        $category = CompetencyCategory::firstOrCreate(
            ['name' => 'Work Ethics'],
            ['description' => 'Integrity, accountability, discipline and professionalism at work']
        );

        // Each competency gets the five default proficiency levels and one
        // sentence of observable behavior per level.
        $competencies = [
            'Integrity and Honesty' => [
                'description' => 'Tells the truth and keeps commitments even when it is uncomfortable',
                'criteria' => [
                    'Follows rules and instructions honestly when supervised.',
                    'Reports own work and mistakes truthfully without being asked.',
                    'Keeps commitments and answers honestly even under pressure.',
                    'Raises dishonesty or policy violations through the right channels.',
                    'Shapes and upholds integrity standards for others.',
                ],
            ],
            'Accountability and Ownership' => [
                'description' => 'Owns tasks and outcomes, admits mistakes, and follows through',
                'criteria' => [
                    'Completes assigned tasks when reminded and checked.',
                    'Takes responsibility for own tasks and their results.',
                    'Owns outcomes end to end and admits mistakes without excuses.',
                    'Anticipates problems and escalates or fixes them before they grow.',
                    'Builds a culture of ownership and coaches others to be accountable.',
                ],
            ],
            'Punctuality and Attendance' => [
                'description' => 'Reliable presence, on-time arrival, and proper notice for absences',
                'criteria' => [
                    'Arrives on time when reminded of schedules.',
                    'Keeps the posted schedule and gives notice when absent.',
                    'Consistently punctual to work and meetings without reminders.',
                    'Plans ahead so absences and handovers never disrupt the team.',
                    'Sets the reliability standard others plan around.',
                ],
            ],
            'Professionalism and Conduct' => [
                'description' => 'Courteous, appropriate behavior and communication at work',
                'criteria' => [
                    'Follows basic workplace etiquette when guided.',
                    'Communicates politely and appropriately with colleagues.',
                    'Stays composed and professional in difficult situations.',
                    'Handles conflicts and sensitive matters with discretion.',
                    'Models professional conduct others are pointed to as the example.',
                ],
            ],
            'Safety and Compliance Discipline' => [
                'description' => 'Follows safety rules and company policy consistently',
                'criteria' => [
                    'Follows safety rules when instructed or supervised.',
                    'Knows and follows safety and policy requirements day to day.',
                    'Reports hazards and policy violations promptly.',
                    'Keeps own and team work compliant under deadline pressure.',
                    'Improves safety and compliance practices for the whole team.',
                ],
            ],
            'Teamwork and Respect' => [
                'description' => 'Cooperates with colleagues, respects differences, and shares credit',
                'criteria' => [
                    'Works alongside others and follows team agreements.',
                    'Cooperates willingly and treats teammates respectfully.',
                    'Helps teammates and gives constructive feedback.',
                    'Resolves friction respectfully and shares credit for wins.',
                    'Builds an inclusive team culture others want to join.',
                ],
            ],
        ];

        foreach ($competencies as $name => $data) {
            $competency = Competency::firstOrCreate(
                ['competency_category_id' => $category->id, 'name' => $name],
                [
                    'description' => $data['description'],
                    'proficiency_levels' => self::LEVEL_LABELS,
                    'is_active' => true,
                ]
            );

            foreach ($data['criteria'] as $i => $criteria) {
                // The model maps to the wrong table name, so rows go through the query builder.
                $exists = DB::table('competency_level_criteria')
                    ->where('competency_id', $competency->id)->where('level', $i + 1)
                    ->exists();
                if (! $exists) {
                    DB::table('competency_level_criteria')->insert([
                        'competency_id' => $competency->id,
                        'level' => $i + 1,
                        'label' => self::LEVEL_LABELS[$i],
                        'criteria' => $criteria,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }
}
