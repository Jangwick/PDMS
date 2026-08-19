<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add composite indexes for the most common list-page filters.
     * These speed up the paginated index queries used by every
     * management page (employees, goals, performance reviews,
     * enrollments, recognitions, succession positions).
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->index(['department_id', 'status']);
            $table->index(['job_position_id', 'status']);
            $table->index('status');
        });

        Schema::table('goals', function (Blueprint $table) {
            $table->index(['employee_id', 'status']);
            $table->index(['manager_id', 'status']);
            $table->index('status');
            $table->index('due_date');
        });

        Schema::table('performance_reviews', function (Blueprint $table) {
            $table->index(['employee_id', 'status']);
            $table->index(['manager_id', 'status']);
            $table->index('status');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->index(['employee_id', 'status']);
            $table->index(['course_id', 'status']);
            $table->index('status');
        });

        Schema::table('recognitions', function (Blueprint $table) {
            $table->index(['to_employee_id', 'status']);
            $table->index(['from_employee_id', 'status']);
            $table->index('status');
            $table->index('recognized_at');
        });

        Schema::table('succession_positions', function (Blueprint $table) {
            $table->index('is_critical');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('succession_positions', function (Blueprint $table) {
            $table->dropIndex(['is_critical']);
        });

        Schema::table('recognitions', function (Blueprint $table) {
            $table->dropIndex(['recognized_at']);
            $table->dropIndex(['status']);
            $table->dropIndex(['from_employee_id', 'status']);
            $table->dropIndex(['to_employee_id', 'status']);
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['course_id', 'status']);
            $table->dropIndex(['employee_id', 'status']);
        });

        Schema::table('performance_reviews', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['manager_id', 'status']);
            $table->dropIndex(['employee_id', 'status']);
        });

        Schema::table('goals', function (Blueprint $table) {
            $table->dropIndex(['due_date']);
            $table->dropIndex(['status']);
            $table->dropIndex(['manager_id', 'status']);
            $table->dropIndex(['employee_id', 'status']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['job_position_id', 'status']);
            $table->dropIndex(['department_id', 'status']);
        });
    }
};
