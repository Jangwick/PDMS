<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Employees an Admin put forward for an HR1 job opening (POST /hrms/applicants on
     * the central gateway). One row per opening and employee, so nobody is sent twice.
     */
    public function up(): void
    {
        Schema::create('hr1_referrals', function (Blueprint $table) {
            $table->id();
            $table->string('job_posting_id', 64);
            $table->string('job_title')->nullable();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('applicant_id', 64)->nullable();
            $table->foreignId('referred_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['job_posting_id', 'employee_id']);
        });

        // Supabase serves every public table through its Data API unless row level
        // security is on. Like the other tables, this one is only for the Laravel API.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE hr1_referrals ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr1_referrals');
    }
};
