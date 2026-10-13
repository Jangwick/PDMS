<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 6: every ML suggestion the app shows is logged here — the model
     * and version, the predicted label, the probability distribution and the
     * top features shown as the "why". When an Admin later decides (e.g. sets
     * a successor's readiness), `followed` records whether the stored decision
     * matched the suggestion — the follow rate is shown on the AI Models page.
     *
     * employee_id is nullable and nulls on delete so the audit trail survives
     * an employee being removed.
     */
    public function up(): void
    {
        Schema::create('ml_predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 4); // m1 | m2
            $table->string('model_version');
            $table->string('predicted_label');
            $table->json('probabilities')->nullable();
            $table->json('top_features')->nullable();
            $table->boolean('followed')->nullable();
            $table->timestamps();
            $table->index(['model', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ml_predictions ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_predictions');
    }
};
