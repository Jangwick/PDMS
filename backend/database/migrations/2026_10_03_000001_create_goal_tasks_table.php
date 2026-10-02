<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The tasks a goal is broken into. A goal that has tasks takes its
     * progress from them: the share that is done.
     */
    public function up(): void
    {
        Schema::create('goal_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            // Who does it: one of the employees involved in the goal. Null means the goal's owner.
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->boolean('is_done')->default(false);
            $table->dateTime('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Supabase serves every public table through its Data API unless row level
        // security is on. Like the other tables, this one is only for the Laravel API.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE goal_tasks ENABLE ROW LEVEL SECURITY');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('goal_tasks');
    }
};
