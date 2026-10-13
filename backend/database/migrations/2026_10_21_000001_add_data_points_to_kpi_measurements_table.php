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
            // How many source records produced measured_value (check-ins,
            // lessons, sessions). Lets the UI tell "no data yet" from a real 0;
            // null on manual measurements, which have no sample behind them.
            $table->unsignedInteger('data_points')->nullable()->after('measured_value');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('kpi_measurements', function (Blueprint $table) {
            $table->dropColumn('data_points');
        });
    }
};
