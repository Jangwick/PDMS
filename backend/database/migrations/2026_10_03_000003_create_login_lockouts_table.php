<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Failed sign-in attempts per sign-in email, and until when it is locked.
     * Keyed by the email as typed (lower case), whether or not an account
     * uses it, so a lock never reveals which emails exist.
     */
    public function up(): void
    {
        Schema::create('login_lockouts', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('last_failed_at')->nullable();
            $table->timestamps();
        });

        // Supabase serves every public table through its Data API unless row level
        // security is on. Like the other tables, this one is only for the Laravel API.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE login_lockouts ENABLE ROW LEVEL SECURITY');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('login_lockouts');
    }
};
