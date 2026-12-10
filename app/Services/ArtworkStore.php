<?php

namespace App\Services;

/**
 * Stores artwork in storage/app/media/<type>, de-duplicated by content hash,
 * downscaled with GD when available, and extracts an accent colour.
 */
class ArtworkStore
{
    public const TYPES = ['artwork', 'avatars', 'playlists', 'videos'];

    public static function dir(string $type): string
    {
        $dir = rtrim(config('aftertone.media_path'), '/\\').DIRECTORY_SEPARATOR.$type;
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    public static function path(string $type, string $file): string
    {
        return self::dir($type).DIRECTORY_SEPARATOR.$file;
    }

    /** Save raw image bytes. Returns the stored filename or null if not an image. */
    public function storeBytes(string $bytes, string $type = 'artwork', int $max = 1000): ?string
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            return null;
        }

        $name = sha1($bytes);

        if (function_exists('imagecreatefromstring')) {
            $file = $name.'.jpg';
            $target = self::path($type, $file);
            if (is_file($target)) {
                return $file;
            }
            $src = @imagecreatefromstring($bytes);
            if ($src) {
                [$w, $h] = [imagesx($src), imagesy($src)];
                $scale = min(1, $max / max($w, $h));
                $nw = max(1, (int) round($w * $scale));
                $nh = max(1, (int) round($h * $scale));
                $dst = imagecreatetruecolor($nw, $nh);
                imagefill($dst, 0, 0, imagecolorallocate($dst, 9, 9, 15));
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
                imagejpeg($dst, $target, 86);
                imagedestroy($src);
                imagedestroy($dst);

                return $file;
            }
        }

        // No GD: store the original bytes with a safe extension.
        $ext = match ($info[2]) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            IMAGETYPE_GIF => 'gif',
            default => 'jpg',
        };
        $file = $name.'.'.$ext;
        $target = self::path($type, $file);
        if (! is_file($target)) {
            file_put_contents($target, $bytes);
        }

        return $file;
    }

    public function storeFile(string $path, string $type = 'artwork', int $max = 1000): ?string
    {
        if (! is_file($path) || filesize($path) > 25 * 1024 * 1024) {
            return null;
        }

        return $this->storeBytes((string) file_get_contents($path), $type, $max);
    }

    /**
     * Pick a vivid colour that reads well on the obsidian background.
     * Returns #RRGGBB or null without GD.
     */
    public function accentColor(string $type, string $file): ?string
    {
        $path = self::path($type, $file);
        if (! function_exists('imagecreatefromstring') || ! is_file($path)) {
            return null;
        }
        $img = @imagecreatefromstring((string) file_get_contents($path));
        if (! $img) {
            return null;
        }
        $size = 32;
        $small = imagecreatetruecolor($size, $size);
        imagecopyresampled($small, $img, 0, 0, 0, 0, $size, $size, imagesx($img), imagesy($img));
        imagedestroy($img);

        $buckets = [];
        for ($x = 0; $x < $size; $x++) {
            for ($y = 0; $y < $size; $y++) {
                $rgb = imagecolorat($small, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                [$h, $s, $l] = self::rgbToHsl($r, $g, $b);
                if ($l < 0.08 || $l > 0.95) {
                    continue;
                }
                $weight = 0.15 + $s * (1 - abs($l - 0.5) * 1.4);
                $key = (int) floor($h * 18);
                $buckets[$key]['w'] = ($buckets[$key]['w'] ?? 0) + $weight;
                $buckets[$key]['h'] = ($buckets[$key]['h'] ?? 0) + $h * $weight;
                $buckets[$key]['s'] = ($buckets[$key]['s'] ?? 0) + $s * $weight;
            }
        }
        imagedestroy($small);
        if (! $buckets) {
            return null;
        }
        uasort($buckets, fn ($a, $b) => $b['w'] <=> $a['w']);
        $top = reset($buckets);
        $h = $top['h'] / $top['w'];
        $s = max(0.45, min(0.85, $top['s'] / $top['w'] + 0.25));
        [$r, $g, $b] = self::hslToRgb($h, $s, 0.62);

        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }

    public static function rgbToHsl(int $r, int $g, int $b): array
    {
        $r /= 255;
        $g /= 255;
        $b /= 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min) {
            return [0.0, 0.0, $l];
        }
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h / 6, $s, $l];
    }

    public static function hslToRgb(float $h, float $s, float $l): array
    {
        $hue = function ($p, $q, $t) {
            if ($t < 0) {
                $t += 1;
            }
            if ($t > 1) {
                $t -= 1;
            }
            if ($t < 1 / 6) {
                return $p + ($q - $p) * 6 * $t;
            }
            if ($t < 1 / 2) {
                return $q;
            }
            if ($t < 2 / 3) {
                return $p + ($q - $p) * (2 / 3 - $t) * 6;
            }

            return $p;
        };
        $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
        $p = 2 * $l - $q;

        return [
            (int) round($hue($p, $q, $h + 1 / 3) * 255),
            (int) round($hue($p, $q, $h) * 255),
            (int) round($hue($p, $q, $h - 1 / 3) * 255),
        ];
    }
}
