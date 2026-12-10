<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Track;
use App\Services\YouTube;
use App\Services\YouTubeException;
use Illuminate\Http\Request;

class YouTubeController extends Controller
{
    /** HTML fragment with YouTube results (search, or a single pasted link). */
    public function search(Request $request, YouTube $youtube)
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 200);
        $state = ['q' => $q, 'items' => [], 'error' => null, 'canSearch' => YouTube::canSearch(), 'isLink' => false];

        if (! YouTube::enabled()) {
            $state['error'] = 'YouTube is turned off on this server.';

            return view('partials.youtube-results', $state);
        }
        if ($q === '') {
            return view('partials.youtube-results', $state);
        }

        try {
            if ($id = YouTube::parseId($q)) {
                $info = $youtube->info($id);
                if ($info) {
                    $state['items'] = [$info];
                    $state['isLink'] = true;
                } elseif (YouTube::isUrl($q)) {
                    $state['error'] = 'That video can’t be played here — it may be private, removed, or the owner disabled embedding.';
                }
            }
            if (! $state['items'] && ! $state['error']) {
                if (! YouTube::canSearch()) {
                    $state['error'] = 'search-needs-key';
                } else {
                    $state['items'] = $youtube->search($q);
                }
            }
        } catch (YouTubeException $e) {
            $state['error'] = $e->getMessage();
        } catch (\Throwable $e) {
            report($e);
            $state['error'] = 'YouTube is not reachable from this server right now.';
        }

        // Videos already in the catalog keep their likes/ids.
        $ids = array_column($state['items'], 'id');
        $known = $ids ? Track::where('source', 'youtube')->whereIn('external_id', $ids)->withPlayerData()->get()->keyBy('external_id') : collect();
        $state['known'] = $known;

        return view('partials.youtube-results', $state);
    }

    /** Turn a video into a catalog track (once) and return it in player format. */
    public function resolve(Request $request, YouTube $youtube)
    {
        $data = $request->validate(['video' => ['required', 'string', 'max:300']]);
        abort_unless(YouTube::enabled(), 403, 'YouTube is turned off on this server.');

        $id = YouTube::parseId($data['video']);
        if (! $id) {
            return response()->json(['message' => 'That is not a YouTube link.'], 422);
        }

        try {
            $track = $youtube->resolve($id);
        } catch (YouTubeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'YouTube is not reachable from this server right now.'], 503);
        }

        if (! $track) {
            return response()->json(['message' => 'This video can’t be played here (private, removed or embedding disabled).'], 404);
        }
        if ($track->is_hidden || ! $track->is_playable) {
            return response()->json(['message' => 'An administrator has disabled this video.'], 403);
        }

        $track->loadMissing(['artists:id,name', 'album:id,title,cover_path,accent_color,artist_id']);

        return response()->json(['track' => $this->playerTracks([$track])[0]]);
    }
}
