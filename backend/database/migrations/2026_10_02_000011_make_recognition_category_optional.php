<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A badge granted on its own is a recognition without a category.
     */
    public function up(): void
    {
        Schema::table('recognitions', function (Blueprint $table) {
            $table->unsignedBigInteger('recognition_category_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Left nullable: rows granted without a category would block putting the rule back.
    }
};
