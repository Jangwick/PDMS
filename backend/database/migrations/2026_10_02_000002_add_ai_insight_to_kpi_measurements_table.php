<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('kpi_measurements', function (Blueprint $table) {
            $table->text('ai_insight')->nullable();
            $table->dateTime('ai_insight_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('kpi_measurements', function (Blueprint $table) {
            $table->dropColumn(['ai_insight', 'ai_insight_at']);
        });
    }
};
