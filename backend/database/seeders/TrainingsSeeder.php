<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Training;
use App\Models\TrainingSession;
use Illuminate\Database\Seeder;

class TrainingsSeeder extends Seeder
{
    public function run(): void
    {
        $trainings = [
            [
                'title' => 'Workplace Safety Training',
                'description' => 'Mandatory safety training covering emergency procedures, hazard identification, and workplace safety protocols.',
                'trainer' => 'Sarah Johnson',
                'location' => 'Conference Room A',
                'is_mandatory' => true,
                'sessions' => [
                    [
                        'start_time' => '2026-09-15 09:00:00',
                        'end_time' => '2026-09-15 12:00:00',
                        'capacity' => 30,
                        'status' => 'scheduled',
                    ],
                    [
                        'start_time' => '2026-09-22 09:00:00',
                        'end_time' => '2026-09-22 12:00:00',
                        'capacity' => 30,
                        'status' => 'scheduled',
                    ],
                ],
            ],
            [
                'title' => 'Advanced Laravel Workshop',
                'description' => 'Deep dive into advanced Laravel topics including queues, events, broadcasting, and testing.',
                'trainer' => 'Michael Chen',
                'location' => 'Online (Zoom)',
                'is_mandatory' => false,
                'sessions' => [
                    [
                        'start_time' => '2026-09-10 14:00:00',
                        'end_time' => '2026-09-10 17:00:00',
                        'capacity' => 20,
                        'status' => 'scheduled',
                    ],
                ],
            ],
            [
                'title' => 'Effective Leadership Program',
                'description' => 'A comprehensive leadership development program for new and aspiring managers.',
                'trainer' => 'Emily Rodriguez',
                'location' => 'Conference Room B',
                'is_mandatory' => false,
                'sessions' => [
                    [
                        'start_time' => '2026-08-20 10:00:00',
                        'end_time' => '2026-08-20 16:00:00',
                        'capacity' => 15,
                        'status' => 'completed',
                    ],
                    [
                        'start_time' => '2026-10-05 10:00:00',
                        'end_time' => '2026-10-05 16:00:00',
                        'capacity' => 15,
                        'status' => 'scheduled',
                    ],
                ],
            ],
            [
                'title' => 'Data Privacy Compliance',
                'description' => 'Mandatory compliance training on data protection regulations and company privacy policies.',
                'trainer' => 'Legal Department',
                'location' => 'Online (Self-paced)',
                'is_mandatory' => true,
                'sessions' => [
                    [
                        'start_time' => '2026-09-01 00:00:00',
                        'end_time' => '2026-09-30 23:59:00',
                        'capacity' => 100,
                        'status' => 'ongoing',
                    ],
                ],
            ],
        ];

        foreach ($trainings as $trainingData) {
            $sessions = $trainingData['sessions'];
            unset($trainingData['sessions']);

            $training = Training::create($trainingData);

            foreach ($sessions as $sessionData) {
                $sessionData['training_id'] = $training->id;
                $session = TrainingSession::create($sessionData);

                // Add some attendance for completed sessions
                if ($session->status === 'completed') {
                    $employeeIds = [1, 3, 5];
                    foreach ($employeeIds as $empId) {
                        Attendance::create([
                            'training_session_id' => $session->id,
                            'employee_id' => $empId,
                            'status' => $empId === 5 ? 'late' : 'present',
                        ]);
                    }
                }
            }
        }
    }
}
