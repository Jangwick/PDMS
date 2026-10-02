<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Learning materials of a course module: uploaded files and links to videos.
     *
     * A file's bytes are kept in this table (base64) rather than on disk: the
     * hosted server has no lasting file system, and the database is the one
     * store both the local and the hosted app share.
     */
    public function up(): void
    {
        Schema::create('module_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_module_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // file | link
            $table->string('title');
            $table->string('url', 2000)->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime_type', 150)->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->longText('content')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Supabase serves every public table through its Data API unless row level
        // security is on. Like the other tables, this one is only for the Laravel API.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE module_materials ENABLE ROW LEVEL SECURITY');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('module_materials');
    }
};
