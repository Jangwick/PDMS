<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sign-in codes by email. users.otp_email is where an account's codes go
     * (its sign-in email and password do not change); login_challenges holds a
     * sign-in that has passed the password and is waiting for its code.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('otp_email')->nullable();
        });

        Schema::create('login_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Only hashes are kept: the token the browser holds and the code in the email.
            $table->char('token_hash', 64)->unique();
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('expires_at');
            $table->dateTime('last_sent_at');
            $table->timestamps();
        });

        // Supabase serves every public table through its Data API unless row level
        // security is on. Like the other tables, this one is only for the Laravel API.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE login_challenges ENABLE ROW LEVEL SECURITY');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('login_challenges');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('otp_email');
        });
    }
};
