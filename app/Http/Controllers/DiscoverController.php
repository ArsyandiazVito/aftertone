<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\Genre;
use App\Models\Track;
use App\Services\Recommender;
use Illuminate\Http\Request;

class DiscoverController extends Controller
{
    public function index(Request $request, Recommender $recommender)
    {
        $user = $request->user();

        return view('pages.discover', [
            'genres' => Genre::whereHas('tracks', fn ($q) => $q->visible())->withCount('tracks')->orderByDesc('tracks_count')->get(),
            'recent' => Track::visible()->withPlayerData()->latest('id')->limit(10)->get(),
            'popular' => Track::visible()->withPlayerData()->where('play_count', '>', 0)->orderByDesc('play_count')->limit(10)->get(),
            'random' => Track::visible()->withPlayerData()->inRandomOrder()->limit(10)->get(),
            'artists' => $recommender->artistsFor($user, 8),
            'albums' => $recommender->albumsFor($user, 8),
            'personal' => $recommender->affinity($user)['has_history'],
        ]);
    }

    public function genre(Genre $genre)
    {
        $tracks = $genre->tracks()->visible()->withPlayerData()->orderByDesc('play_count')->orderBy('title')->paginate(50);
        $albums = Album::with('artist')->whereHas('tracks', fn ($q) => $q->visible()->whereHas('genres', fn ($g) => $g->where('genres.id', $genre->id)))
            ->limit(12)->get();

        return view('pages.genre', compact('genre', 'tracks', 'albums'));
    }
}
