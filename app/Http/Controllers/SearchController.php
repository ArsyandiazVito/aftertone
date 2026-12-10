<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\Artist;
use App\Models\Genre;
use App\Models\MediaAsset;
use App\Models\Playlist;
use App\Models\SearchHistory;
use App\Models\Track;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index(Request $request)
    {
        $q = $this->query($request);

        return view('pages.search', [
            'q' => $q,
            'bg' => $request->user()->prefs()['bg_video'] ? MediaAsset::background('search') : null,
            'results' => $q !== '' ? $this->search($request, $q) : null,
            'history' => $request->user()->searchHistories()->latest('updated_at')->limit(8)->pluck('query'),
            'genres' => Genre::whereHas('tracks', fn ($t) => $t->visible())->withCount('tracks')->orderBy('name')->get(),
            'youtube' => ['enabled' => \App\Services\YouTube::enabled(), 'search' => \App\Services\YouTube::canSearch()],
            'tab' => $request->query('tab') === 'youtube' && \App\Services\YouTube::enabled() ? 'youtube' : 'library',
        ]);
    }

    /** HTML fragment for live search. */
    public function results(Request $request)
    {
        $q = $this->query($request);
        if ($q === '') {
            return response('');
        }

        return view('partials.search-results', ['q' => $q, 'results' => $this->search($request, $q)]);
    }

    public function suggest(Request $request)
    {
        $q = $this->query($request);
        if (mb_strlen($q) < 1) {
            return response()->json([]);
        }
        $like = $this->like($q);
        $items = collect()
            ->merge(Track::visible()->where('title', 'like', $like)->orderByDesc('play_count')->limit(4)->pluck('title'))
            ->merge(Artist::where('name', 'like', $like)->whereHas('tracks', fn ($t) => $t->visible())->limit(3)->pluck('name'))
            ->merge(Album::where('title', 'like', $like)->limit(3)->pluck('title'))
            ->unique(fn ($s) => mb_strtolower($s))->take(8)->values();

        return response()->json($items);
    }

    public function storeHistory(Request $request)
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:1', 'max:120']]);
        $user = $request->user();
        $query = trim($data['q']);

        $existing = $user->searchHistories()->whereRaw('LOWER(`query`) = ?', [mb_strtolower($query)])->first();
        if ($existing) {
            $existing->touch();
        } else {
            $user->searchHistories()->create(['query' => $query]);
            $ids = $user->searchHistories()->latest('updated_at')->skip(30)->take(100)->pluck('id');
            if ($ids->isNotEmpty()) {
                SearchHistory::whereIn('id', $ids)->delete();
            }
        }

        return response()->json(['ok' => true]);
    }

    public function clearHistory(Request $request)
    {
        $request->user()->searchHistories()->delete();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    private function query(Request $request): string
    {
        return mb_substr(trim((string) $request->query('q', '')), 0, 120);
    }

    /** Escape LIKE wildcards so user input is matched literally (bindings prevent SQL injection). */
    private function like(string $q): string
    {
        return '%'.addcslashes($q, '%_\\').'%';
    }

    private function search(Request $request, string $q): array
    {
        $like = $this->like($q);
        $user = $request->user();
        $page = max(1, (int) $request->query('page', 1));

        $tracks = Track::visible()->withPlayerData()
            ->where(function ($w) use ($like) {
                $w->where('title', 'like', $like)
                    ->orWhereHas('artists', fn ($a) => $a->where('name', 'like', $like))
                    ->orWhereHas('album', fn ($a) => $a->where('title', 'like', $like));
            })
            ->orderByRaw('CASE WHEN title LIKE ? THEN 0 ELSE 1 END', [addcslashes($q, '%_\\').'%'])
            ->orderByDesc('play_count')
            ->paginate(20, ['*'], 'page', $page)
            ->withPath(route('search'))
            ->withQueryString();

        $artists = Artist::where('name', 'like', $like)->whereHas('tracks', fn ($t) => $t->visible())->with('albums')->limit(8)->get();
        $albums = Album::with('artist')->where('title', 'like', $like)->whereHas('tracks', fn ($t) => $t->visible())->limit(8)->get();
        $playlists = Playlist::with('user')
            ->where(fn ($w) => $w->where('is_public', true)->orWhere('user_id', $user->id))
            ->where('name', 'like', $like)->limit(8)->get();
        $genres = Genre::where('name', 'like', $like)->limit(8)->get();

        // Top result: exact-ish artist > album > first track.
        $lower = mb_strtolower($q);
        $top = null;
        if ($a = $artists->first(fn ($x) => mb_strtolower($x->name) === $lower) ?? null) {
            $top = ['type' => 'artist', 'item' => $a];
        } elseif ($al = $albums->first(fn ($x) => mb_strtolower($x->title) === $lower)) {
            $top = ['type' => 'album', 'item' => $al];
        } elseif ($tracks->count()) {
            $top = ['type' => 'track', 'item' => $tracks->first()];
        } elseif ($artists->count()) {
            $top = ['type' => 'artist', 'item' => $artists->first()];
        } elseif ($albums->count()) {
            $top = ['type' => 'album', 'item' => $albums->first()];
        }

        return compact('tracks', 'artists', 'albums', 'playlists', 'genres', 'top');
    }
}
