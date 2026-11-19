<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inbox of POST /api/integrations/receive: every batch another subsystem
     * sends is kept whole, whether PDMS could apply it ('processed') or does
     * not handle that type yet ('stored', applied later).
     */
    public function up(): void
    {
        Schema::create('integration_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_client_id')->nullable()->constrained('integration_clients')->nullOnDelete();
            $table->string('source', 50);
            $table->string('type', 100);
            $table->string('status', 20);
            $table->unsignedInteger('record_count');
            $table->unsignedInteger('accepted')->default(0);
            $table->json('rejected')->nullable();
            $table->json('payload');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->index('source');
        });

        // Supabase serves every public table through its Data API unless row level
        // security is on. Like the other tables, this one is only for the Laravel API.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE integration_messages ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_messages');
    }
};
