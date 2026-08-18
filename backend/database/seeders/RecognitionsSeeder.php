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
            [
                'name' => 'Creativity',
                'description' => 'Recognizes employees who bring fresh ideas and creative approaches to their work.',
                'points' => 15,
            ],
            [
                'name' => 'Mentorship',
                'description' => 'Awarded for dedicated mentorship and knowledge sharing with colleagues.',
                'points' => 20,
            ],
            [
                'name' => 'Reliability',
                'description' => 'Recognizes employees who consistently deliver dependable and consistent results.',
                'points' => 10,
            ],
            [
                'name' => 'Initiative',
                'description' => 'For proactively taking ownership and driving new ideas and improvements.',
                'points' => 20,
            ],
            [
                'name' => 'Collaboration',
                'description' => 'Recognizes cross-functional collaboration and building strong working relationships.',
                'points' => 15,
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
            [
                'name' => 'Customer Champion',
                'description' => 'Awarded for consistently delivering outstanding customer experiences.',
                'icon' => 'bi-award-fill',
                'criteria' => 'Receive 5 Customer Excellence recognitions.',
                'points' => 80,
            ],
            [
                'name' => 'Reliable Performer',
                'description' => 'For employees who consistently deliver dependable results.',
                'icon' => 'bi-shield-fill-check',
                'criteria' => 'Receive 5 Reliability recognitions.',
                'points' => 45,
            ],
            [
                'name' => 'Creative Thinker',
                'description' => 'Awarded for bringing creative and original ideas to the organization.',
                'icon' => 'bi-palette-fill',
                'criteria' => 'Receive 4 Creativity recognitions.',
                'points' => 55,
            ],
            [
                'name' => 'Initiative Taker',
                'description' => 'For employees who proactively take initiative and drive improvements.',
                'icon' => 'bi-rocket-takeoff-fill',
                'criteria' => 'Receive 3 Initiative recognitions.',
                'points' => 50,
            ],
            [
                'name' => 'Collaboration Star',
                'description' => 'Awarded for exceptional cross-functional collaboration.',
                'icon' => 'bi-people-fill',
                'criteria' => 'Receive 5 Collaboration recognitions.',
                'points' => 45,
            ],
            [
                'name' => 'Mentorship Master',
                'description' => 'For outstanding dedication to mentoring and developing colleagues.',
                'icon' => 'bi-book-fill',
                'criteria' => 'Receive 5 Mentorship recognitions.',
                'points' => 70,
            ],
            [
                'name' => 'Peak Performer',
                'description' => 'The highest recognition for sustained peak performance and excellence.',
                'icon' => 'bi-fire',
                'criteria' => 'Receive 15+ recognitions with approved status across all categories.',
                'points' => 90,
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
            // --- New recognitions (8-25) ---
            [
                'from_employee_id' => 4, // Manager Two
                'to_employee_id' => 11,  // Employee Seven
                'recognition_category_id' => $categoryMap['Creativity'],
                'badge_id' => $badgeMap['Creative Thinker'],
                'title' => 'Redesigned onboarding experience',
                'description' => 'Employee Seven redesigned the employee onboarding flow with a fresh, creative approach that improved new hire satisfaction scores by 35%.',
                'points' => 15,
                'status' => 'approved',
                'recognized_at' => '2026-06-05 10:30:00',
                'approved_by' => 1,
                'approved_at' => '2026-06-06 09:00:00',
            ],
            [
                'from_employee_id' => 3, // Manager One
                'to_employee_id' => 12,  // Employee Eight
                'recognition_category_id' => $categoryMap['Mentorship'],
                'badge_id' => $badgeMap['Mentorship Master'],
                'title' => 'Outstanding mentorship program leadership',
                'description' => 'Employee Eight led the company-wide mentorship program, pairing 15 junior employees with senior mentors and organizing monthly knowledge-sharing sessions.',
                'points' => 20,
                'status' => 'approved',
                'recognized_at' => '2026-06-12 14:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-06-13 10:00:00',
            ],
            [
                'from_employee_id' => 5, // Employee One
                'to_employee_id' => 13,  // Employee Nine
                'recognition_category_id' => $categoryMap['Reliability'],
                'badge_id' => $badgeMap['Reliable Performer'],
                'title' => 'Consistent delivery across all sprints',
                'description' => 'Employee Nine has delivered every sprint commitment on time for the past 6 months with zero critical defects, setting a reliability benchmark for the team.',
                'points' => 10,
                'status' => 'approved',
                'recognized_at' => '2026-06-18 09:15:00',
                'approved_by' => 1,
                'approved_at' => '2026-06-19 08:45:00',
            ],
            [
                'from_employee_id' => 4, // Manager Two
                'to_employee_id' => 14,  // Employee Ten
                'recognition_category_id' => $categoryMap['Initiative'],
                'badge_id' => $badgeMap['Initiative Taker'],
                'title' => 'Proactively launched security audit',
                'description' => 'Employee Ten proactively initiated and completed a full security audit of the platform, identifying and patching 3 critical vulnerabilities before they could be exploited.',
                'points' => 20,
                'status' => 'approved',
                'recognized_at' => '2026-06-22 11:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-06-23 09:30:00',
            ],
            [
                'from_employee_id' => 7, // Employee Three
                'to_employee_id' => 15,  // Employee Eleven
                'recognition_category_id' => $categoryMap['Collaboration'],
                'badge_id' => $badgeMap['Collaboration Star'],
                'title' => 'Cross-department workflow optimization',
                'description' => 'Employee Eleven worked across three departments to streamline the approval workflow, reducing average processing time from 5 days to 2 days.',
                'points' => 15,
                'status' => 'approved',
                'recognized_at' => '2026-06-28 13:30:00',
                'approved_by' => 1,
                'approved_at' => '2026-06-29 10:00:00',
            ],
            [
                'from_employee_id' => 3, // Manager One
                'to_employee_id' => 16,  // Employee Twelve
                'recognition_category_id' => $categoryMap['Customer Excellence'],
                'badge_id' => $badgeMap['Customer Champion'],
                'title' => 'Achieved 98% customer satisfaction score',
                'description' => 'Employee Twelve maintained a 98% customer satisfaction score over the quarter, handling over 200 support tickets with consistently positive feedback.',
                'points' => 15,
                'status' => 'approved',
                'recognized_at' => '2026-07-02 10:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-07-03 09:00:00',
            ],
            [
                'from_employee_id' => 6, // Employee Two
                'to_employee_id' => 17,  // Employee Thirteen
                'recognition_category_id' => $categoryMap['Going Above & Beyond'],
                'badge_id' => null,
                'title' => 'Volunteered for emergency server migration',
                'description' => 'Employee Thirteen stepped up during an emergency server migration, working through the night to ensure all services were restored by morning.',
                'points' => 30,
                'status' => 'approved',
                'recognized_at' => '2026-07-07 08:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-07-08 09:00:00',
            ],
            [
                'from_employee_id' => 4, // Manager Two
                'to_employee_id' => 18,  // Employee Fourteen
                'recognition_category_id' => $categoryMap['Creativity'],
                'badge_id' => null,
                'title' => 'Creative marketing campaign concept',
                'description' => 'Employee Fourteen developed a creative marketing campaign concept that went viral on social media, generating a 50% increase in brand awareness.',
                'points' => 15,
                'status' => 'pending',
                'recognized_at' => '2026-07-10 15:00:00',
            ],
            [
                'from_employee_id' => 5, // Employee One
                'to_employee_id' => 19,  // Employee Fifteen
                'recognition_category_id' => $categoryMap['Mentorship'],
                'badge_id' => null,
                'title' => 'Peer mentoring for new hires',
                'description' => 'Employee Fifteen dedicated time each week to mentor three new hires, helping them get up to speed on the codebase and company processes.',
                'points' => 20,
                'status' => 'approved',
                'recognized_at' => '2026-07-14 11:30:00',
                'approved_by' => 1,
                'approved_at' => '2026-07-15 09:00:00',
            ],
            [
                'from_employee_id' => 3, // Manager One
                'to_employee_id' => 20,  // Employee Sixteen
                'recognition_category_id' => $categoryMap['Reliability'],
                'badge_id' => null,
                'title' => 'Zero missed deadlines this quarter',
                'description' => 'Employee Sixteen completed all 12 assigned tasks this quarter ahead of schedule with high quality, demonstrating outstanding reliability.',
                'points' => 10,
                'status' => 'approved',
                'recognized_at' => '2026-07-18 10:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-07-19 08:30:00',
            ],
            [
                'from_employee_id' => 8, // Employee Four
                'to_employee_id' => 21,  // Employee Seventeen
                'recognition_category_id' => $categoryMap['Initiative'],
                'badge_id' => null,
                'title' => 'Proposed cost-saving vendor switch',
                'description' => 'Employee Seventeen proactively researched and proposed a vendor switch that is projected to save the company $15,000 annually.',
                'points' => 20,
                'status' => 'pending',
                'recognized_at' => '2026-07-24 14:30:00',
            ],
            [
                'from_employee_id' => 4, // Manager Two
                'to_employee_id' => 22,  // Employee Eighteen
                'recognition_category_id' => $categoryMap['Collaboration'],
                'badge_id' => null,
                'title' => 'Bridged gap between dev and design teams',
                'description' => 'Employee Eighteen facilitated a series of workshops that improved collaboration between the development and design teams, resulting in smoother project handoffs.',
                'points' => 15,
                'status' => 'approved',
                'recognized_at' => '2026-07-28 09:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-07-29 10:00:00',
            ],
            [
                'from_employee_id' => 3, // Manager One
                'to_employee_id' => 23,  // Employee Nineteen
                'recognition_category_id' => $categoryMap['Leadership'],
                'badge_id' => null,
                'title' => 'Led crisis response during outage',
                'description' => 'Employee Nineteen took charge during a major system outage, coordinating the response team and restoring service within 45 minutes.',
                'points' => 25,
                'status' => 'approved',
                'recognized_at' => '2026-08-03 16:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-08-04 09:00:00',
            ],
            [
                'from_employee_id' => 6, // Employee Two
                'to_employee_id' => 24,  // Employee Twenty
                'recognition_category_id' => $categoryMap['Teamwork'],
                'badge_id' => null,
                'title' => 'Supported team during peak workload',
                'description' => 'Employee Twenty voluntarily took on additional responsibilities to help the team meet deadlines during a period of peak workload.',
                'points' => 10,
                'status' => 'rejected',
                'recognized_at' => '2026-08-07 12:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-08-08 09:00:00',
            ],
            [
                'from_employee_id' => 4, // Manager Two
                'to_employee_id' => 25,  // Employee Twenty-One
                'recognition_category_id' => $categoryMap['Going Above & Beyond'],
                'badge_id' => $badgeMap['Peak Performer'],
                'title' => 'Exceptional year-long performance',
                'description' => 'Employee Twenty-One has demonstrated sustained peak performance throughout the year, exceeding every goal and earning recognition across multiple categories.',
                'points' => 30,
                'status' => 'approved',
                'recognized_at' => '2026-08-14 10:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-08-15 09:00:00',
            ],
            [
                'from_employee_id' => 5, // Employee One
                'to_employee_id' => 9,   // Employee Five
                'recognition_category_id' => $categoryMap['Innovation'],
                'badge_id' => null,
                'title' => 'Novel approach to data visualization',
                'description' => 'Employee Five developed a novel data visualization approach that made complex metrics accessible to non-technical stakeholders.',
                'points' => 20,
                'status' => 'pending',
                'recognized_at' => '2026-08-18 14:00:00',
            ],
            [
                'from_employee_id' => 3, // Manager One
                'to_employee_id' => 11,  // Employee Seven
                'recognition_category_id' => $categoryMap['Initiative'],
                'badge_id' => null,
                'title' => 'Self-started documentation overhaul',
                'description' => 'Employee Seven independently initiated a comprehensive overhaul of the project documentation, making it significantly more useful for the entire team.',
                'points' => 20,
                'status' => 'rejected',
                'recognized_at' => '2026-08-20 11:00:00',
                'approved_by' => 1,
                'approved_at' => '2026-08-21 09:00:00',
            ],
            [
                'from_employee_id' => 7, // Employee Three
                'to_employee_id' => 12,  // Employee Eight
                'recognition_category_id' => $categoryMap['Collaboration'],
                'badge_id' => null,
                'title' => 'Built cross-team knowledge base',
                'description' => 'Employee Eight built a shared knowledge base that brought together resources from engineering, product, and support teams into a single searchable hub.',
                'points' => 15,
                'status' => 'approved',
                'recognized_at' => '2026-08-25 10:30:00',
                'approved_by' => 1,
                'approved_at' => '2026-08-26 09:00:00',
            ],
        ];

        foreach ($recognitions as $rec) {
            Recognition::create($rec);
        }
    }
}
