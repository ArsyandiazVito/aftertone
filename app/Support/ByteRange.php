<?php

namespace App\Support;

/**
 * Parses a single HTTP Range header ("bytes=a-b", "bytes=a-", "bytes=-n").
 * Open-ended or very large ranges are capped to $chunk bytes: browsers then
 * request the next part on their own. Short responses keep a single-threaded
 * server (php -S behind a tunnel) responsive while several people stream.
 */
class ByteRange
{
    /** @return array{0:int,1:int}|null [start, end] inclusive, or null when unsatisfiable */
    public static function parse(?string $header, int $size, int $chunk): ?array
    {
        if ($size <= 0 || ! $header || ! preg_match('/^bytes=\s*(\d*)\s*-\s*(\d*)\s*(?:,.*)?$/i', trim($header), $m)) {
            return null;
        }
        [$from, $to] = [$m[1], $m[2]];
        if ($from === '' && $to === '') {
            return null;
        }
        if ($from === '') {
            // Suffix range: the last N bytes.
            $length = min((int) $to, $size);
            if ($length <= 0) {
                return null;
            }
            $start = $size - $length;
            $end = $size - 1;
        } else {
            $start = (int) $from;
            $end = $to === '' ? $size - 1 : min((int) $to, $size - 1);
        }
        if ($start >= $size || $end < $start) {
            return null;
        }
        if ($chunk > 0) {
            $end = min($end, $start + $chunk - 1);
        }

        return [$start, $end];
    }
}
