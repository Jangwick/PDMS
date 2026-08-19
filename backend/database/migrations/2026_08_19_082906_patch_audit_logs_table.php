<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('entity_id')->nullable()->change();

            $table->string('status', 20)->default('success')->after('entity_id');
            $table->string('method', 10)->default('GET')->after('status');
            $table->text('description')->nullable()->after('method');
            $table->json('metadata')->nullable()->after('description');

            $table->index(['created_at']);
            $table->index(['status', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index(['entity_type', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('entity_id')->nullable(false)->change();
            $table->dropColumn(['status', 'method', 'description', 'metadata']);

            $table->dropIndex(['created_at']);
            $table->dropIndex(['status', 'created_at']);
            $table->dropIndex(['action', 'created_at']);
            $table->dropIndex(['entity_type', 'created_at']);
            $table->dropIndex(['user_id', 'created_at']);
        });
    }
};
