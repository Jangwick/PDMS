<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recognitions', function (Blueprint $table) {
            $table->string('title')->nullable()->after('badge_id');
            $table->text('description')->nullable()->after('title');
            $table->dateTime('recognized_at')->nullable()->after('approved_at');
        });

        Schema::table('badges', function (Blueprint $table) {
            $table->integer('points')->default(0)->after('criteria');
        });
    }

    public function down(): void
    {
        Schema::table('badges', function (Blueprint $table) {
            $table->dropColumn('points');
        });

        Schema::table('recognitions', function (Blueprint $table) {
            $table->dropColumn(['title', 'description', 'recognized_at']);
        });
    }
};
