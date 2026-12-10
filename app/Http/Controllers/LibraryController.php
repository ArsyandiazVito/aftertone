<?php

namespace App\Http\Controllers;

use App\Models\Track;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LibraryController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $prefs = $user->prefs();
        $tab = in_array($request->query('tab'), ['playlists', 'albums', 'artists'], true) ? $request->query('tab') : 'playlists';
        $sort = $prefs['library_sort'];

        $playlists = $user->playlists()->withCount('tracks')->get();
        $albums = $user->savedAlbums()->with('artist')->get();
        $artists = $user->followedArtists()->with('albums')->get();

        // "Recently played" ordering uses real listen timestamps.
        $lastPlayedAlbum = DB::table('listens')->join('tracks', 'tracks.id', '=', 'listens.track_id')
            ->where('listens.user_id', $user->id)->groupBy('tracks.album_id')
            ->select('tracks.album_id', DB::raw('MAX(listens.started_at) as last_at'))->pluck('last_at', 'tracks.album_id');
        $lastPlayedArtist = DB::table('listens')->join('artist_track', 'artist_track.track_id', '=', 'listens.track_id')
            ->where('listens.user_id', $user->id)->groupBy('artist_track.artist_id')
            ->select('artist_track.artist_id', DB::raw('MAX(listens.started_at) as last_at'))->pluck('last_at', 'artist_track.artist_id');

        $playlists = (match ($sort) {
            'alpha', 'artist', 'album' => $playlists->sortBy(fn ($p) => mb_strtolower($p->name)),
            'played' => $playlists->sortByDesc('updated_at'),
            default => $playlists->sortByDesc('created_at'),
        })->values();
        $albums = (match ($sort) {
            'alpha', 'album' => $albums->sortBy(fn ($a) => mb_strtolower($a->title)),
            'artist' => $albums->sortBy(fn ($a) => mb_strtolower($a->artist?->name ?? '')),
            'played' => $albums->sortByDesc(fn ($a) => $lastPlayedAlbum[$a->id] ?? ''),
            default => $albums->sortByDesc(fn ($a) => $a->pivot->created_at),
        })->values();
        $artists = (match ($sort) {
            'alpha', 'artist', 'album' => $artists->sortBy(fn ($a) => mb_strtolower($a->name)),
            'played' => $artists->sortByDesc(fn ($a) => $lastPlayedArtist[$a->id] ?? ''),
            default => $artists->sortByDesc(fn ($a) => $a->pivot->created_at),
        })->values();

        return view('pages.library', [
            'tab' => $tab,
            'view' => $prefs['library_view'],
            'sort' => $sort,
            'playlists' => $playlists,
            'albums' => $albums,
            'artists' => $artists,
            'likedCount' => DB::table('liked_tracks')->where('user_id', $user->id)->count(),
        ]);
    }

    public function liked(Request $request)
    {
        $user = $request->user();
        $sort = $user->prefs()['library_sort'];
        $query = $user->likedTracks()->visible()->withPlayerData();
        $query = match ($sort) {
            'alpha' => $query->orderBy('tracks.title'),
            'album' => $query->leftJoin('albums', 'albums.id', '=', 'tracks.album_id')->orderBy('albums.title')->select('tracks.*'),
            'played' => $query->orderByDesc('tracks.play_count'),
            default => $query->orderByDesc('liked_tracks.created_at'),
        };
        $tracks = $query->get();
        if ($sort === 'artist') {
            $tracks = $tracks->sortBy(fn (Track $t) => mb_strtolower($t->artistNames()))->values();
        }

        return view('pages.liked', ['tracks' => $tracks, 'sort' => $sort]);
    }

    public function recent(Request $request)
    {
        $user = $request->user();
        $history = $user->listens()->with(['track' => fn ($q) => $q->withPlayerData()])
            ->latest('started_at')->paginate(50);

        $recentRows = DB::table('listens')->where('user_id', $user->id)
            ->select('track_id', DB::raw('MAX(started_at) as last_at'))
            ->groupBy('track_id')->orderByDesc('last_at')->limit(30)->get();
        $byId = Track::visible()->withPlayerData()->whereIn('id', $recentRows->pluck('track_id'))->get()->keyBy('id');
        $recentTracks = $recentRows->map(fn ($r) => $byId[$r->track_id] ?? null)->filter()->values();

        return view('pages.recent', [
            'history' => $history,
            'recentTracks' => $recentTracks,
            'paused' => $user->prefs()['history_paused'],
        ]);
    }
}
