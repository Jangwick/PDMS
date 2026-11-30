<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What PDMS already sent to the gateway's PDMS module (competencies, KPIs, goals,
     * reviews, recognitions). The gateway can only create, not update, so each PDMS
     * row is sent once and its gateway id kept here.
     */
    public function up(): void
    {
        Schema::create('gateway_exports', function (Blueprint $table) {
            $table->id();
            $table->string('model_type', 40);
            $table->unsignedBigInteger('model_id');
            $table->string('gateway_id', 64)->nullable();
            $table->timestamps();

            $table->unique(['model_type', 'model_id']);
        });

        // Supabase serves every public table through its Data API unless row level
        // security is on. Like the other tables, this one is only for the Laravel API.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE gateway_exports ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_exports');
    }
};
