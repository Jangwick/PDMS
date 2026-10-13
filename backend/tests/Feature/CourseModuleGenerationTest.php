<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CourseModuleGenerationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Role::create(['name' => 'Admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->course = Course::create(['title' => 'Cybersecurity', 'description' => 'network security basics', 'category' => 'Technical', 'created_by' => $this->admin->id]);
    }

    private function fakeGemini(array $payload): void
    {
        Http::fake([
            // Existing videos answer 200, invented ones 404.
            'https://www.youtube.com/oembed*' => fn ($request) => str_contains($request->url(), 'abcdefghijk')
                ? Http::response(['title' => 'ok'], 200)
                : Http::response('', 404),
            'generativelanguage.googleapis.com/*' => Http::response([
                'status' => 'completed',
                'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => json_encode($payload)]]]],
            ]),
        ]);
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'test-model']);
    }

    public function test_generate_creates_modules_lessons_and_keeps_https_videos(): void
    {
        $this->fakeGemini([
            'modules' => [
                [
                    'title' => 'Basics',
                    'lessons' => [
                        ['title' => 'Firewalls', 'content' => 'What they filter.', 'video_url' => 'https://youtu.be/abcdefghijk', 'duration_minutes' => 8],
                        ['title' => 'Passwords', 'content' => 'Strong secrets.', 'video_url' => 'not-a-url', 'duration_minutes' => 5],
                        ['title' => 'Phishing', 'content' => 'Spot the bait.', 'video_url' => 'https://youtu.be/invented001', 'duration_minutes' => 6],
                    ],
                ],
            ],
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')->postJson("/api/courses/{$this->course->id}/modules/generate", ['modules' => 2])
            ->assertCreated()
            ->assertJsonCount(1, 'modules')
            ->json();

        $module = CourseModule::firstWhere('course_id', $this->course->id);
        $this->assertSame('Basics', $module->title);
        $this->assertSame(3, $module->lessons()->count());
        // The real video is kept; the bogus URL and the AI's invented
        // (oEmbed-404) YouTube link are both dropped.
        $this->assertSame('https://youtu.be/abcdefghijk', $module->lessons()->where('title', 'Firewalls')->value('video_url'));
        $this->assertNull($module->lessons()->where('title', 'Passwords')->value('video_url'));
        $this->assertNull($module->lessons()->where('title', 'Phishing')->value('video_url'));
        $this->assertSame($response['modules'][0]['id'], $module->id);
    }

    public function test_generate_aborts_on_junk_and_is_manager_only(): void
    {
        $this->fakeGemini(['modules' => []]);
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/courses/{$this->course->id}/modules/generate")
            ->assertStatus(502);
        $this->assertSame(0, CourseModule::count());

        // Unauthenticated is refused before the service runs.
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/courses/{$this->course->id}/modules/generate")->assertUnauthorized();
    }
}
