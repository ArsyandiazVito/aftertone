<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Playlist extends Model
{
    protected $fillable = ['name', 'description', 'is_public', 'cover_path'];

    protected function casts(): array
    {
        return ['is_public' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tracks(): BelongsToMany
    {
        return $this->belongsToMany(Track::class)
            ->withPivot(['position', 'added_at'])
            ->orderByPivot('position');
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? route('media', ['type' => 'playlists', 'file' => $this->cover_path]) : null;
    }

    /** Up to four distinct album covers for an automatic mosaic cover. */
    public function mosaic(): array
    {
        if ($this->cover_path) {
            return [];
        }

        return Album::query()
            ->whereNotNull('cover_path')
            ->whereIn('id', function ($q) {
                $q->select('tracks.album_id')
                    ->from('playlist_track')
                    ->join('tracks', 'tracks.id', '=', 'playlist_track.track_id')
                    ->where('playlist_track.playlist_id', $this->id)
                    ->whereNotNull('tracks.album_id');
            })
            ->limit(4)
            ->get()
            ->map(fn (Album $a) => $a->coverUrl())
            ->all();
    }

    public function hue(): int
    {
        return ($this->id * 47) % 360;
    }

    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'owner' => $this->user?->name,
            'cover' => $this->coverUrl(),
            'mosaic' => $this->mosaic(),
            'hue' => $this->hue(),
            'is_public' => $this->is_public,
            'url' => route('playlists.show', $this),
        ];
    }
}
