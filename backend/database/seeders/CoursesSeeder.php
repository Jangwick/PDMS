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
