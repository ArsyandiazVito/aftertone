<?php

namespace App\Models;

use App\Support\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Album extends Model
{
    protected $fillable = ['artist_id', 'title', 'title_key', 'year', 'cover_path', 'accent_color', 'is_single'];

    protected function casts(): array
    {
        return ['is_single' => 'boolean', 'year' => 'integer'];
    }

    public static function findOrCreateFor(?Artist $artist, string $title): self
    {
        $title = trim($title) !== '' ? trim($title) : 'Unknown Album';

        return static::firstOrCreate(
            ['artist_id' => $artist?->id, 'title_key' => Text::key($title)],
            ['title' => $title]
        );
    }

    public function setTitleAttribute($value): void
    {
        $this->attributes['title'] = $value;
        $this->attributes['title_key'] = Text::key((string) $value);
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class)->orderBy('disc_number')->orderBy('track_number')->orderBy('title');
    }

    public function savers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_albums');
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? route('media', ['type' => 'artwork', 'file' => $this->cover_path]) : null;
    }

    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'artist' => $this->artist?->name ?? 'Various Artists',
            'artist_url' => $this->artist ? route('artists.show', $this->artist) : null,
            'year' => $this->year,
            'cover' => $this->coverUrl(),
            'accent' => $this->accent_color,
            'url' => route('albums.show', $this),
        ];
    }
}
