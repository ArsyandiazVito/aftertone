<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tracks edited by hand in Admin are "locked" so `aftertone:scan --refresh`
 * never overwrites the admin's corrections with the file's tags.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->boolean('metadata_locked')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->dropColumn('metadata_locked');
        });
    }
};
