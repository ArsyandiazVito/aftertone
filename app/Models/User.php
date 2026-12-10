<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? route('media', ['type' => 'avatars', 'file' => $this->avatar_path]) : null;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $letters = array_map(fn ($p) => mb_substr($p, 0, 1), array_slice($parts, 0, 2));

        return mb_strtoupper(implode('', $letters)) ?: 'A';
    }

    public function playlists(): HasMany
    {
        return $this->hasMany(Playlist::class);
    }

    public function likedTracks(): BelongsToMany
    {
        return $this->belongsToMany(Track::class, 'liked_tracks')->withPivot('created_at');
    }

    public function savedAlbums(): BelongsToMany
    {
        return $this->belongsToMany(Album::class, 'saved_albums')->withPivot('created_at');
    }

    public function followedArtists(): BelongsToMany
    {
        return $this->belongsToMany(Artist::class, 'followed_artists')->withPivot('created_at');
    }

    public function listens(): HasMany
    {
        return $this->hasMany(Listen::class);
    }

    public function playbackState(): HasOne
    {
        return $this->hasOne(PlaybackState::class);
    }

    public function settingsRecord(): HasOne
    {
        return $this->hasOne(UserSetting::class);
    }

    public function searchHistories(): HasMany
    {
        return $this->hasMany(SearchHistory::class);
    }

    /** Effective preferences merged over defaults. */
    public function prefs(): array
    {
        $stored = $this->settingsRecord?->data ?? [];

        return array_merge(UserSetting::DEFAULTS, is_array($stored) ? $stored : []);
    }

    public function updatePrefs(array $values): array
    {
        $record = $this->settingsRecord ?: new UserSetting(['user_id' => $this->id]);
        $record->user_id = $this->id;
        $record->data = array_merge($this->prefs(), UserSetting::sanitize($values));
        $record->save();
        $this->setRelation('settingsRecord', $record);

        return $record->data;
    }
}
