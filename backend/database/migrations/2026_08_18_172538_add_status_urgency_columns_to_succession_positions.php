<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('succession_positions', function (Blueprint $table) {
            $table->string('status')->default('active')->after('potential_successors');
            $table->string('urgency')->nullable()->after('status');
            $table->text('notes')->nullable()->after('urgency');
            $table->date('target_date')->nullable()->after('notes');
        });

        Schema::table('successor_pools', function (Blueprint $table) {
            $table->string('readiness_level')->default('not_ready')->after('match_score');
            $table->string('status')->default('active')->after('readiness_level');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('successor_pools', function (Blueprint $table) {
            $table->dropForeign(['added_by']);
            $table->dropColumn(['readiness_level', 'status', 'added_by']);
        });

        Schema::table('succession_positions', function (Blueprint $table) {
            $table->dropColumn(['status', 'urgency', 'notes', 'target_date']);
        });
    }
};
