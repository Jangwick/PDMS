<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Panel items 8 and 11: vacancy fields and a qualification list on
     * job positions (`position_qualifications`), the HR2 workforce basis
     * (`workforce_records` fed by `integration_clients`), and the columns
     * where a successor's computed readiness basis is kept.
     */
    public function up(): void
    {
        // A position is vacant while vacancies > 0; vacant_since feeds the
        // succession urgency when a pool is opened for it.
        Schema::table('job_positions', function (Blueprint $table) {
            $table->unsignedSmallInteger('headcount')->default(1);
            $table->unsignedSmallInteger('vacancies')->default(0);
            $table->date('vacant_since')->nullable();
            $table->string('education_requirement')->nullable();
            $table->unsignedSmallInteger('experience_years_required')->nullable();
        });

        Schema::create('position_qualifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_position_id')->constrained()->cascadeOnDelete();
            // competency | skill | training | certification | education | experience | other
            $table->string('type');
            $table->foreignId('competency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('skill_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('training_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('min_level')->nullable();
            $table->string('description')->nullable();
            $table->boolean('is_required')->default(true);
            $table->unsignedTinyInteger('weight')->default(1);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('archive_reason', 255)->nullable();
            $table->timestamps();
            $table->index('job_position_id');
            $table->index('archived_at');
        });

        Schema::create('workforce_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedSmallInteger('scheduled_days')->default(0);
            $table->unsignedSmallInteger('days_present')->default(0);
            $table->unsignedSmallInteger('days_absent')->default(0);
            $table->unsignedSmallInteger('late_count')->default(0);
            $table->unsignedInteger('total_late_minutes')->default(0);
            $table->decimal('overtime_hours', 6, 2)->default(0);
            $table->unsignedSmallInteger('leave_days')->default(0);
            $table->unsignedSmallInteger('unexcused_absences')->default(0);
            $table->unsignedSmallInteger('disciplinary_actions')->default(0);
            $table->decimal('attendance_rate', 5, 2)->nullable();
            // hr2_api | csv_import | manual | demo
            $table->string('source');
            $table->string('external_ref')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();
            // Idempotent ingest: one row per employee + period + source.
            $table->unique(['employee_id', 'period_start', 'period_end', 'source'], 'workforce_records_dedup');
            $table->index(['employee_id', 'period_start']);
        });

        // External systems (HR2 first) authenticate with a client token whose
        // hash is stored here; the plain token is shown once at creation.
        Schema::create('integration_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('system_code')->unique();
            $table->string('token_hash');
            $table->json('abilities');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Where ReadinessService writes the breakdown the candidate card shows.
        Schema::table('successor_pools', function (Blueprint $table) {
            $table->json('basis')->nullable();
            $table->timestamp('basis_calculated_at')->nullable();
            $table->string('override_reason')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['position_qualifications', 'workforce_records', 'integration_clients'] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            }
        }
    }

    public function down(): void
    {
        Schema::table('successor_pools', function (Blueprint $table) {
            $table->dropColumn(['basis', 'basis_calculated_at', 'override_reason']);
        });
        Schema::dropIfExists('integration_clients');
        Schema::dropIfExists('workforce_records');
        Schema::dropIfExists('position_qualifications');
        Schema::table('job_positions', function (Blueprint $table) {
            $table->dropColumn(['headcount', 'vacancies', 'vacant_since', 'education_requirement', 'experience_years_required']);
        });
    }
};
