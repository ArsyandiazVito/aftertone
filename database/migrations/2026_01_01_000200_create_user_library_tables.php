<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('playlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('cover_path')->nullable();
            $table->boolean('is_public')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('playlist_track', function (Blueprint $table) {
            $table->id();
            $table->foreignId('playlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('added_at')->nullable();
            $table->unique(['playlist_id', 'track_id']);
            $table->index(['playlist_id', 'position']);
        });

        Schema::create('liked_tracks', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['user_id', 'track_id']);
            $table->index('track_id');
        });

        Schema::create('saved_albums', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('album_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['user_id', 'album_id']);
        });

        Schema::create('followed_artists', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['user_id', 'artist_id']);
        });

        Schema::create('listens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->string('session_key', 40);
            $table->timestamp('started_at');
            $table->decimal('listened_seconds', 10, 2)->default(0);
            $table->boolean('counted')->default(false);
            $table->boolean('completed')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'session_key']);
            $table->index(['user_id', 'started_at']);
            $table->index(['track_id', 'counted']);
        });

        Schema::create('playback_states', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('track_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('position', 10, 2)->default(0);
            $table->json('queue')->nullable();
            $table->unsignedInteger('queue_index')->default(0);
            $table->boolean('shuffle')->default(false);
            $table->string('repeat', 8)->default('off');
            $table->unsignedTinyInteger('volume')->default(80);
            $table->boolean('muted')->default(false);
            $table->timestamps();
        });

        Schema::create('user_settings', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('search_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('query', 120);
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_histories');
        Schema::dropIfExists('user_settings');
        Schema::dropIfExists('playback_states');
        Schema::dropIfExists('listens');
        Schema::dropIfExists('followed_artists');
        Schema::dropIfExists('saved_albums');
        Schema::dropIfExists('liked_tracks');
        Schema::dropIfExists('playlist_track');
        Schema::dropIfExists('playlists');
    }
};
