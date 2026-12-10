<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Album;
use App\Models\Artist;
use App\Models\Genre;
use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LibraryApiController extends Controller
{
    public function like(Request $request, Track $track)
    {
        $user = $request->user();
        $exists = DB::table('liked_tracks')->where('user_id', $user->id)->where('track_id', $track->id)->exists();
        $want = $request->has('liked') ? $request->boolean('liked') : ! $exists;

        if ($want && ! $exists) {
            $user->likedTracks()->attach($track->id, ['created_at' => now()]);
        } elseif (! $want && $exists) {
            $user->likedTracks()->detach($track->id);
        }

        return response()->json(['liked' => $want, 'track_id' => $track->id]);
    }

    public function saveAlbum(Request $request, Album $album)
    {
        $user = $request->user();
        $exists = DB::table('saved_albums')->where('user_id', $user->id)->where('album_id', $album->id)->exists();
        $exists ? $user->savedAlbums()->detach($album->id) : $user->savedAlbums()->attach($album->id, ['created_at' => now()]);

        return response()->json(['saved' => ! $exists]);
    }

    public function followArtist(Request $request, Artist $artist)
    {
        $user = $request->user();
        $exists = DB::table('followed_artists')->where('user_id', $user->id)->where('artist_id', $artist->id)->exists();
        $exists ? $user->followedArtists()->detach($artist->id) : $user->followedArtists()->attach($artist->id, ['created_at' => now()]);

        return response()->json([
            'following' => ! $exists,
            'followers' => DB::table('followed_artists')->where('artist_id', $artist->id)->count(),
        ]);
    }

    /** Track list for a playable collection (album, artist, playlist, liked, genre, recent). */
    public function collection(Request $request, string $type, string $id)
    {
        $user = $request->user();
        $tracks = match ($type) {
            'album' => Album::findOrFail((int) $id)->tracks()->visible()->withPlayerData()->get(),
            'artist' => Artist::findOrFail((int) $id)->tracks()->visible()->withPlayerData()
                ->orderByDesc('play_count')->orderBy('album_id')->orderBy('track_number')->get(),
            'playlist' => (function () use ($id) {
                $playlist = Playlist::findOrFail((int) $id);
                Gate::authorize('view-playlist', $playlist);

                return $playlist->tracks()->visible()->withPlayerData()->get();
            })(),
            'liked' => $user->likedTracks()->visible()->withPlayerData()->orderByDesc('liked_tracks.created_at')->get(),
            'genre' => Genre::where('slug', $id)->firstOrFail()->tracks()->visible()->withPlayerData()->orderByDesc('play_count')->limit(200)->get(),
            'track' => Track::visible()->withPlayerData()->whereKey((int) $id)->get(),
            'recent' => (function () use ($user) {
                $ids = DB::table('listens')->where('user_id', $user->id)
                    ->select('track_id', DB::raw('MAX(started_at) as last_at'))
                    ->groupBy('track_id')->orderByDesc('last_at')->limit(50)->pluck('track_id')->all();
                $byId = Track::visible()->withPlayerData()->whereIn('id', $ids)->get()->keyBy('id');

                return collect($ids)->map(fn ($i) => $byId[$i] ?? null)->filter()->values();
            })(),
            'all' => Track::visible()->withPlayerData()->inRandomOrder()->limit(200)->get(),
            default => abort(404),
        };

        return response()->json(['tracks' => $this->playerTracks($tracks)]);
    }

    public function lyrics(Track $track)
    {
        $lyric = $track->lyric;

        return response()->json($lyric
            ? ['type' => $lyric->type, 'content' => $lyric->content, 'source' => $lyric->source]
            : ['type' => null, 'content' => null]);
    }
}
