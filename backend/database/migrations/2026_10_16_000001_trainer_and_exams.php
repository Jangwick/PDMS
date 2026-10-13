<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Panel items 6 and 9: trainer accounts (`trainer_profiles`, plus a
     * `trainer_id` on trainings/courses) and the exam engine shared by
     * trainings and courses (`exams`, `exam_questions`, `exam_attempts`).
     * The unused `quizzes` stub table is dropped here.
     */
    public function up(): void
    {
        Schema::create('trainer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            // An internal trainer is also an employee; an external trainer has none.
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->json('specializations')->nullable();
            $table->text('bio')->nullable();
            $table->unsignedSmallInteger('years_experience')->nullable();
            $table->json('certifications')->nullable();
            $table->text('availability_notes')->nullable();
            $table->boolean('is_external')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('archive_reason', 255)->nullable();
            $table->timestamps();
            $table->index('archived_at');
        });

        // trainer_id is the account-backed trainer. The free-text `trainer`
        // column stays as the fallback for outsiders without an account.
        Schema::table('trainings', function (Blueprint $table) {
            $table->foreignId('trainer_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->foreignId('trainer_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->morphs('examinable'); // Training or Course
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->unsignedTinyInteger('passing_percent'); // 1-100
            $table->unsignedInteger('time_limit_minutes')->nullable();
            $table->unsignedSmallInteger('max_attempts')->default(2);
            $table->boolean('shuffle_questions')->default(false);
            $table->timestamp('available_from')->nullable();
            $table->timestamp('available_until')->nullable();
            $table->boolean('is_published')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('archive_reason', 255)->nullable();
            $table->timestamps();
            $table->index('archived_at');
        });

        Schema::create('exam_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            // multiple_choice | multiple_select | true_false | short_answer
            $table->string('type');
            $table->text('prompt');
            // [{key, text}] for the choice types; null for short_answer.
            $table->json('options')->nullable();
            // Correct option keys; for short_answer the accepted answers,
            // compared case-insensitively and trimmed.
            $table->json('correct')->nullable();
            $table->unsignedSmallInteger('points')->default(1);
            $table->text('explanation')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_no');
            $table->timestamp('started_at');
            $table->timestamp('submitted_at')->nullable();
            $table->json('answers')->nullable();
            $table->decimal('score_points', 8, 2)->nullable();
            $table->decimal('max_points', 8, 2)->nullable();
            $table->decimal('percent', 5, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('graded_at')->nullable();
            // in_progress | submitted | graded
            $table->string('status')->default('in_progress');
            $table->timestamps();
            $table->index(['exam_id', 'employee_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['trainer_profiles', 'exams', 'exam_questions', 'exam_attempts'] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            }
        }

        // The old quizzes table was a Learning stub: one free-form JSON blob of
        // questions per quiz with no per-question structure, so there is nothing
        // faithful to map into exams/exam_questions. It ships empty — if a stray
        // database ever had rows, note the loss loudly, then drop it.
        if (Schema::hasTable('quizzes')) {
            if (($count = DB::table('quizzes')->count()) > 0) {
                Log::warning("Dropping quizzes table: {$count} rows were not migrated (no exam-equivalent schema).");
            }
            Schema::drop('quizzes');
        }
    }

    public function down(): void
    {
        // Recreate the dropped stub so a rollback leaves the schema as it was.
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->json('questions')->nullable();
            $table->integer('passing_score')->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('exam_attempts');
        Schema::dropIfExists('exam_questions');
        Schema::dropIfExists('exams');
        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trainer_id');
        });
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trainer_id');
        });
        Schema::dropIfExists('trainer_profiles');
    }
};
