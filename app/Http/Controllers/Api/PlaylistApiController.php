<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PlaylistApiController extends Controller
{
    public function add(Request $request, Playlist $playlist)
    {
        Gate::authorize('edit-playlist', $playlist);
        $data = $request->validate([
            'track_ids' => ['required', 'array', 'min:1', 'max:500'],
            'track_ids.*' => ['integer'],
        ]);

        $ids = Track::whereIn('id', $data['track_ids'])->pluck('id')->all();
        $added = DB::transaction(function () use ($playlist, $ids) {
            $existing = DB::table('playlist_track')->where('playlist_id', $playlist->id)->pluck('track_id')->all();
            $new = array_values(array_diff(array_unique($ids), $existing));
            $pos = (int) DB::table('playlist_track')->where('playlist_id', $playlist->id)->max('position');
            $now = now();
            foreach ($new as $i => $id) {
                DB::table('playlist_track')->insert([
                    'playlist_id' => $playlist->id, 'track_id' => $id, 'position' => $pos + 1 + $i, 'added_at' => $now,
                ]);
            }
            $playlist->touch();

            return count($new);
        });

        $skipped = count($ids) - $added;

        return response()->json([
            'added' => $added,
            'message' => $added
                ? "Added to {$playlist->name}".($skipped ? " ({$skipped} already there)" : '')
                : "Already in {$playlist->name}",
        ]);
    }

    public function remove(Request $request, Playlist $playlist, Track $track)
    {
        Gate::authorize('edit-playlist', $playlist);
        DB::table('playlist_track')->where('playlist_id', $playlist->id)->where('track_id', $track->id)->delete();
        $playlist->touch();

        return response()->json(['removed' => true]);
    }

    public function reorder(Request $request, Playlist $playlist)
    {
        Gate::authorize('edit-playlist', $playlist);
        $data = $request->validate([
            'track_ids' => ['required', 'array', 'max:5000'],
            'track_ids.*' => ['integer'],
        ]);

        DB::transaction(function () use ($playlist, $data) {
            $current = DB::table('playlist_track')->where('playlist_id', $playlist->id)->orderBy('position')->pluck('track_id')->all();
            // Keep any tracks the client didn't send (e.g. hidden ones) at the end, in their old order.
            $order = array_values(array_intersect(array_unique(array_map('intval', $data['track_ids'])), $current));
            $order = array_merge($order, array_values(array_diff($current, $order)));
            foreach ($order as $pos => $trackId) {
                DB::table('playlist_track')->where('playlist_id', $playlist->id)->where('track_id', $trackId)->update(['position' => $pos]);
            }
            $playlist->touch();
        });

        return response()->json(['ok' => true]);
    }
}
