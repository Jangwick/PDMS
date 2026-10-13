<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admin account security: password history for reuse checks, a flag that
     * forces a password change at the next sign-in, when the password last
     * changed, and a purpose on login challenges so the same emailed-code
     * mechanism can confirm an email change.
     */
    public function up(): void
    {
        Schema::create('password_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('password_hash');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
        });

        // Only for the Laravel API; keep Supabase's Data API from serving it.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE password_histories ENABLE ROW LEVEL SECURITY');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('password_changed_at')->nullable();
        });

        Schema::table('login_challenges', function (Blueprint $table) {
            // login: the second sign-in step. email_change: confirms a new address.
            $table->string('purpose', 20)->default('login');
            $table->string('pending_email')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('login_challenges', function (Blueprint $table) {
            $table->dropColumn(['purpose', 'pending_email']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['must_change_password', 'password_changed_at']);
        });
        Schema::dropIfExists('password_histories');
    }
};
