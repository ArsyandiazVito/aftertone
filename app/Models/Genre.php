<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Genre extends Model
{
    protected $fillable = ['name', 'slug'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public static function findOrCreateByName(string $name): ?self
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $slug = Str::slug($name) ?: substr(sha1($name), 0, 12);

        return static::firstOrCreate(['slug' => $slug], ['name' => $name]);
    }

    public function tracks(): BelongsToMany
    {
        return $this->belongsToMany(Track::class);
    }

    /** Deterministic hue so genre tiles always get the same colour. */
    public function hue(): int
    {
        return hexdec(substr(md5($this->slug), 0, 4)) % 360;
    }
}
