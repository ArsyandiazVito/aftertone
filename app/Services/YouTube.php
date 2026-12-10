<?php

namespace App\Services;

use App\Models\Artist;
use App\Models\SiteSetting;
use App\Models\Track;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * YouTube integration through official APIs only:
 *  - YouTube Data API v3 for search and video details (needs an API key)
 *  - oEmbed for single links (no key needed)
 *  - playback happens in the visible YouTube IFrame player on the client.
 * Audio is never downloaded or re-streamed by this server.
 */
class YouTube
{
    public const ID = '[A-Za-z0-9_-]{11}';

    public static function key(): ?string
    {
        $key = config('aftertone.youtube_key') ?: SiteSetting::get('youtube_api_key');

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    public static function enabled(): bool
    {
        return SiteSetting::flag('youtube_enabled', true);
    }

    public static function canSearch(): bool
    {
        return self::enabled() && self::key() !== null;
    }

    /**
     * Extract a video id from a URL (watch, youtu.be, shorts, embed, music.youtube.com).
     * With $allowBare, an 11-character token that looks like an id (mixed case plus a digit,
     * "-" or "_") is accepted too; callers fall back to a normal search if it isn't one.
     */
    public static function parseId(string $input, bool $allowBare = true): ?string
    {
        $input = trim($input);
        $patterns = [
            '~youtu\.be/('.self::ID.')~i',
            '~youtube(?:-nocookie)?\.com/(?:embed|shorts|live|v)/('.self::ID.')~i',
            '~youtube\.com/.*[?&]v=('.self::ID.')~i',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $input, $m)) {
                return $m[1];
            }
        }
        if ($allowBare && preg_match('/^'.self::ID.'$/', $input)
            && preg_match('/[A-Z]/', $input) && preg_match('/[a-z]/', $input) && preg_match('/[0-9_-]/', $input)) {
            return $input;
        }

