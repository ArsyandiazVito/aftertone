<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Listen;
use App\Models\PlaybackState;
use App\Models\Track;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlayerApiController extends Controller
{
    /** Persist queue/position/volume so a refresh (or another device) can resume. */
    public function state(Request $request)
    {
        $data = $request->validate([
            'track_id' => ['nullable', 'integer'],
            'position' => ['nullable', 'numeric', 'min:0'],
            'queue' => ['nullable', 'array', 'max:500'],
            'queue.*' => ['integer'],
            'shuffle' => ['nullable', 'boolean'],
            'repeat' => ['nullable', 'in:off,all,one'],
            'volume' => ['nullable', 'integer', 'between:0,100'],
            'muted' => ['nullable', 'boolean'],
        ]);

        $trackId = isset($data['track_id']) && Track::whereKey($data['track_id'])->exists() ? (int) $data['track_id'] : null;

        PlaybackState::updateOrCreate(['user_id' => $request->user()->id], [
            'track_id' => $trackId,
            'position' => round((float) ($data['position'] ?? 0), 2),
            'queue' => array_values(array_map('intval', $data['queue'] ?? [])),
            'shuffle' => (bool) ($data['shuffle'] ?? false),
            'repeat' => $data['repeat'] ?? 'off',
            'volume' => (int) ($data['volume'] ?? 80),
            'muted' => (bool) ($data['muted'] ?? false),
        ]);

        return response()->json(['ok' => true]);
    }

    /**
     * Listening heartbeat. The client sends the real seconds heard for one
     * play session (seeks are not counted); repeated beats update the same
     * row, so a session can never be counted twice.
     */
    public function listen(Request $request)
    {
        $data = $request->validate([
            'session_key' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-]+$/'],
            'track_id' => ['required', 'integer', 'exists:tracks,id'],
            'listened' => ['required', 'numeric', 'min:0', 'max:86400'],
            'completed' => ['nullable', 'boolean'],
            'duration' => ['nullable', 'numeric', 'min:0', 'max:86400'],
        ]);
        $user = $request->user();

        if ($user->prefs()['history_paused']) {
            return response()->json(['recorded' => false, 'reason' => 'history_paused']);
        }

        $track = Track::find($data['track_id']);
        // YouTube links added without an API key have no duration yet: learn it from the player.
        if ((float) $track->duration < 1 && $track->source === 'youtube' && ! empty($data['duration']) && $data['duration'] >= 1) {
            $track->forceFill(['duration' => round((float) $data['duration'], 2)])->save();
        }
        $duration = (float) $track->duration >= 1 ? (float) $track->duration : 86400.0;
        // Never accept more listening time than the track could physically provide.
        $listened = min((float) $data['listened'], $duration * 1.05);
        $threshold = min((float) config('aftertone.listen_threshold_seconds'), $duration * 0.5);

        DB::transaction(function () use ($user, $track, $data, $listened, $threshold) {
            $listen = Listen::where('user_id', $user->id)->where('session_key', $data['session_key'])->lockForUpdate()->first();
            if (! $listen) {
                $listen = new Listen([
                    'user_id' => $user->id,
                    'track_id' => $track->id,
                    'session_key' => $data['session_key'],
                    'started_at' => now()->subSeconds((int) $listened),
                ]);
            }
            if ((int) $listen->track_id !== (int) $track->id) {
                return;
            }
            $listen->listened_seconds = max((float) $listen->listened_seconds, $listened);
            $listen->completed = $listen->completed || (bool) ($data['completed'] ?? false);
            if (! $listen->counted && $listen->listened_seconds >= $threshold) {
                $listen->counted = true;
                $track->increment('play_count');
            }
            $listen->save();
        });

        return response()->json(['recorded' => true]);
    }

    /** Lightweight UI preferences (sidebar, library view/sort, volume default...). */
    public function prefs(Request $request)
    {
        $prefs = $request->user()->updatePrefs($request->only([
            'sidebar_collapsed', 'library_view', 'library_sort', 'visualizer', 'bg_video', 'motion', 'accent', 'theme',
        ]));

        return response()->json(['prefs' => $prefs]);
    }
}
