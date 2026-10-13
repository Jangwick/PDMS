<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A training belongs to a course in Learning Management: its sessions and its
// exams then line up with that course's modules — and a training exam can
// require the course to be finished first.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            // nullOnDelete: archiving the course keeps the training.
            $table->foreignId('course_id')->nullable()->after('trainer_id')->constrained('courses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_id');
        });
    }
};
