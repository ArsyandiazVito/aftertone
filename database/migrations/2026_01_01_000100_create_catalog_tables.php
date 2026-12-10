<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artists', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_key')->unique(); // normalized name for matching
            $table->string('image_path')->nullable();
            $table->timestamps();
            $table->index('name');
        });

        Schema::create('genres', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 100)->unique();
            $table->timestamps();
        });

        Schema::create('albums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('title_key');
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('cover_path')->nullable();
            $table->string('accent_color', 7)->nullable();
            $table->boolean('is_single')->default(false);
            $table->timestamps();
            $table->index('title');
            $table->unique(['artist_id', 'title_key']);
        });

        Schema::create('tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('album_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->unsignedSmallInteger('track_number')->nullable();
            $table->unsignedSmallInteger('disc_number')->default(1);
            $table->unsignedSmallInteger('year')->nullable();
            $table->decimal('duration', 10, 3)->default(0);
            $table->string('file_path', 1024);
            $table->char('file_hash', 40)->unique();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('format', 16)->nullable();
            $table->string('mime', 64)->nullable();
            $table->unsignedInteger('bitrate')->nullable();
            $table->unsignedInteger('sample_rate')->nullable();
            $table->string('artwork_path')->nullable();
            $table->string('variant_key')->nullable()->index();
            $table->foreignId('duplicate_of_id')->nullable()->constrained('tracks')->nullOnDelete();
            $table->boolean('is_hidden')->default(false)->index();
            $table->boolean('is_playable')->default(true);
            $table->boolean('needs_review')->default(false)->index();
            $table->text('review_notes')->nullable();
            $table->unsignedInteger('play_count')->default(0)->index();
            $table->timestamps();
            $table->index('title');
            $table->index('created_at');
        });

        Schema::create('artist_track', function (Blueprint $table) {
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position')->default(0);
            $table->primary(['track_id', 'artist_id']);
            $table->index('artist_id');
        });

        Schema::create('genre_track', function (Blueprint $table) {
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->foreignId('genre_id')->constrained()->cascadeOnDelete();
            $table->primary(['track_id', 'genre_id']);
            $table->index('genre_id');
        });

        Schema::create('lyrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('track_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('type', 10)->default('plain'); // plain | lrc
            $table->longText('content');
            $table->string('source')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lyrics');
        Schema::dropIfExists('genre_track');
        Schema::dropIfExists('artist_track');
        Schema::dropIfExists('tracks');
        Schema::dropIfExists('albums');
        Schema::dropIfExists('genres');
        Schema::dropIfExists('artists');
    }
};
