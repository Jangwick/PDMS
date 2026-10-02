<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Training certificates stop being automatic: an Admin grants them.
     */
    public function up(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->dateTime('certificate_granted_at')->nullable();
            $table->foreignId('certificate_granted_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // Certificates that were already earned under the automatic rule stay with their owners.
        DB::table('attendance')
            ->whereIn('status', ['present', 'late'])
            ->whereIn('training_session_id', DB::table('training_sessions')->where('status', 'completed')->select('id'))
            ->update(['certificate_granted_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->dropConstrainedForeignId('certificate_granted_by');
            $table->dropColumn('certificate_granted_at');
        });
    }
};
