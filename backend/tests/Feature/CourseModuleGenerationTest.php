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

    private function fakeGemini(array $payload, ?callable $youtube = null): void
    {
        Http::fake([
            // Existing videos answer 200, invented ones 404.
            'https://www.youtube.com/oembed*' => fn ($request) => str_contains($request->url(), 'abcdefghijk')
                ? Http::response(['title' => 'ok'], 200)
                : Http::response('', 404),
            // The topic search answers with embeddable candidates per lesson.
            'https://www.googleapis.com/youtube/v3/search*' => $youtube ?? fn () => Http::response([
                'items' => [
                    ['id' => ['videoId' => 'clipspam123']],
                    ['id' => ['videoId' => 'realvideo01']],
                ],
            ], 200),
            // videos.list vets each candidate: the first is a 3s Short (rejected),
            // the second is a real lesson-length video.
            'https://www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [
                    ['id' => 'clipspam123', 'status' => ['embeddable' => true], 'contentDetails' => ['duration' => 'PT3S']],
                    ['id' => 'realvideo01', 'status' => ['embeddable' => true], 'contentDetails' => ['duration' => 'PT6M']],
                ],
            ], 200),
            'generativelanguage.googleapis.com/*' => Http::response([
                'status' => 'completed',
                'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => json_encode($payload)]]]],
            ]),
        ]);
        config([
            'services.gemini.key' => 'test-key',
            'services.gemini.model' => 'test-model',
            'services.youtube.key' => 'test-yt-key',
        ]);
    }

    public function test_generate_matches_a_real_youtube_video_to_each_lesson(): void
    {
        $this->fakeGemini([
            'modules' => [
                [
                    'title' => 'Basics',
                    'lessons' => [
                        ['title' => 'Firewalls', 'content' => 'What they filter.', 'video_url' => 'https://youtu.be/invented001', 'duration_minutes' => 8],
                        ['title' => 'Passwords', 'content' => 'Strong secrets.', 'video_url' => 'not-a-url', 'duration_minutes' => 5],
                    ],
                ],
            ],
        ]);

        $this->actingAs($this->admin, 'sanctum')->postJson("/api/courses/{$this->course->id}/modules/generate", ['modules' => 1])
            ->assertCreated();

        $module = CourseModule::firstWhere('course_id', $this->course->id);
        // Both lessons get the searched, embeddable video — the AI's invented
        // and bogus links are never trusted over the topic search.
        foreach (['Firewalls', 'Passwords'] as $title) {
            $this->assertSame(
                'https://www.youtube.com/watch?v=realvideo01',
                $module->lessons()->where('title', $title)->value('video_url')
            );
        }
        // The label carries the real video's length (PT6M), not the model's guess.
        $this->assertSame(6, (int) $module->lessons()->where('title', 'Firewalls')->value('duration_minutes'));

        // The search used the lesson's course + module + topic as its query.
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/search')
            && str_contains($request['q'], 'Cybersecurity')
            && str_contains($request['q'], 'Basics')
            && str_contains($request['q'], 'Firewalls')
            && $request['videoEmbeddable'] === 'true'
            && $request['videoDuration'] === 'medium'
            && $request['key'] === 'test-yt-key');
    }

    public function test_generate_falls_back_to_a_verified_ai_link_and_survives_search_failure(): void
    {
        $this->fakeGemini([
            'modules' => [
                [
                    'title' => 'Basics',
                    'lessons' => [
                        ['title' => 'Firewalls', 'content' => 'What they filter.', 'video_url' => 'https://youtu.be/abcdefghijk', 'duration_minutes' => 8],
                        ['title' => 'Phishing', 'content' => 'Spot the bait.', 'video_url' => 'https://youtu.be/invented001', 'duration_minutes' => 6],
                    ],
                ],
            ],
        ], fn () => Http::response('Service unavailable', 503));

        $this->actingAs($this->admin, 'sanctum')->postJson("/api/courses/{$this->course->id}/modules/generate", ['modules' => 1])
            ->assertCreated();

        $module = CourseModule::firstWhere('course_id', $this->course->id);
        // Search failed: the verified AI link is kept, the invented one dropped.
        $this->assertSame('https://youtu.be/abcdefghijk', $module->lessons()->where('title', 'Firewalls')->value('video_url'));
        // oEmbed verifies but carries no duration — the model's guess stays.
        $this->assertSame(8, (int) $module->lessons()->where('title', 'Firewalls')->value('duration_minutes'));
        $this->assertNull($module->lessons()->where('title', 'Phishing')->value('video_url'));
    }

    public function test_generate_skips_titles_the_course_already_has(): void
    {
        // An existing title in another letter case is still the same module.
        CourseModule::create(['course_id' => $this->course->id, 'title' => 'basics', 'order_index' => 1]);

        $this->fakeGemini([
            'modules' => [
                [
                    'title' => 'Basics',
                    'lessons' => [['title' => 'Firewalls', 'content' => 'What they filter.', 'duration_minutes' => 8]],
                ],
                [
                    'title' => 'Advanced',
                    'lessons' => [['title' => 'Zero trust', 'content' => 'Assume breach.', 'duration_minutes' => 7]],
                ],
            ],
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/courses/{$this->course->id}/modules/generate", ['modules' => 2])
            ->assertCreated()
            ->assertJsonPath('skipped', 1)
            ->assertJsonCount(1, 'modules')
            ->assertJsonPath('modules.0.title', 'Advanced')
            ->assertJsonPath('modules.0.order_index', 2);

        $this->assertSame(2, CourseModule::count());

        // A second identical call skips the whole draft.
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/courses/{$this->course->id}/modules/generate", ['modules' => 2])
            ->assertCreated()
            ->assertJsonPath('skipped', 2)
            ->assertJsonCount(0, 'modules');
        $this->assertSame(2, CourseModule::count());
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
