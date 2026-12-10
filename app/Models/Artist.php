<?php

namespace App\Models;

use App\Support\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Artist extends Model
{
    protected $fillable = ['name', 'name_key', 'image_path'];

    public static function findOrCreateByName(string $name): self
    {
        $name = trim($name) !== '' ? trim($name) : 'Unknown Artist';
        $key = Text::key($name);

        return static::firstOrCreate(['name_key' => $key], ['name' => $name]);
    }

    public function albums(): HasMany
    {
        return $this->hasMany(Album::class);
    }

    public function tracks(): BelongsToMany
    {
        return $this->belongsToMany(Track::class)->withPivot('position');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'followed_artists');
    }

    /** Uploaded artist image, or the newest album cover as a graceful fallback. */
    public function imageUrl(): ?string
    {
        if ($this->image_path) {
            return route('media', ['type' => 'artwork', 'file' => $this->image_path]);
        }
        $album = $this->relationLoaded('albums')
            ? $this->albums->whereNotNull('cover_path')->sortByDesc('year')->first()
            : $this->albums()->whereNotNull('cover_path')->orderByDesc('year')->first();

        return $album?->coverUrl();
    }

    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'image' => $this->imageUrl(),
            'url' => route('artists.show', $this),
        ];
    }
}
