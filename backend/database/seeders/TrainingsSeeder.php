<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Training;
use App\Models\TrainingSession;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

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
            [
                'title' => 'Agile Methodology Workshop',
                'description' => 'Introduction to Agile frameworks including Scrum and Kanban, covering sprints, user stories, and continuous improvement.',
                'trainer' => 'David Park',
                'location' => 'Conference Room C',
                'is_mandatory' => false,
                'sessions' => [
                    [
                        'start_time' => '2026-08-12 09:00:00',
                        'end_time' => '2026-08-12 13:00:00',
                        'capacity' => 25,
                        'status' => 'completed',
                    ],
                    [
                        'start_time' => '2026-10-15 09:00:00',
                        'end_time' => '2026-10-15 13:00:00',
                        'capacity' => 25,
                        'status' => 'scheduled',
                    ],
                ],
            ],
            [
                'title' => 'Cybersecurity Best Practices',
                'description' => 'Mandatory cybersecurity training covering phishing awareness, password security, and safe browsing habits.',
                'trainer' => 'IT Security Team',
                'location' => 'Online',
                'is_mandatory' => true,
                'sessions' => [
                    [
                        'start_time' => '2026-08-05 10:00:00',
                        'end_time' => '2026-08-05 12:00:00',
                        'capacity' => 50,
                        'status' => 'completed',
                    ],
                    [
                        'start_time' => '2026-09-25 10:00:00',
                        'end_time' => '2026-09-25 12:00:00',
                        'capacity' => 50,
                        'status' => 'ongoing',
                    ],
                ],
            ],
            [
                'title' => 'Diversity & Inclusion Training',
                'description' => 'Mandatory training promoting an inclusive workplace, covering unconscious bias, cultural competence, and respectful communication.',
                'trainer' => 'Lisa Wong',
                'location' => 'Conference Room A',
                'is_mandatory' => true,
                'sessions' => [
                    [
                        'start_time' => '2026-08-28 13:00:00',
                        'end_time' => '2026-08-28 17:00:00',
                        'capacity' => 30,
                        'status' => 'completed',
                    ],
                    [
                        'start_time' => '2026-10-20 13:00:00',
                        'end_time' => '2026-10-20 17:00:00',
                        'capacity' => 30,
                        'status' => 'scheduled',
                    ],
                ],
            ],
            [
                'title' => 'Public Speaking Workshop',
                'description' => 'Hands-on workshop to improve presentation skills, overcome stage fright, and deliver impactful speeches.',
                'trainer' => 'Robert Hayes',
                'location' => 'Conference Room B',
                'is_mandatory' => false,
                'sessions' => [
                    [
                        'start_time' => '2026-09-18 14:00:00',
                        'end_time' => '2026-09-18 17:00:00',
                        'capacity' => 15,
                        'status' => 'ongoing',
                    ],
                ],
            ],
            [
                'title' => 'Time Management Seminar',
                'description' => 'Practical seminar on prioritization techniques, goal setting, and productivity tools to manage time effectively.',
                'trainer' => 'Amanda Liu',
                'location' => 'Online',
                'is_mandatory' => false,
                'sessions' => [
                    [
                        'start_time' => '2026-08-14 10:00:00',
                        'end_time' => '2026-08-14 12:00:00',
                        'capacity' => 40,
                        'status' => 'completed',
                    ],
                    [
                        'start_time' => '2026-10-08 10:00:00',
                        'end_time' => '2026-10-08 12:00:00',
                        'capacity' => 40,
                        'status' => 'scheduled',
                    ],
                ],
            ],
            [
                'title' => 'Negotiation Masterclass',
                'description' => 'Advanced negotiation techniques for business professionals, covering bargaining strategies, conflict resolution, and deal-making.',
                'trainer' => 'James Patel',
                'location' => 'Conference Room C',
                'is_mandatory' => false,
                'sessions' => [
                    [
                        'start_time' => '2026-09-12 09:00:00',
                        'end_time' => '2026-09-12 16:00:00',
                        'capacity' => 12,
                        'status' => 'ongoing',
                    ],
                ],
            ],
            [
                'title' => 'Stress Management Workshop',
                'description' => 'Workshop on managing workplace stress, building resilience, and maintaining mental well-being through mindfulness and healthy habits.',
                'trainer' => 'Dr. Karen Lee',
                'location' => 'Online',
                'is_mandatory' => false,
                'sessions' => [
                    [
                        'start_time' => '2026-08-07 13:00:00',
                        'end_time' => '2026-08-07 15:00:00',
                        'capacity' => 35,
                        'status' => 'completed',
                    ],
                    [
                        'start_time' => '2026-10-22 13:00:00',
                        'end_time' => '2026-10-22 15:00:00',
                        'capacity' => 35,
                        'status' => 'scheduled',
                    ],
                ],
            ],
            [
                'title' => 'Data Visualization Training',
                'description' => 'Learn to create compelling data visualizations using modern tools, covering chart design principles and dashboard best practices.',
                'trainer' => 'Sophia Chen',
                'location' => 'Conference Room A',
                'is_mandatory' => false,
                'sessions' => [
                    [
                        'start_time' => '2026-08-25 10:00:00',
                        'end_time' => '2026-08-25 15:00:00',
                        'capacity' => 20,
                        'status' => 'completed',
                    ],
                    [
                        'start_time' => '2026-10-28 10:00:00',
                        'end_time' => '2026-10-28 15:00:00',
                        'capacity' => 20,
                        'status' => 'scheduled',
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
                // The times above are office clock times; store the instants they mean.
                foreach (['start_time', 'end_time'] as $field) {
                    $sessionData[$field] = Carbon::parse($sessionData[$field], config('app.business_timezone'))->utc();
                }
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
