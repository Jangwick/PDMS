<?php

namespace Database\Seeders;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class NotificationsSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $samples = [
            ['type' => 'goal_assigned', 'title' => 'New goal assigned', 'message' => 'You have been assigned a new goal: Improve API response times by 50%'],
            ['type' => 'performance_review_created', 'title' => 'Performance review scheduled', 'message' => 'A performance review has been scheduled for you in cycle Q3 2026.'],
            ['type' => 'recognition_received', 'title' => 'You received recognition', 'message' => 'You received "Team Player of the Month" from your manager.'],
            ['type' => 'course_enrolled', 'title' => 'Enrolled in course', 'message' => 'You have been enrolled in Leadership Essentials.'],
            ['type' => 'system', 'title' => 'Welcome to PDMS', 'message' => 'Your notification center is now active.'],
        ];

        User::all()->each(function (User $user) use ($samples) {
            foreach ($samples as $index => $sample) {
                $isRead = $index % 2 !== 0;

                Notification::firstOrCreate(
                    [
                        'user_id' => $user->id,
                        'type' => $sample['type'],
                        'title' => $sample['title'],
                    ],
                    [
                        'message' => $sample['message'],
                        'data' => [],
                        'is_read' => $isRead,
                        'read_at' => $isRead ? now() : null,
                    ]
                );
            }
        });
    }
}
