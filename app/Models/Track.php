<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Track extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'duration' => 'float',
            'is_hidden' => 'boolean',
            'is_playable' => 'boolean',
            'needs_review' => 'boolean',
            'metadata_locked' => 'boolean',
            'year' => 'integer',
            'track_number' => 'integer',
            'disc_number' => 'integer',
            'external_meta' => 'array',
        ];
    }

    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    public function artists(): BelongsToMany
    {
        return $this->belongsToMany(Artist::class)->withPivot('position')->orderByPivot('position');
    }

    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class);
    }

    public function lyric(): HasOne
    {
        return $this->hasOne(Lyric::class);
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(Track::class, 'duplicate_of_id');
    }

    /** Tracks that listeners can see and play. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('tracks.is_hidden', false)->where('tracks.is_playable', true);
    }

    public function scopeWithPlayerData(Builder $query): Builder
    {
        return $query->with(['artists:id,name', 'album:id,title,cover_path,accent_color,artist_id']);
    }

    public function absolutePath(): string
    {
        $root = rtrim(config('aftertone.music_path'), DIRECTORY_SEPARATOR);

        return $root.DIRECTORY_SEPARATOR.ltrim($this->file_path, '/\\');
    }

    public function isYoutube(): bool
    {
        return $this->source === 'youtube';
    }

    public function youtubeUrl(): ?string
    {
        return $this->isYoutube() ? 'https://www.youtube.com/watch?v='.$this->external_id : null;
    }

    public function coverUrl(): ?string
    {
        if ($this->artwork_path) {
            return route('media', ['type' => 'artwork', 'file' => $this->artwork_path]);
        }
        if ($this->cover_url) {
            return $this->cover_url;
        }

        return $this->album?->coverUrl();
    }

    public function artistNames(): string
    {
        return $this->artists->pluck('name')->implode(', ') ?: 'Unknown Artist';
    }

    /** Compact representation consumed by the front-end player. */
    public function toPlayer(array $likedIds = []): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'artists' => $this->artists->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->name,
                'url' => route('artists.show', $a->id),
            ])->values()->all(),
            'album' => $this->album ? [
                'id' => $this->album->id,
                'title' => $this->album->title,
                'url' => route('albums.show', $this->album->id),
            ] : null,
            'duration' => round((float) $this->duration, 2),
            'cover' => $this->coverUrl(),
            'accent' => $this->album?->accent_color,
            'stream' => $this->isYoutube() ? null : route('stream', $this->id),
            'source' => $this->source ?: 'local',
            'youtube_id' => $this->isYoutube() ? $this->external_id : null,
            'format' => $this->format,
            'liked' => in_array($this->id, $likedIds, true),
        ];
    }

    public static function formatDuration(float|int|null $seconds): string
    {
        $seconds = (int) round((float) $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
    }
}
