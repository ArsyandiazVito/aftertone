<?php

namespace App\Support;

use App\Models\Track;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Support\Facades\DB;

/** Initial state handed to the front-end once per full page load. */
class Boot
{
    public static function likedIds(User $user): array
    {
        static $cache = [];

        return $cache[$user->id] ??= DB::table('liked_tracks')->where('user_id', $user->id)->pluck('track_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function payload(User $user): array
    {
        $prefs = $user->prefs();
        $liked = self::likedIds($user);
        $state = $user->playbackState;

        $player = null;
        if ($state && $state->queue) {
            $ids = array_values(array_filter(array_map('intval', (array) $state->queue)));
            $tracks = Track::visible()->withPlayerData()->whereIn('id', $ids)->get()->keyBy('id');
            $queue = [];
            foreach ($ids as $id) {
                if (isset($tracks[$id])) {
                    $queue[] = $tracks[$id]->toPlayer($liked);
                }
            }
            $index = 0;
            foreach ($queue as $i => $t) {
                if ($t['id'] === (int) $state->track_id) {
                    $index = $i;
                    break;
                }
            }
            if ($queue) {
                $player = [
                    'queue' => $queue,
                    'index' => $index,
                    'position' => (float) $state->position,
                    'shuffle' => (bool) $state->shuffle,
                    'repeat' => $state->repeat,
                    'volume' => (int) $state->volume,
                    'muted' => (bool) $state->muted,
                ];
            }
        }

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'is_admin' => $user->isAdmin(),
            ],
            'prefs' => $prefs,
            'accents' => UserSetting::ACCENTS,
            'liked' => $liked,
            'playlists' => $user->playlists()->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->all(),
            'player' => $player,
            'volume' => $state ? (int) $state->volume : (int) $prefs['default_volume'],
            'listenThreshold' => (int) config('aftertone.listen_threshold_seconds'),
            'youtube' => ['enabled' => \App\Services\YouTube::enabled(), 'search' => \App\Services\YouTube::canSearch()],
            'routes' => [
                'state' => route('api.player.state'),
                'listen' => route('api.listens'),
                'like' => url('/api/tracks/__ID__/like'),
                'lyrics' => url('/api/tracks/__ID__/lyrics'),
                'collection' => url('/api/collections/__TYPE__/__ID__'),
                'playlistAdd' => url('/api/playlists/__ID__/tracks'),
                'playlistRemove' => url('/api/playlists/__ID__/tracks/__TRACK__'),
                'playlistOrder' => url('/api/playlists/__ID__/order'),
                'playlistCreate' => route('playlists.store'),
                'prefs' => route('api.prefs'),
                'search' => route('api.search'),
                'suggest' => route('api.search.suggest'),
                'searchHistory' => route('api.search.history'),
                'saveAlbum' => url('/api/albums/__ID__/save'),
                'followArtist' => url('/api/artists/__ID__/follow'),
                'ytSearch' => route('api.youtube.search'),
                'ytResolve' => route('api.youtube.resolve'),
            ],
        ];
    }
}
