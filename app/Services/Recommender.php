<?php

namespace App\Services;

use App\Models\Album;
use App\Models\Artist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rule-based recommendations (no AI): weights artists and genres from the
 * user's likes, follows and real listening time, then scores the catalog.
 */
class Recommender
{
    private array $affinity = [];

    public function affinity(User $user): array
    {
        if (isset($this->affinity[$user->id])) {
            return $this->affinity[$user->id];
        }
        $artists = [];
        $genres = [];

        $add = function (array &$bag, $id, float $w) {
            $bag[$id] = ($bag[$id] ?? 0) + $w;
        };

        $liked = DB::table('liked_tracks')->where('user_id', $user->id)->pluck('track_id');
        foreach (DB::table('artist_track')->whereIn('track_id', $liked)->pluck('artist_id') as $id) {
            $add($artists, $id, 3);
        }
        foreach (DB::table('genre_track')->whereIn('track_id', $liked)->pluck('genre_id') as $id) {
            $add($genres, $id, 2);
        }
        foreach (DB::table('followed_artists')->where('user_id', $user->id)->pluck('artist_id') as $id) {
            $add($artists, $id, 4);
        }

        $listens = DB::table('listens')
            ->where('user_id', $user->id)
            ->where('started_at', '>=', now()->subDays(120))
            ->where('counted', true)
            ->select('track_id', DB::raw('COUNT(*) as plays'))
            ->groupBy('track_id')
            ->pluck('plays', 'track_id');
        if ($listens->isNotEmpty()) {
            $trackIds = $listens->keys();
            foreach (DB::table('artist_track')->whereIn('track_id', $trackIds)->get(['track_id', 'artist_id']) as $row) {
                $add($artists, $row->artist_id, min(6, (float) $listens[$row->track_id]));
            }
            foreach (DB::table('genre_track')->whereIn('track_id', $trackIds)->get(['track_id', 'genre_id']) as $row) {
                $add($genres, $row->genre_id, min(4, (float) $listens[$row->track_id] * 0.6));
            }
        }

        return $this->affinity[$user->id] = ['artists' => $artists, 'genres' => $genres, 'has_history' => $artists || $genres];
    }

    /** @return Collection<Track> */
    public function tracksFor(User $user, int $limit = 12, bool $avoidRecent = true): Collection
    {
        $aff = $this->affinity($user);
        $recent = $avoidRecent
            ? DB::table('listens')->where('user_id', $user->id)->where('started_at', '>=', now()->subDays(2))->pluck('track_id')->all()
            : [];
        $maxPlays = max(1, (int) Track::visible()->max('play_count'));

        $pool = Track::visible()->withPlayerData()->with('genres:id')
            ->orderByDesc('play_count')->orderByDesc('id')->limit(600)->get();

        $scored = $pool->map(function (Track $t) use ($aff, $recent, $maxPlays) {
            $score = 0.0;
            foreach ($t->artists as $a) {
                $score += $aff['artists'][$a->id] ?? 0;
            }
            foreach ($t->genres as $g) {
                $score += $aff['genres'][$g->id] ?? 0;
            }
            $score += ($t->play_count / $maxPlays) * 1.5;
            $score += $t->created_at && $t->created_at->gt(now()->subDays(21)) ? 0.8 : 0;
            if (in_array($t->id, $recent, true)) {
                $score -= 4;
            }

            return ['track' => $t, 'score' => $score + mt_rand(0, 100) / 100];
        });

        return $scored->sortByDesc('score')->take($limit)->pluck('track')->values();
    }

    /** Tracks the user has never played — "Discover Something New". */
    public function unheard(User $user, int $limit = 12): Collection
    {
        $heard = DB::table('listens')->where('user_id', $user->id)->distinct()->pluck('track_id');

        return Track::visible()->withPlayerData()
            ->whereNotIn('id', $heard)
            ->inRandomOrder()
            ->limit($limit)
            ->get();
    }

    public function artistsFor(User $user, int $limit = 8): Collection
    {
        $aff = $this->affinity($user);
        $followed = DB::table('followed_artists')->where('user_id', $user->id)->pluck('artist_id')->all();
        $genreIds = array_keys($aff['genres']);

        $query = Artist::query()->whereNotIn('id', $followed)->whereHas('tracks', fn ($q) => $q->visible());
        if ($genreIds) {
            $query->withCount(['tracks as genre_hits' => fn ($q) => $q->whereHas('genres', fn ($g) => $g->whereIn('genres.id', $genreIds))])
                ->orderByDesc('genre_hits');
        }

        return $query->withSum('tracks as plays', 'play_count')->orderByDesc('plays')->limit($limit)->with('albums')->get();
    }

    public function albumsFor(User $user, int $limit = 8): Collection
    {
        $aff = $this->affinity($user);
        $saved = DB::table('saved_albums')->where('user_id', $user->id)->pluck('album_id')->all();
        $artistIds = array_keys($aff['artists']);

        $query = Album::query()->with('artist')->whereNotIn('id', $saved)
            ->whereHas('tracks', fn ($q) => $q->visible());
        if ($artistIds) {
            $ids = implode(',', array_map('intval', $artistIds));
            $query->orderByRaw("CASE WHEN artist_id IN ({$ids}) THEN 0 ELSE 1 END");
        }

        return $query->withSum('tracks as plays', 'play_count')->orderByDesc('plays')->latest('id')->limit($limit)->get();
    }

    /** Related artists share genres or appear on the same tracks/albums. */
    public function relatedArtists(Artist $artist, int $limit = 8): Collection
    {
        $trackIds = DB::table('artist_track')->where('artist_id', $artist->id)->pluck('track_id');
        $genreIds = DB::table('genre_track')->whereIn('track_id', $trackIds)->distinct()->pluck('genre_id');
        $coArtists = DB::table('artist_track')->whereIn('track_id', $trackIds)->where('artist_id', '!=', $artist->id)->distinct()->pluck('artist_id');

        $byGenre = $genreIds->isEmpty() ? collect() : DB::table('genre_track')
            ->join('artist_track', 'artist_track.track_id', '=', 'genre_track.track_id')
            ->whereIn('genre_track.genre_id', $genreIds)
            ->where('artist_track.artist_id', '!=', $artist->id)
            ->select('artist_track.artist_id', DB::raw('COUNT(*) as hits'))
            ->groupBy('artist_track.artist_id')
            ->orderByDesc('hits')
            ->limit($limit * 2)
            ->pluck('artist_track.artist_id');

        $ids = $coArtists->merge($byGenre)->unique()->take($limit)->all();

        return Artist::whereIn('id', $ids)->with('albums')->get()
            ->sortBy(fn ($a) => array_search($a->id, $ids))->values();
    }
}
