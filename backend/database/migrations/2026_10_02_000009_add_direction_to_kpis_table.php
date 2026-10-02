<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('kpis', function (Blueprint $table) {
            // "higher": reaching the target from below is good. "lower": staying under it is.
            $table->string('direction', 10)->default('higher');
        });

        // The seeded cost and time KPIs were being scored as if more were better.
        DB::table('kpis')
            ->where('source', 'manual')
            ->whereIn('name', ['Customer Acquisition Cost', 'Average Time to Hire', 'Bug Escape Rate', 'Average Response Time', 'Cost per Lead'])
            ->update(['direction' => 'lower']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('kpis', function (Blueprint $table) {
            $table->dropColumn('direction');
        });
    }
};
