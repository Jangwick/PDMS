<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Training sessions made before 2026-10-02 stored office clock times as if
     * they were UTC, so a 9:00 AM session showed as 5:00 PM in Manila. Re-read
     * those stored times, and the check-ins seeded from them, as office time.
     * Sessions saved since then already hold the right instant.
     */
    public function up(): void
    {
        $this->reread(fn (string $stored) => Carbon::parse($stored, config('app.business_timezone'))->utc());
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->reread(fn (string $stored) => Carbon::parse($stored, 'UTC')->setTimezone(config('app.business_timezone')));
    }

    private function reread(Closure $convert): void
    {
        $fix = fn (?string $stored) => $stored === null ? null : $convert($stored)->format('Y-m-d H:i:s');
        $sessions = DB::table('training_sessions')->where('created_at', '<', '2026-10-02')->get(['id', 'start_time', 'end_time']);

        foreach ($sessions as $session) {
            DB::table('training_sessions')->where('id', $session->id)->update([
                'start_time' => $fix($session->start_time),
                'end_time' => $fix($session->end_time),
            ]);
        }

        $checkIns = DB::table('attendance')->whereIn('training_session_id', $sessions->pluck('id'))->whereNotNull('check_in')->get(['id', 'check_in']);

        foreach ($checkIns as $attendance) {
            DB::table('attendance')->where('id', $attendance->id)->update(['check_in' => $fix($attendance->check_in)]);
        }
    }
};
