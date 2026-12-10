<?php

namespace App\Services;

use App\Support\Text;

/**
 * Reads audio metadata with getID3 (pure PHP, works on shared hosting) and
 * falls back to ffprobe when available. Never invents values: anything
 * missing stays null and the scanner flags it for review.
 */
class MetadataReader
{
    public const MIME = [
        'mp3' => 'audio/mpeg',
        'aac' => 'audio/aac',
        'm4a' => 'audio/mp4',
        'mp4' => 'audio/mp4',
        'ogg' => 'audio/ogg',
        'opus' => 'audio/ogg',
        'flac' => 'audio/flac',
        'wav' => 'audio/wav',
        'webm' => 'audio/webm',
        'alac' => 'audio/mp4',
        'wma' => 'audio/x-ms-wma',
        'aiff' => 'audio/aiff',
    ];

    public function read(string $path): array
    {
        $meta = $this->empty();

        if (class_exists(\getID3::class)) {
            try {
                $meta = $this->merge($meta, $this->fromGetId3($path));
            } catch (\Throwable $e) {
                $meta['errors'][] = 'getID3: '.$e->getMessage();
            }
        }

        if ((! $meta['duration'] || ! $meta['format'] || ! $meta['title']) && Tools::ffprobe()) {
            try {
                $meta = $this->merge($meta, $this->fromFfprobe($path));
            } catch (\Throwable $e) {
                $meta['errors'][] = 'ffprobe: '.$e->getMessage();
            }
        }

        if (! $meta['format']) {
            $meta['format'] = $this->formatFromExtension($path);
        }
        $meta['mime'] = self::MIME[$meta['format']] ?? 'application/octet-stream';

        return $meta;
    }

    private function empty(): array
    {
        return [
            'title' => null, 'artists' => [], 'album' => null, 'album_artist' => null,
            'genres' => [], 'year' => null, 'track_number' => null, 'disc_number' => null,
            'duration' => null, 'format' => null, 'mime' => null, 'bitrate' => null,
            'sample_rate' => null, 'picture' => null, 'lyrics' => null, 'errors' => [],
        ];
    }

