<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Default level labels when a competency's own list has fewer than five. */
    private const LEVEL_LABELS = ['Beginner', 'Basic', 'Intermediate', 'Advanced', 'Expert'];

    /**
     * Panel items 2, 4 and 10: written criteria per proficiency level, skills
     * under competencies, and skills assessments per employee.
     */
    public function up(): void
    {
        Schema::create('competency_level_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competency_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->string('label');
            // The observable behaviors that earn the level.
            $table->text('criteria')->default('');
            $table->text('evidence_examples')->nullable();
            $table->timestamps();
            $table->unique(['competency_id', 'level']);
        });

        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competency_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('archive_reason', 255)->nullable();
            $table->timestamps();
            $table->index('archived_at');
        });

        Schema::create('employee_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->timestamp('assessed_at')->nullable();
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('evidence');
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('archive_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'skill_id']);
            $table->index('archived_at');
        });

        // What the assessor was shown. criteria_version = hash of the level's
        // criteria at assessment time, so editing criteria later does not
        // rewrite history; suggested_level = the level the skill average proposed.
        Schema::table('employee_competencies', function (Blueprint $table) {
            $table->string('criteria_version', 64)->nullable();
            $table->unsignedTinyInteger('suggested_level')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['competency_level_criteria', 'skills', 'employee_skills'] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            }
        }

        // Seed the five rows for every existing competency: labels from its own
        // proficiency_levels where present, defaults past the list's length.
        $now = now();
        $rows = [];
        foreach (DB::table('competencies')->select('id', 'proficiency_levels')->get() as $competency) {
            $labels = json_decode((string) $competency->proficiency_levels, true) ?: [];
            for ($level = 1; $level <= 5; $level++) {
                $rows[] = [
                    'competency_id' => $competency->id,
                    'level' => $level,
                    'label' => $labels[$level - 1] ?? self::LEVEL_LABELS[$level - 1],
                    'criteria' => '',
                    'evidence_examples' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('competency_level_criteria')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::table('employee_competencies', function (Blueprint $table) {
            $table->dropColumn(['criteria_version', 'suggested_level']);
        });
        Schema::dropIfExists('employee_skills');
        Schema::dropIfExists('skills');
        Schema::dropIfExists('competency_level_criteria');
    }
};
