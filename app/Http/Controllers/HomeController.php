<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\Artist;
use App\Models\Genre;
use App\Models\MediaAsset;
use App\Models\SiteSetting;
use App\Models\Track;
use App\Services\Recommender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    public function index(Request $request, Recommender $recommender)
    {
        $user = $request->user();

        $catalogEmpty = ! Track::visible()->exists();

        // Hero: admin-picked album, otherwise the newest album with artwork.
        $hero = null;
        if ($id = SiteSetting::get('featured_album_id')) {
            $hero = Album::with('artist')->find($id);
        }
        $hero ??= Album::with('artist')->whereHas('tracks', fn ($q) => $q->visible())
            ->orderByRaw('cover_path IS NULL')->latest('id')->first();
        $heroTracks = $hero ? $hero->tracks()->visible()->withPlayerData()->get() : collect();

        // Recently played: unique tracks ordered by the last time they were heard.
        $recentRows = DB::table('listens')->where('user_id', $user->id)
            ->select('track_id', DB::raw('MAX(started_at) as last_at'))
            ->groupBy('track_id')->orderByDesc('last_at')->limit(12)->get();
        $recentTracks = Track::visible()->withPlayerData()->whereIn('id', $recentRows->pluck('track_id'))->get()->keyBy('id');
        $recentlyPlayed = $recentRows->map(fn ($r) => $recentTracks[$r->track_id] ?? null)->filter()->values();

        // Continue listening: albums and playlists the user was in the middle of.
        $continueAlbums = $recentlyPlayed->pluck('album')->filter()->unique('id')->take(6)->values();

        $recommended = $recommender->tracksFor($user, 10);
        $discover = $recommender->unheard($user, 10);
        $recentAlbums = Album::with('artist')->whereHas('tracks', fn ($q) => $q->visible())->latest('id')->limit(10)->get();
        $popular = Track::visible()->withPlayerData()->where('play_count', '>', 0)->orderByDesc('play_count')->limit(10)->get();

        $featuredIds = array_filter(array_map('intval', explode(',', (string) SiteSetting::get('featured_artist_ids', ''))));
        $artists = $featuredIds
            ? Artist::whereIn('id', $featuredIds)->with('albums')->get()
            : Artist::whereHas('tracks', fn ($q) => $q->visible())->withSum('tracks as plays', 'play_count')->withCount('tracks')
                ->orderByDesc('plays')->orderByDesc('tracks_count')->with('albums')->limit(8)->get();

        $playlists = $user->playlists()->with('user')->latest('updated_at')->limit(8)->get();
        $genres = Genre::whereHas('tracks', fn ($q) => $q->visible())->withCount('tracks')->orderByDesc('tracks_count')->limit(12)->get();

        return view('pages.home', [
            'bg' => $user->prefs()['bg_video'] ? MediaAsset::background('home') : null,
            'catalogEmpty' => $catalogEmpty,
            'hero' => $hero,
            'heroTracks' => $heroTracks,
            'heroTagline' => SiteSetting::get('hero_tagline'),
            'recentlyPlayed' => $recentlyPlayed,
            'continueAlbums' => $continueAlbums,
            'recommended' => $recommended,
            'hasHistory' => $recentRows->isNotEmpty(),
            'discover' => $discover,
            'recentAlbums' => $recentAlbums,
            'popular' => $popular,
            'artists' => $artists,
            'playlists' => $playlists,
            'genres' => $genres,
        ]);
    }
}
