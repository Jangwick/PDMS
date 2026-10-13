<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The panel asked for Archive instead of Delete on every module
     * (items 5 and 7). Every business table gets the same three columns;
     * `archived_at` doubles as the flag the Archivable global scope reads.
     */
    private const TABLES = [
        'departments',
        'job_positions',
        'employees',
        'competency_categories',
        'competencies',
        'employee_competencies',
        'goals',
        'kpis',
        'performance_cycles',
        'performance_reviews',
        'feedbacks',
        'courses',
        'course_modules',
        'lessons',
        'module_materials',
        'enrollments',
        'trainings',
        'training_sessions',
        'recognitions',
        'recognition_categories',
        'badges',
        'succession_positions',
        'successor_pools',
        'career_development_plans',
        'users',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('archived_at')->nullable()->index();
                $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('archive_reason', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('archived_by');
                $table->dropIndex(['archived_at']);
                $table->dropColumn(['archived_at', 'archive_reason']);
            });
        }
    }
};
