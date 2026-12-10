<?php

namespace App\Support;

use Illuminate\Support\Str;

class Text
{
    /** Normalized key used for matching artist/album names. */
    public static function key(string $value): string
    {
        $original = mb_strtolower(trim($value));
        $value = Str::ascii($original);
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '';
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        // Names without latin characters (e.g. Japanese) keep a stable hash key.
        return $value !== '' ? mb_substr($value, 0, 190) : 'u-'.substr(sha1($original), 0, 20);
    }

    /**
     * Strip every trailing audio extension ("Song.mpeg.flac" -> "Song") and
     * squash punctuation so "we weren't the same" == "we werent the same".
     */
    public static function stemKey(string $filename): string
    {
        $exts = implode('|', array_map('preg_quote', config('aftertone.audio_extensions')));
        $stem = $filename;
        while (preg_match('/\.('.$exts.')$/i', $stem)) {
            $stem = preg_replace('/\.('.$exts.')$/i', '', $stem);
        }

        return preg_replace('/[^a-z0-9]/', '', Str::ascii(mb_strtolower($stem))) ?: sha1($filename);
    }

    /** Human title from a filename: "01 - my_song.mpeg.flac" -> "my song". */
    public static function titleFromFilename(string $filename): string
    {
        $exts = implode('|', array_map('preg_quote', config('aftertone.audio_extensions')));
        $stem = $filename;
        while (preg_match('/\.('.$exts.')$/i', $stem)) {
            $stem = preg_replace('/\.('.$exts.')$/i', '', $stem);
        }
        $stem = str_replace(['_'], ' ', $stem);
        $stem = preg_replace('/^\s*\d{1,3}\s*[-._)]\s*/', '', $stem);

        return trim(preg_replace('/\s+/', ' ', $stem)) ?: 'Untitled';
    }

    /** Safe filename for user uploads. */
    public static function safeFilename(string $original, string $ext): string
    {
        $base = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'file';

        return mb_substr($base, 0, 80).'-'.Str::lower(Str::random(6)).'.'.strtolower($ext);
    }
}
