<?php

namespace App\Http\Controllers;

use App\Models\Playlist;
use App\Services\ArtworkStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PlaylistController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return view('pages.playlists', [
            'mine' => $user->playlists()->with('user')->withCount('tracks')->latest('updated_at')->get(),
            'public' => Playlist::with('user')->withCount('tracks')->where('is_public', true)->where('user_id', '!=', $user->id)
                ->whereHas('tracks')->latest('updated_at')->limit(48)->get(),
        ]);
    }

    public function show(Request $request, Playlist $playlist)
    {
        Gate::authorize('view-playlist', $playlist);
        $playlist->load('user');
        $tracks = $playlist->tracks()->visible()->withPlayerData()->get();

        return view('pages.playlist', [
            'playlist' => $playlist,
            'tracks' => $tracks,
            'duration' => $tracks->sum('duration'),
            'canEdit' => Gate::allows('edit-playlist', $playlist),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_public' => ['nullable', 'boolean'],
            'track_ids' => ['nullable', 'array', 'max:500'],
            'track_ids.*' => ['integer', 'exists:tracks,id'],
        ]);
        $user = $request->user();
        $name = trim((string) ($data['name'] ?? '')) ?: 'My Playlist #'.($user->playlists()->count() + 1);

        $playlist = DB::transaction(function () use ($user, $name, $data) {
            $playlist = $user->playlists()->create([
                'name' => $name,
                'description' => $data['description'] ?? null,
                'is_public' => (bool) ($data['is_public'] ?? false),
            ]);
            $now = now();
            foreach (array_values(array_unique($data['track_ids'] ?? [])) as $i => $id) {
                $playlist->tracks()->attach($id, ['position' => $i, 'added_at' => $now]);
            }

            return $playlist;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'playlist' => ['id' => $playlist->id, 'name' => $playlist->name, 'url' => route('playlists.show', $playlist)],
            ], 201);
        }

        return redirect()->route('playlists.show', $playlist)->with('status', 'Playlist created.');
    }

    public function update(Request $request, Playlist $playlist, ArtworkStore $artwork)
    {
        Gate::authorize('edit-playlist', $playlist);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_public' => ['nullable', 'boolean'],
            'cover' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'remove_cover' => ['nullable', 'boolean'],
        ]);

        $playlist->fill([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_public' => $request->boolean('is_public'),
        ]);
        if ($request->boolean('remove_cover')) {
            $playlist->cover_path = null;
        }
        if ($request->hasFile('cover')) {
            $stored = $artwork->storeFile($request->file('cover')->getRealPath(), 'playlists', 800);
            if (! $stored) {
                return back()->withErrors(['cover' => 'That image could not be read.']);
            }
            $playlist->cover_path = $stored;
        }
        $playlist->save();

        return redirect()->route('playlists.show', $playlist)->with('status', 'Playlist updated.');
    }

    public function destroy(Request $request, Playlist $playlist)
    {
        Gate::authorize('edit-playlist', $playlist);
        $playlist->delete();

        return redirect()->route('library')->with('status', 'Playlist deleted.');
    }

    public function duplicate(Request $request, Playlist $playlist)
    {
        Gate::authorize('view-playlist', $playlist);

        $copy = DB::transaction(function () use ($request, $playlist) {
            $copy = $request->user()->playlists()->create([
                'name' => mb_substr($playlist->name.' (copy)', 0, 120),
                'description' => $playlist->description,
                'is_public' => false,
                'cover_path' => $playlist->cover_path,
            ]);
            $rows = DB::table('playlist_track')->where('playlist_id', $playlist->id)->orderBy('position')->get();
            $now = now();
            $insert = $rows->map(fn ($r) => [
                'playlist_id' => $copy->id, 'track_id' => $r->track_id, 'position' => $r->position, 'added_at' => $now,
            ])->all();
            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table('playlist_track')->insert($chunk);
            }

            return $copy;
        });

        return redirect()->route('playlists.show', $copy)->with('status', 'Playlist duplicated.');
    }
}
