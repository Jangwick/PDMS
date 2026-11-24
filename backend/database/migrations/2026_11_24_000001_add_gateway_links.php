<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Links PDMS rows to their record in the central gateway (HRMS uuids), so
     * the nightly sync updates the same row instead of guessing again, and a
     * vacancy posted to HR1's careers page is not posted twice.
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('gateway_id', 64)->nullable()->unique();
        });

        Schema::table('job_positions', function (Blueprint $table) {
            $table->string('gateway_id', 64)->nullable()->unique();
            $table->string('gateway_job_id', 64)->nullable();
            $table->timestamp('gateway_job_posted_at')->nullable();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->string('gateway_id', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('gateway_id'));
        Schema::table('job_positions', fn (Blueprint $table) => $table->dropColumn(['gateway_id', 'gateway_job_id', 'gateway_job_posted_at']));
        Schema::table('departments', fn (Blueprint $table) => $table->dropColumn('gateway_id'));
    }
};
