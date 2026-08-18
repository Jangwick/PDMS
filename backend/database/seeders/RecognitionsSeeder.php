<?php

namespace Database\Seeders;

use App\Models\Badge;
use App\Models\Recognition;
use App\Models\RecognitionCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RecognitionsSeeder extends Seeder
{
    public function run(): void
    {
        // Recognition Categories
        $categories = [
            [
                'name' => 'Teamwork',
                'description' => 'Recognizes employees who demonstrate exceptional collaboration and team spirit.',
                'points' => 10,
            ],
            [
                'name' => 'Innovation',
                'description' => 'Awarded for creative problem-solving and innovative contributions.',
                'points' => 20,
            ],
            [
                'name' => 'Leadership',
                'description' => 'Recognizes outstanding leadership and mentorship.',
                'points' => 25,
            ],
            [
                'name' => 'Customer Excellence',
                'description' => 'For going above and beyond in serving customers or stakeholders.',
                'points' => 15,
            ],
            [
                'name' => 'Going Above & Beyond',
                'description' => 'For extraordinary effort beyond normal job responsibilities.',
                'points' => 30,
            ],
        ];

        $categoryMap = [];
        foreach ($categories as $cat) {
            $category = RecognitionCategory::create($cat);
            $categoryMap[$cat['name']] = $category->id;
        }

        // Badges
        $badges = [
            [
                'name' => 'Team Player',
                'description' => 'Awarded for outstanding teamwork and collaboration.',
                'icon' => 'bi-people-fill',
                'criteria' => 'Receive 5 Teamwork recognitions.',
                'points' => 50,
            ],
            [
                'name' => 'Innovator',
                'description' => 'Awarded for creative thinking and innovation.',
                'icon' => 'bi-lightbulb-fill',
                'criteria' => 'Receive 3 Innovation recognitions.',
                'points' => 60,
            ],
            [
                'name' => 'Rising Star',
                'description' => 'For employees who show exceptional potential early on.',
                'icon' => 'bi-star-fill',
                'criteria' => 'Recognized by 3+ different people within 6 months.',
                'points' => 40,
            ],
            [
                'name' => 'Excellence Award',
                'description' => 'The highest honor for consistent excellence.',
                'icon' => 'bi-trophy-fill',
                'criteria' => 'Receive 10+ recognitions across all categories.',
                'points' => 100,
            ],
            [
                'name' => 'Mentor',
                'description' => 'For exceptional mentorship and knowledge sharing.',
                'icon' => 'bi-mortarboard-fill',
                'criteria' => 'Receive 5 Leadership recognitions.',
                'points' => 75,
            ],
        ];

        $badgeMap = [];
        foreach ($badges as $badge) {
            $b = Badge::create($badge);
            $badgeMap[$badge['name']] = $b->id;
        }

        // Recognitions
        $recognitions = [
            [
                'from_employee_id' => 3, // Manager One
                'to_employee_id' => 5,   // Employee One
                'recognition_category_id' => $categoryMap['Teamwork'],
                'badge_id' => $badgeMap['Team Player'],
                'title' => 'Outstanding collaboration on Q3 project',
                'description' => 'Employee One consistently went above expectations to support the team during the Q3 product launch, staying late and helping others debug issues.',
                'points' => 10,
                'status' => 'approved',
                'recognized_at' => '2026-07-15 10:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-07-16 09:00:00',
            ],
            [
                'from_employee_id' => 4, // Manager Two
                'to_employee_id' => 6,   // Employee Two
                'recognition_category_id' => $categoryMap['Innovation'],
                'badge_id' => $badgeMap['Innovator'],
                'title' => 'Process automation initiative',
                'description' => 'Employee Two designed and implemented an automated testing pipeline that reduced deployment time by 40%.',
                'points' => 20,
                'status' => 'approved',
                'recognized_at' => '2026-07-20 14:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-07-21 10:00:00',
            ],
            [
                'from_employee_id' => 3, // Manager One
                'to_employee_id' => 7,   // Employee Three
                'recognition_category_id' => $categoryMap['Leadership'],
                'badge_id' => $badgeMap['Mentor'],
                'title' => 'Mentoring junior developers',
                'description' => 'Employee Three has been mentoring two junior developers, holding weekly code reviews and sharing knowledge generously.',
                'points' => 25,
                'status' => 'approved',
                'recognized_at' => '2026-08-01 11:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-08-02 08:30:00',
            ],
            [
                'from_employee_id' => 5, // Employee One
                'to_employee_id' => 8,   // Employee Four
                'recognition_category_id' => $categoryMap['Customer Excellence'],
                'badge_id' => null,
                'title' => 'Resolved critical client issue',
                'description' => 'Employee Four handled a critical client escalation with professionalism and resolved it within 2 hours.',
                'points' => 15,
                'status' => 'pending',
                'recognized_at' => '2026-08-10 16:00:00',
            ],
            [
                'from_employee_id' => 4, // Manager Two
                'to_employee_id' => 9,   // Employee Five
                'recognition_category_id' => $categoryMap['Going Above & Beyond'],
                'badge_id' => $badgeMap['Rising Star'],
                'title' => 'Weekend deployment support',
                'description' => 'Employee Five volunteered to support a weekend deployment that ensured zero downtime for customers.',
                'points' => 30,
                'status' => 'approved',
                'recognized_at' => '2026-08-05 09:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-08-06 10:00:00',
            ],
            [
                'from_employee_id' => 6, // Employee Two
                'to_employee_id' => 5,   // Employee One
                'recognition_category_id' => $categoryMap['Teamwork'],
                'badge_id' => null,
                'title' => 'Peer appreciation for pair programming',
                'description' => 'Thanks for the productive pair programming session that helped me solve the authentication bug.',
                'points' => 10,
                'status' => 'pending',
                'recognized_at' => '2026-08-12 13:00:00',
            ],
            [
                'from_employee_id' => 3, // Manager One
                'to_employee_id' => 10,  // Employee Six
                'recognition_category_id' => $categoryMap['Innovation'],
                'badge_id' => null,
                'title' => 'New feature proposal',
                'description' => 'Employee Six proposed a new feature that could improve user engagement by 25% based on customer feedback analysis.',
                'points' => 20,
                'status' => 'rejected',
                'recognized_at' => '2026-08-08 15:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-08-09 09:00:00',
            ],
        ];

        foreach ($recognitions as $rec) {
            Recognition::create($rec);
        }
    }
}
