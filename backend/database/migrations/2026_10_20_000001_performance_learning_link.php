<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Wires Performance into Learning/Training: courses and trainings can carry a
// competency so a weak review score can recommend them; recommendations gain a
// link to the resource they point at and a dismissed_at for "not now".
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->foreignId('competency_id')->nullable()->after('trainer_id')
                ->constrained()->nullOnDelete();
        });

        Schema::table('trainings', function (Blueprint $table) {
            $table->foreignId('competency_id')->nullable()->after('course_id')
                ->constrained()->nullOnDelete();
        });

        Schema::table('recommendations', function (Blueprint $table) {
            $table->foreignId('competency_id')->nullable()->after('employee_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('course_id')->nullable()->after('competency_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('training_id')->nullable()->after('course_id')
                ->constrained()->nullOnDelete();
            $table->dateTime('dismissed_at')->nullable()->after('accepted_at');
        });
    }

    public function down(): void
    {
        Schema::table('recommendations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('competency_id');
            $table->dropConstrainedForeignId('course_id');
            $table->dropConstrainedForeignId('training_id');
            $table->dropColumn('dismissed_at');
        });

        Schema::table('trainings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('competency_id');
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('competency_id');
        });
    }
};
