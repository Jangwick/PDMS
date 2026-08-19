<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                ALTER TABLE employee_competencies
                ALTER COLUMN proficiency_level TYPE SMALLINT
                USING CASE
                    WHEN proficiency_level IS NULL OR BTRIM(proficiency_level) = '' THEN NULL
                    ELSE proficiency_level::smallint
                END
            SQL);

            return;
        }

        Schema::table('employee_competencies', function (Blueprint $table) {
            $table->unsignedTinyInteger('proficiency_level')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                ALTER TABLE employee_competencies
                ALTER COLUMN proficiency_level TYPE VARCHAR(255)
                USING proficiency_level::text
            SQL);

            return;
        }

        Schema::table('employee_competencies', function (Blueprint $table) {
            $table->string('proficiency_level')->nullable()->change();
        });
    }
};
