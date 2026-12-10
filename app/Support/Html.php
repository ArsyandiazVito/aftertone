<?php

namespace App\Support;

use App\Models\Track;

class Html
{
    public static function icon(string $name, string $class = ''): string
    {
        $name = preg_replace('/[^a-z0-9\-]/', '', $name);
        $class = e(trim('ico '.$class));

        return '<svg class="'.$class.'" aria-hidden="true" focusable="false"><use href="#i-'.$name.'"/></svg>';
    }

    public static function duration(float|int|null $seconds): string
    {
        return Track::formatDuration($seconds);
    }

    /** "1 hr 12 min" style totals. */
    public static function longDuration(float|int|null $seconds): string
    {
        $seconds = (int) round((float) $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        if ($h > 0) {
            return $h.' hr '.$m.' min';
        }
        if ($m > 0) {
            return $m.' min '.($seconds % 60).' sec';
        }

        return $seconds.' sec';
    }

    public static function bytes(int|float|null $bytes): string
    {
        $bytes = (float) $bytes;
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, $i > 1 ? 1 : 0).' '.$units[$i];
    }

    /** Deterministic hue for generated artwork. */
    public static function hue(string|int $seed): int
    {
        return hexdec(substr(md5((string) $seed), 0, 4)) % 360;
    }

    public static function initials(string $text): string
    {
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $out = '';
        foreach (array_slice($words, 0, 2) as $w) {
            $out .= mb_substr($w, 0, 1);
        }

        return mb_strtoupper($out ?: '♪');
    }

    public static function json(mixed $data): string
    {
        return json_encode($data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function plural(int $n, string $word): string
    {
        return number_format($n).' '.($n === 1 ? $word : $word.'s');
    }
}
