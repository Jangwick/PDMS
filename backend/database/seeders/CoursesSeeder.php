<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Database\Seeder;

class CoursesSeeder extends Seeder
{
    public function run(): void
    {
        $courses = [
            [
                'title' => 'Laravel Fundamentals',
                'description' => 'Learn the basics of Laravel framework including routing, controllers, Eloquent, and Blade.',
                'category' => 'Technical',
                'duration_minutes' => 180,
                'is_published' => true,
                'modules' => [
                    ['title' => 'Getting Started', 'order_index' => 0, 'lessons' => [
                        ['title' => 'Installation & Setup', 'duration_minutes' => 15, 'order_index' => 0],
                        ['title' => 'Project Structure', 'duration_minutes' => 20, 'order_index' => 1],
                    ]],
                    ['title' => 'Routing & Controllers', 'order_index' => 1, 'lessons' => [
                        ['title' => 'Defining Routes', 'duration_minutes' => 25, 'order_index' => 0],
                        ['title' => 'Controller Basics', 'duration_minutes' => 30, 'order_index' => 1],
                    ]],
                    ['title' => 'Eloquent ORM', 'order_index' => 2, 'lessons' => [
                        ['title' => 'Models & Migrations', 'duration_minutes' => 35, 'order_index' => 0],
                        ['title' => 'Relationships', 'duration_minutes' => 40, 'order_index' => 1],
                    ]],
                ],
            ],
            [
                'title' => 'Effective Communication Skills',
                'description' => 'Develop essential communication skills for workplace success.',
                'category' => 'Soft Skills',
                'duration_minutes' => 120,
                'is_published' => true,
                'modules' => [
                    ['title' => 'Foundations', 'order_index' => 0, 'lessons' => [
                        ['title' => 'Active Listening', 'duration_minutes' => 20, 'order_index' => 0],
                        ['title' => 'Clear Writing', 'duration_minutes' => 25, 'order_index' => 1],
                    ]],
                    ['title' => 'Workplace Communication', 'order_index' => 1, 'lessons' => [
                        ['title' => 'Giving Feedback', 'duration_minutes' => 30, 'order_index' => 0],
                        ['title' => 'Difficult Conversations', 'duration_minutes' => 35, 'order_index' => 1],
                    ]],
                ],
            ],
            [
                'title' => 'Leadership Essentials',
                'description' => 'Build core leadership competencies for new and aspiring managers.',
                'category' => 'Leadership',
                'duration_minutes' => 150,
                'is_published' => true,
                'modules' => [
                    ['title' => 'Leading Teams', 'order_index' => 0, 'lessons' => [
                        ['title' => 'Team Dynamics', 'duration_minutes' => 25, 'order_index' => 0],
                        ['title' => 'Motivating Others', 'duration_minutes' => 30, 'order_index' => 1],
                    ]],
                ],
            ],
            [
                'title' => 'React Modern Patterns',
                'description' => 'Explore modern React patterns including hooks, context, and suspense.',
                'category' => 'Technical',
                'duration_minutes' => 200,
                'is_published' => false,
                'modules' => [
                    ['title' => 'Hooks Deep Dive', 'order_index' => 0, 'lessons' => [
                        ['title' => 'useState & useEffect', 'duration_minutes' => 30, 'order_index' => 0],
                        ['title' => 'Custom Hooks', 'duration_minutes' => 35, 'order_index' => 1],
                    ]],
                ],
            ],
            [
                'title' => 'Data Analysis with Python',
                'description' => 'Learn data analysis techniques using Python, pandas, and visualization libraries.',
                'category' => 'Technical',
                'duration_minutes' => 160,
                'is_published' => true,
                'modules' => [
                    ['title' => 'Introduction to Pandas', 'order_index' => 0, 'lessons' => [
                        ['title' => 'DataFrames & Series', 'duration_minutes' => 25, 'order_index' => 0],
                        ['title' => 'Data Cleaning', 'duration_minutes' => 30, 'order_index' => 1],
                    ]],
                    ['title' => 'Visualization Basics', 'order_index' => 1, 'lessons' => [
                        ['title' => 'Matplotlib Fundamentals', 'duration_minutes' => 25, 'order_index' => 0],
                    ]],
                ],
            ],
            [
                'title' => 'Project Management Basics',
                'description' => 'Master the fundamentals of project management including planning, execution, and monitoring.',
                'category' => 'Project Management',
                'duration_minutes' => 140,
                'is_published' => true,
                'modules' => [
                    ['title' => 'Project Planning', 'order_index' => 0, 'lessons' => [
                        ['title' => 'Defining Scope', 'duration_minutes' => 20, 'order_index' => 0],
                        ['title' => 'Creating a Schedule', 'duration_minutes' => 25, 'order_index' => 1],
                    ]],
                    ['title' => 'Execution & Monitoring', 'order_index' => 1, 'lessons' => [
                        ['title' => 'Tracking Progress', 'duration_minutes' => 25, 'order_index' => 0],
                    ]],
                ],
            ],
            [
                'title' => 'Customer Service Excellence',
                'description' => 'Develop outstanding customer service skills to delight and retain customers.',
                'category' => 'Soft Skills',
                'duration_minutes' => 100,
                'is_published' => true,
                'modules' => [
                    ['title' => 'Customer Interactions', 'order_index' => 0, 'lessons' => [
                        ['title' => 'First Impressions', 'duration_minutes' => 20, 'order_index' => 0],
                        ['title' => 'Handling Complaints', 'duration_minutes' => 30, 'order_index' => 1],
                    ]],
                ],
            ],
            [
                'title' => 'Cybersecurity Awareness',
                'description' => 'Understand common cyber threats and learn best practices to stay secure online.',
                'category' => 'Technical',
                'duration_minutes' => 90,
                'is_published' => true,
                'modules' => [
                    ['title' => 'Threat Landscape', 'order_index' => 0, 'lessons' => [
                        ['title' => 'Phishing & Social Engineering', 'duration_minutes' => 20, 'order_index' => 0],
                        ['title' => 'Password Security', 'duration_minutes' => 15, 'order_index' => 1],
                    ]],
                    ['title' => 'Safe Practices', 'order_index' => 1, 'lessons' => [
                        ['title' => 'Secure Browsing', 'duration_minutes' => 10, 'order_index' => 0],
                    ]],
                ],
            ],
            [
                'title' => 'Negotiation Skills',
                'description' => 'Learn proven negotiation techniques to reach win-win agreements in any situation.',
                'category' => 'Soft Skills',
                'duration_minutes' => 110,
                'is_published' => true,
                'modules' => [
                    ['title' => 'Negotiation Fundamentals', 'order_index' => 0, 'lessons' => [
                        ['title' => 'Preparing for Negotiation', 'duration_minutes' => 25, 'order_index' => 0],
                        ['title' => 'Bargaining Strategies', 'duration_minutes' => 30, 'order_index' => 1],
                    ]],
                ],
            ],
            [
                'title' => 'Cloud Computing Fundamentals',
                'description' => 'Explore core cloud computing concepts including service models and deployment.',
                'category' => 'Technical',
                'duration_minutes' => 130,
                'is_published' => true,
                'modules' => [
                    ['title' => 'Cloud Service Models', 'order_index' => 0, 'lessons' => [
                        ['title' => 'IaaS, PaaS, SaaS', 'duration_minutes' => 25, 'order_index' => 0],
                        ['title' => 'Public vs Private Cloud', 'duration_minutes' => 20, 'order_index' => 1],
                    ]],
                    ['title' => 'Deployment Basics', 'order_index' => 1, 'lessons' => [
                        ['title' => 'Getting Started with AWS', 'duration_minutes' => 20, 'order_index' => 0],
                    ]],
                ],
            ],
            [
                'title' => 'Time Management Workshop',
                'description' => 'Practical strategies to manage your time effectively and boost productivity.',
                'category' => 'Soft Skills',
                'duration_minutes' => 80,
                'is_published' => false,
                'modules' => [
                    ['title' => 'Prioritization Techniques', 'order_index' => 0, 'lessons' => [
                        ['title' => 'Eisenhower Matrix', 'duration_minutes' => 20, 'order_index' => 0],
                        ['title' => 'Time Blocking', 'duration_minutes' => 20, 'order_index' => 1],
                    ]],
                ],
            ],
            [
                'title' => 'Financial Literacy Basics',
                'description' => 'Build a strong foundation in personal finance and budgeting principles.',
                'category' => 'Finance',
                'duration_minutes' => 120,
                'is_published' => true,
                'modules' => [
                    ['title' => 'Budgeting & Saving', 'order_index' => 0, 'lessons' => [
                        ['title' => 'Creating a Budget', 'duration_minutes' => 25, 'order_index' => 0],
                        ['title' => 'Emergency Funds', 'duration_minutes' => 20, 'order_index' => 1],
                    ]],
                    ['title' => 'Investing Basics', 'order_index' => 1, 'lessons' => [
                        ['title' => 'Understanding Stocks', 'duration_minutes' => 15, 'order_index' => 0],
                    ]],
                ],
            ],
        ];

        $creatorId = 1; // System Admin

        foreach ($courses as $courseData) {
            $modules = $courseData['modules'];
            unset($courseData['modules']);

            $course = Course::create(array_merge($courseData, ['created_by' => $creatorId]));

            foreach ($modules as $moduleData) {
                $lessons = $moduleData['lessons'] ?? [];
                unset($moduleData['lessons']);
                $moduleData['course_id'] = $course->id;

                $module = CourseModule::create($moduleData);

                foreach ($lessons as $lessonData) {
                    $lessonData['course_module_id'] = $module->id;
                    Lesson::create($lessonData);
                }
            }
        }
    }
}