        return null;
    }

    public static function isUrl(string $input): bool
    {
        return self::parseId($input, false) !== null;
    }

    /** Search videos (cached for a day: each search costs 100 quota units). */
    public function search(string $query, int $limit = 15): array
    {
        $key = self::key();
        if (! $key) {
            throw new YouTubeException('YouTube search needs an API key. An admin can add it in Admin → Site settings.');
        }
        $cacheKey = 'yt:search:'.md5(mb_strtolower(trim($query)).'|'.$limit);

        return Cache::remember($cacheKey, now()->addDay(), function () use ($query, $limit, $key) {
            $res = Http::timeout(12)->acceptJson()->get('https://www.googleapis.com/youtube/v3/search', [
                'part' => 'snippet',
                'type' => 'video',
                'videoEmbeddable' => 'true',
                'maxResults' => $limit,
                'q' => $query,
                'key' => $key,
            ]);
            $this->guard($res);
            $ids = collect($res->json('items', []))->pluck('id.videoId')->filter()->values()->all();

            $details = $this->videos($ids);

            return array_values(array_filter(array_map(fn ($id) => $details[$id] ?? null, $ids)));
        });
    }

    /** Details for several videos (1 quota unit per call). Only embeddable, public/unlisted videos are returned. */
    public function videos(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => preg_match('/^'.self::ID.'$/', (string) $id))));
        if (! $ids || ! ($key = self::key())) {
            return [];
        }
        $cacheKey = 'yt:videos:'.md5(implode(',', $ids));

        return Cache::remember($cacheKey, now()->addDay(), function () use ($ids, $key) {
            $res = Http::timeout(12)->acceptJson()->get('https://www.googleapis.com/youtube/v3/videos', [
                'part' => 'snippet,contentDetails,status',
                'id' => implode(',', $ids),
                'key' => $key,
            ]);
            $this->guard($res);
            $out = [];
            foreach ($res->json('items', []) as $item) {
                $status = $item['status'] ?? [];
                if (($status['embeddable'] ?? true) === false || ! in_array($status['privacyStatus'] ?? 'public', ['public', 'unlisted'], true)) {
                    continue;
                }
                $thumbs = $item['snippet']['thumbnails'] ?? [];
                $thumb = $thumbs['maxres']['url'] ?? $thumbs['medium']['url'] ?? $thumbs['high']['url'] ?? $thumbs['default']['url'] ?? null;
                $out[$item['id']] = [
                    'id' => $item['id'],
                    'raw_title' => html_entity_decode((string) ($item['snippet']['title'] ?? ''), ENT_QUOTES | ENT_HTML5),
                    'channel' => html_entity_decode((string) ($item['snippet']['channelTitle'] ?? ''), ENT_QUOTES | ENT_HTML5),
                    'duration' => self::isoDuration($item['contentDetails']['duration'] ?? ''),
                    'thumb' => $thumb ?: "https://i.ytimg.com/vi/{$item['id']}/mqdefault.jpg",
                    'published' => substr((string) ($item['snippet']['publishedAt'] ?? ''), 0, 4) ?: null,
                ] + self::split((string) ($item['snippet']['title'] ?? ''), (string) ($item['snippet']['channelTitle'] ?? ''));
            }

            return $out;
        });
    }

    /** Video info for one id: Data API when a key exists, otherwise oEmbed (no key, no duration). */
    public function info(string $id): ?array
    {
        if (! preg_match('/^'.self::ID.'$/', $id)) {
            return null;
        }
        if (self::key()) {
            return $this->videos([$id])[$id] ?? null;
        }

        return Cache::remember('yt:oembed:'.$id, now()->addDay(), function () use ($id) {
            $res = Http::timeout(10)->acceptJson()->get('https://www.youtube.com/oembed', [
                'url' => "https://www.youtube.com/watch?v={$id}",
                'format' => 'json',
            ]);
            if (! $res->successful()) {
                return null; // 401 = embedding disabled, 404 = removed/private
            }

            return [
                'id' => $id,
                'raw_title' => (string) $res->json('title', ''),
                'channel' => (string) $res->json('author_name', ''),
                'duration' => 0,
                'thumb' => "https://i.ytimg.com/vi/{$id}/mqdefault.jpg",
                'published' => null,
            ] + self::split((string) $res->json('title', ''), (string) $res->json('author_name', ''));
        });
    }

    /** Find or create the catalog track for a video, so likes/playlists/history work. */
    public function resolve(string $id): ?Track
    {
        $existing = Track::where('source', 'youtube')->where('external_id', $id)->first();
        if ($existing) {
            return $existing;
        }
        $info = $this->info($id);
        if (! $info) {
            return null;
        }

        return DB::transaction(function () use ($info) {
            $artist = Artist::findOrCreateByName($info['artist'] ?: 'Unknown Artist');
            $track = Track::create([
                'source' => 'youtube',
                'external_id' => $info['id'],
                'title' => mb_substr($info['title'] ?: $info['raw_title'] ?: 'YouTube video', 0, 250),
                'duration' => $info['duration'] ?: 0,
                'file_path' => 'youtube:'.$info['id'],
                'file_hash' => sha1('youtube:'.$info['id']),
                'file_size' => 0,
                'format' => 'youtube',
                'mime' => null,
                'cover_url' => $info['thumb'],
                'year' => $info['published'] && ctype_digit($info['published']) ? (int) $info['published'] : null,
                'is_playable' => true,
                'external_meta' => ['title' => $info['raw_title'], 'channel' => $info['channel']],
            ]);
            $track->artists()->sync([$artist->id => ['position' => 0]]);

            return $track;
        });
    }

    /** "Artist - Song (Official Video)" → ['artist' => 'Artist', 'title' => 'Song']. */
    public static function split(string $rawTitle, string $channel): array
    {
        $title = html_entity_decode($rawTitle, ENT_QUOTES | ENT_HTML5);
        $noise = '(official\s+)?(music\s+)?(lyric(s)?\s+)?(video|audio|visuali[sz]er|mv|clip)|lyrics?|official|hd|hq|4k|audio|mv|explicit|visuali[sz]er|video\s+clip|color\s+coded\s+lyrics';
        for ($i = 0; $i < 3; $i++) {
            $title = preg_replace('/\s*[\(\[【]\s*(?:'.$noise.')\s*[\)\]】]/iu', '', $title) ?? $title;
        }
        $title = trim(preg_replace('/\s*\|\s*.*$/u', '', $title) ?? $title);
        $channel = trim(preg_replace(['/\s*-\s*Topic$/iu', '/VEVO$/u', '/\s+Official$/iu'], '', $channel) ?? $channel);

        if (preg_match('/^(.+?)\s+[-–—]\s+(.+)$/u', $title, $m)) {
            return ['artist' => trim($m[1]), 'title' => trim($m[2], " \t\"'“”")];
        }

        return ['artist' => $channel ?: 'Unknown Artist', 'title' => trim($title, " \t\"'“”")];
    }

    public static function isoDuration(string $iso): float
    {
        if (! preg_match('/^P(?:(\d+)D)?T?(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', $iso, $m)) {
            return 0;
        }

        return (int) ($m[1] ?? 0) * 86400 + (int) ($m[2] ?? 0) * 3600 + (int) ($m[3] ?? 0) * 60 + (int) ($m[4] ?? 0);
    }

    private function guard(\Illuminate\Http\Client\Response $res): void
    {
        if ($res->successful()) {
            return;
        }
        $reason = $res->json('error.errors.0.reason') ?? $res->json('error.status') ?? '';
        $message = match (true) {
            str_contains($reason, 'quota') => 'The YouTube quota for today is used up. Search works again tomorrow; playing saved YouTube songs still works.',
            str_contains($reason, 'keyInvalid') || $res->status() === 400 && str_contains((string) $res->body(), 'API key') => 'The YouTube API key is invalid. Check it in Admin → Site settings.',
            str_contains($reason, 'accessNotConfigured') || str_contains($reason, 'SERVICE_DISABLED') => 'YouTube Data API v3 is not enabled for this API key in Google Cloud.',
            $res->status() === 403 => 'YouTube refused the request (check the API key restrictions).',
            default => 'YouTube is not reachable right now. Try again in a moment.',
        };
        throw new YouTubeException($message);
    }
}
