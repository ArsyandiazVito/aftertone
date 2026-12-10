<?php

namespace App\Http\Controllers;

use App\Models\Track;
use App\Services\ArtworkStore;
use App\Support\ByteRange;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaController extends Controller
{
    /**
     * Streams audio for signed-in listeners. BinaryFileResponse implements
     * HTTP Range requests, so browsers receive 206 Partial Content and the
     * file is never read into PHP memory.
     */
    public function stream(Request $request, Track $track)
    {
        abort_if($track->is_hidden && ! auth()->user()->isAdmin(), 404);
        abort_if($track->source !== 'local', 404); // YouTube tracks play in the official embedded player

        $path = $track->absolutePath();
        $root = realpath(config('aftertone.music_path'));
        $real = realpath($path);
        abort_unless($real && $root && str_starts_with($real, $root.DIRECTORY_SEPARATOR) && is_file($real), 404, 'Audio file missing');

        $mime = $track->mime ?: 'application/octet-stream';
        $size = (int) filesize($real);
        $range = $request->headers->get('Range');

        if (! $range) {
            // No auto-ETag: hashing a 50 MB FLAC on every request would be wasteful.
            return new BinaryFileResponse($real, 200, [
                'Content-Type' => $mime,
                'Cache-Control' => 'private, max-age=86400',
                'Accept-Ranges' => 'bytes',
            ], false, null, false, true);
        }

        $chunk = max(256, (int) config('aftertone.stream_chunk_kb', 2048)) * 1024;
        $parsed = ByteRange::parse($range, $size, $chunk);
        if (! $parsed) {
            return response('', 416, ['Content-Range' => "bytes */{$size}", 'Accept-Ranges' => 'bytes']);
        }
        [$start, $end] = $parsed;
        $length = $end - $start + 1;

        return response()->stream(function () use ($real, $start, $length) {
            $fh = fopen($real, 'rb');
            if (! $fh) {
                return;
            }
            fseek($fh, $start);
            $left = $length;
            while ($left > 0 && ! feof($fh)) {
                $buffer = fread($fh, min(65536, $left));
                if ($buffer === false || $buffer === '') {
                    break;
                }
                echo $buffer;
                $left -= strlen($buffer);
                flush();
                if (connection_aborted()) {
                    break;
                }
            }
            fclose($fh);
        }, 206, [
            'Content-Type' => $mime,
            'Content-Length' => (string) $length,
            'Content-Range' => "bytes {$start}-{$end}/{$size}",
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, max-age=86400',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** Artwork, avatars, playlist covers and uploaded videos from private storage. */
    public function show(string $type, string $file)
    {
        abort_unless(in_array($type, ArtworkStore::TYPES, true), 404);
        abort_unless(preg_match('/^[A-Za-z0-9_\-]+\.(jpg|jpeg|png|webp|gif|mp4|webm)$/', $file), 404);

        $path = ArtworkStore::path($type, $file);
        abort_unless(is_file($path), 404);

        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            default => 'image/jpeg',
        };

        return new BinaryFileResponse($path, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=2592000, immutable',
        ], false, null, false, true);
    }
}
