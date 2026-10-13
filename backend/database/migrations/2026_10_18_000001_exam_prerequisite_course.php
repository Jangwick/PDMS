<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A training exam can require a finished course first: the exam stays
// listed for attended employees, but starting an attempt is refused until
// their enrollment on the linked course is 'completed'.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            // nullOnDelete: deleting the course lifts the gate instead of the exam.
            $table->foreignId('prerequisite_course_id')->nullable()->after('examinable_id')->constrained('courses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prerequisite_course_id');
        });
    }
};