    /** Fill only the gaps in $base with values from $extra. */
    private function merge(array $base, array $extra): array
    {
        foreach ($extra as $key => $value) {
            if ($key === 'errors') {
                $base['errors'] = array_merge($base['errors'], $value);
            } elseif (empty($base[$key]) && ! empty($value)) {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    private function fromGetId3(string $path): array
    {
        $engine = new \getID3();
        $engine->option_save_attachments = true;
        $info = $engine->analyze($path);
        \getid3_lib::CopyTagsToComments($info);
        $c = $info['comments'] ?? [];

        $out = $this->empty();
        if (! empty($info['error'])) {
            $out['errors'] = array_map('strval', (array) $info['error']);
        }

        $first = function (array $keys) use ($c) {
            foreach ($keys as $k) {
                if (! empty($c[$k])) {
                    $v = is_array($c[$k]) ? reset($c[$k]) : $c[$k];
                    $v = is_string($v) ? trim($v) : $v;
                    if ($v !== '' && $v !== null) {
                        return $v;
                    }
                }
            }

            return null;
        };

        $out['title'] = $this->clean($first(['title']));
        $artists = [];
        foreach ((array) ($c['artist'] ?? []) as $a) {
            $artists = array_merge($artists, $this->splitArtists((string) $a));
        }
        $out['artists'] = array_values(array_unique($artists));
        $out['album'] = $this->clean($first(['album']));
        $out['album_artist'] = $this->clean($first(['band', 'albumartist', 'album_artist', 'album artist']));
        $genres = [];
        foreach ((array) ($c['genre'] ?? []) as $g) {
            foreach (preg_split('/\s*[;\/]\s*/', (string) $g) as $piece) {
                if (trim($piece) !== '') {
                    $genres[] = trim($piece);
                }
            }
        }
        $out['genres'] = array_values(array_unique($genres));
        $out['year'] = $this->year($first(['year', 'date', 'creation_date', 'original_year']));
        $out['track_number'] = $this->number($first(['track_number', 'tracknumber', 'track']));
        $out['disc_number'] = $this->number($first(['part_of_a_set', 'discnumber', 'disc_number', 'disc']));
        $out['duration'] = isset($info['playtime_seconds']) ? (float) $info['playtime_seconds'] : null;
        $out['bitrate'] = isset($info['audio']['bitrate']) ? (int) round($info['audio']['bitrate']) : (isset($info['bitrate']) ? (int) $info['bitrate'] : null);
        $out['sample_rate'] = isset($info['audio']['sample_rate']) ? (int) $info['audio']['sample_rate'] : null;
        $out['format'] = $this->normalizeFormat(
            strtolower((string) ($info['fileformat'] ?? '')),
            strtolower((string) ($info['audio']['dataformat'] ?? '')),
            strtolower((string) ($info['audio']['codec'] ?? ''))
        );

        if (! empty($c['picture'][0]['data'])) {
            $out['picture'] = [
                'data' => $c['picture'][0]['data'],
                'mime' => $c['picture'][0]['image_mime'] ?? 'image/jpeg',
            ];
        }

        $lyrics = $first(['unsynchronised_lyric', 'unsyncedlyrics', 'lyrics', 'lyric']);
        $out['lyrics'] = is_string($lyrics) && trim($lyrics) !== '' ? trim($lyrics) : null;

        return $out;
    }

    private function fromFfprobe(string $path): array
    {
        $bin = Tools::ffprobe();
        $cmd = escapeshellarg($bin).' -v quiet -print_format json -show_format -show_streams '.escapeshellarg($path);
        $json = Tools::run($cmd);
        $data = json_decode((string) $json, true);
        $out = $this->empty();
        if (! is_array($data) || empty($data['format'])) {
            $out['errors'][] = 'ffprobe could not read the file';

            return $out;
        }

        $tags = array_change_key_case($data['format']['tags'] ?? [], CASE_LOWER);
        $audio = null;
        $hasPicture = false;
        foreach ($data['streams'] ?? [] as $stream) {
            if (($stream['codec_type'] ?? '') === 'audio' && ! $audio) {
                $audio = $stream;
                $tags += array_change_key_case($stream['tags'] ?? [], CASE_LOWER);
            }
            if (($stream['disposition']['attached_pic'] ?? 0) === 1) {
                $hasPicture = true;
            }
        }

        $out['title'] = $this->clean($tags['title'] ?? null);
        $out['artists'] = isset($tags['artist']) ? $this->splitArtists($tags['artist']) : [];
        $out['album'] = $this->clean($tags['album'] ?? null);
        $out['album_artist'] = $this->clean($tags['album_artist'] ?? $tags['albumartist'] ?? null);
        $out['genres'] = isset($tags['genre']) ? array_values(array_filter(array_map('trim', preg_split('/[;\/]/', $tags['genre'])))) : [];
        $out['year'] = $this->year($tags['date'] ?? $tags['year'] ?? null);
        $out['track_number'] = $this->number($tags['track'] ?? $tags['tracknumber'] ?? null);
        $out['disc_number'] = $this->number($tags['disc'] ?? $tags['discnumber'] ?? null);
        $out['duration'] = isset($data['format']['duration']) ? (float) $data['format']['duration'] : null;
        $out['bitrate'] = isset($data['format']['bit_rate']) ? (int) $data['format']['bit_rate'] : null;
        $out['sample_rate'] = isset($audio['sample_rate']) ? (int) $audio['sample_rate'] : null;
        $formatName = strtolower((string) ($data['format']['format_name'] ?? ''));
        $codec = strtolower((string) ($audio['codec_name'] ?? ''));
        $out['format'] = $this->normalizeFormat(explode(',', $formatName)[0], $codec, $codec);
        $lyrics = $tags['lyrics'] ?? $tags['unsyncedlyrics'] ?? null;
        $out['lyrics'] = is_string($lyrics) && trim($lyrics) !== '' ? trim($lyrics) : null;

        if ($hasPicture && Tools::ffmpeg()) {
            $tmp = tempnam(sys_get_temp_dir(), 'aft').'.jpg';
            Tools::run(escapeshellarg(Tools::ffmpeg()).' -v quiet -y -i '.escapeshellarg($path).' -an -frames:v 1 '.escapeshellarg($tmp));
            if (is_file($tmp) && filesize($tmp) > 0) {
                $out['picture'] = ['data' => file_get_contents($tmp), 'mime' => 'image/jpeg'];
            }
            @unlink($tmp);
        }

        return $out;
    }

    private function normalizeFormat(string $container, string $dataformat, string $codec): ?string
    {
        $all = $container.' '.$dataformat.' '.$codec;

        return match (true) {
            str_contains($all, 'alac') => 'alac',
            $container === 'mp3' || $dataformat === 'mp3' || $codec === 'mp3' => 'mp3',
            $container === 'flac' || $dataformat === 'flac' => 'flac',
            str_contains($all, 'opus') => 'opus',
            str_contains($all, 'vorbis') || $container === 'ogg' => 'ogg',
            in_array($container, ['mp4', 'quicktime', 'mov', 'm4a'], true) => 'm4a',
            $container === 'aac' || $dataformat === 'aac' => 'aac',
            $container === 'riff' || $container === 'wav' || str_contains($all, 'pcm') || $dataformat === 'wav' => 'wav',
            in_array($container, ['matroska', 'webm'], true) => 'webm',
            $container === 'asf' || str_contains($all, 'wma') => 'wma',
            str_contains($container, 'aif') => 'aiff',
            default => null,
        };
    }

    private function formatFromExtension(string $path): ?string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'mp3', 'mpeg', 'mpga' => 'mp3',
            'm4a', 'mp4' => 'm4a',
            'oga' => 'ogg',
            'aif' => 'aiff',
            '' => null,
            default => $ext,
        };
    }

    private function splitArtists(string $value): array
    {
        $parts = preg_split('/\s*(?:;|\x00)\s*/u', $value) ?: [];

        return array_values(array_filter(array_map(fn ($p) => $this->clean($p), $parts)));
    }

    private function clean(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, 250);
    }

    private function year(mixed $value): ?int
    {
        if (preg_match('/(1[89]\d{2}|20\d{2})/', (string) $value, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function number(mixed $value): ?int
    {
        if (preg_match('/^\s*(\d{1,4})/', (string) $value, $m)) {
            $n = (int) $m[1];

            return $n > 0 ? $n : null;
        }

        return null;
    }

    public static function titleFallback(string $path): string
    {
        return Text::titleFromFilename(basename($path));
    }
}
