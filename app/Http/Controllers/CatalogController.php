<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\Artist;
use App\Services\Recommender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    public function artist(Request $request, Artist $artist, Recommender $recommender)
    {
        $popular = $artist->tracks()->visible()->withPlayerData()->orderByDesc('play_count')->orderBy('title')->limit(10)->get();
        abort_if($popular->isEmpty() && ! $request->user()->isAdmin(), 404);

        $albums = Album::where('artist_id', $artist->id)->whereHas('tracks', fn ($q) => $q->visible())
            ->withCount(['tracks' => fn ($q) => $q->visible()])->orderByDesc('year')->orderBy('title')->get();
        $singles = $albums->filter(fn ($a) => $a->is_single || $a->tracks_count === 1)->values();
        $albums = $albums->reject(fn ($a) => $a->is_single || $a->tracks_count === 1)->values();

        // Albums by other artists this artist appears on.
        $appearsOn = Album::with('artist')->where(fn ($q) => $q->where('artist_id', '!=', $artist->id)->orWhereNull('artist_id'))
            ->whereHas('tracks', fn ($q) => $q->visible()->whereHas('artists', fn ($a) => $a->where('artists.id', $artist->id)))
            ->limit(10)->get();

        $listeners = DB::table('listens')->join('artist_track', 'artist_track.track_id', '=', 'listens.track_id')
            ->where('artist_track.artist_id', $artist->id)->where('listens.counted', true)->distinct()->count('listens.user_id');

        return view('pages.artist', [
            'artist' => $artist,
            'popular' => $popular,
            'albums' => $albums,
            'singles' => $singles,
            'appearsOn' => $appearsOn,
            'related' => $recommender->relatedArtists($artist),
            'following' => DB::table('followed_artists')->where('user_id', $request->user()->id)->where('artist_id', $artist->id)->exists(),
            'followers' => DB::table('followed_artists')->where('artist_id', $artist->id)->count(),
            'listeners' => $listeners,
            'trackCount' => $artist->tracks()->visible()->count(),
        ]);
    }

    public function album(Request $request, Album $album)
    {
        $album->load('artist');
        $tracks = $album->tracks()->visible()->withPlayerData()->get();
        abort_if($tracks->isEmpty() && ! $request->user()->isAdmin(), 404);

        $more = $album->artist
            ? Album::where('artist_id', $album->artist_id)->where('id', '!=', $album->id)->whereHas('tracks', fn ($q) => $q->visible())->limit(8)->get()
            : collect();

        return view('pages.album', [
            'album' => $album,
            'tracks' => $tracks,
            'duration' => $tracks->sum('duration'),
            'saved' => DB::table('saved_albums')->where('user_id', $request->user()->id)->where('album_id', $album->id)->exists(),
            'discs' => $tracks->pluck('disc_number')->unique()->count(),
            'genres' => $tracks->load('genres')->pluck('genres')->flatten()->unique('id')->values(),
            'more' => $more,
        ]);
    }
}
