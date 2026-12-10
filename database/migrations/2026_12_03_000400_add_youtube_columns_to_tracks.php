<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tracks can come from the local library ("local") or be YouTube videos
 * played through the official embedded player ("youtube"). Both live in the
 * same table so likes, playlists, history and stats work identically.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->string('source', 16)->default('local')->index();
            $table->string('external_id', 64)->nullable();
            $table->string('cover_url', 500)->nullable();
            $table->json('external_meta')->nullable();
            $table->unique(['source', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->dropUnique(['source', 'external_id']);
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'external_id', 'cover_url', 'external_meta']);
        });
    }
};
