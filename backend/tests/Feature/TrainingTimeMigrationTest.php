<?php

namespace Tests\Feature;

use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TrainingTimeMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_sessions_are_reread_as_office_time_and_newer_ones_are_left_alone(): void
    {
        config(['app.business_timezone' => 'Asia/Manila']);
        $training = Training::create(['title' => 'Safety', 'description' => '', 'trainer' => 'Trainer', 'location' => 'Room A', 'is_mandatory' => false]);
        $session = fn (string $createdAt) => DB::table('training_sessions')->insertGetId([
            'training_id' => $training->id,
            'start_time' => '2026-09-15 09:00:00',
            'end_time' => '2026-09-15 12:00:00',
            'capacity' => 10,
            'status' => 'scheduled',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        $old = $session('2026-08-19 16:09:21');
        $new = $session('2026-10-02 10:00:00');

        $migration = require database_path('migrations/2026_10_02_000010_reread_seeded_training_times_as_office_time.php');
        $migration->up();

        // 9:00 AM in Manila is 1:00 AM UTC.
        $this->assertSame(['2026-09-15 01:00:00', '2026-09-15 04:00:00'], array_values((array) DB::table('training_sessions')->where('id', $old)->first(['start_time', 'end_time'])));
        $this->assertSame('2026-09-15 09:00:00', DB::table('training_sessions')->where('id', $new)->value('start_time'));

        $migration->down();
        $this->assertSame('2026-09-15 09:00:00', DB::table('training_sessions')->where('id', $old)->value('start_time'));
    }
}
