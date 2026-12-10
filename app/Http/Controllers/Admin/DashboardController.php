<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Album;
use App\Models\Artist;
use App\Models\ImportLog;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use App\Services\LibraryScanner;
use App\Services\Tools;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $musicRoot = LibraryScanner::root();
        $mediaRoot = config('aftertone.media_path');

        $dbOk = true;
        try {
            DB::select('select 1');
        } catch (\Throwable) {
            $dbOk = false;
        }

        $listenSeconds = (float) DB::table('listens')->sum('listened_seconds');
        $since = now()->subDays(30);

        return view('admin.dashboard', [
            'counts' => [
                'users' => User::count(),
                'tracks' => Track::visible()->count(),
                'albums' => Album::count(),
                'artists' => Artist::count(),
                'playlists' => Playlist::count(),
                'review' => Track::where('needs_review', true)->count(),
                'alternates' => Track::whereNotNull('duplicate_of_id')->count(),
                'unplayable' => Track::where('is_playable', false)->count(),
                'youtube' => Track::where('source', 'youtube')->count(),
            ],
            'listening' => [
                'hours' => round($listenSeconds / 3600, 1),
                'plays' => DB::table('listens')->where('counted', true)->count(),
                'active30' => DB::table('listens')->where('started_at', '>=', $since)->distinct()->count('user_id'),
                'plays30' => DB::table('listens')->where('counted', true)->where('started_at', '>=', $since)->count(),
            ],
            'topTracks' => Track::withPlayerData()->where('play_count', '>', 0)->orderByDesc('play_count')->limit(8)->get(),
            'storage' => [
                'library' => (int) Track::sum('file_size'),
                'media' => $this->dirSize($mediaRoot),
                'free' => @disk_free_space($musicRoot) ?: null,
                'music_path' => $musicRoot,
                'music_writable' => is_writable($musicRoot),
                'media_writable' => is_writable($mediaRoot) || ! is_dir($mediaRoot),
            ],
            'health' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'database' => $dbOk,
                'getid3' => class_exists(\getID3::class),
                'gd' => function_exists('imagecreatefromstring'),
                'ffprobe' => Tools::ffprobe(),
                'ffmpeg' => Tools::ffmpeg(),
                'debug' => (bool) config('app.debug'),
                'env' => app()->environment(),
                'upload_max' => ini_get('upload_max_filesize'),
                'post_max' => ini_get('post_max_size'),
                'queue_pending' => DB::table('jobs')->count(),
                'queue_failed' => DB::table('failed_jobs')->count(),
                'mail' => config('mail.default'),
                'youtube' => \App\Services\YouTube::enabled() ? (\App\Services\YouTube::key() ? 'search' : 'links') : 'off',
            ],
            'logs' => ImportLog::latest('id')->limit(6)->get(),
        ]);
    }

    private function dirSize(string $dir): int
    {
        if (! is_dir($dir)) {
            return 0;
        }
        $size = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $size += $file->isFile() ? $file->getSize() : 0;
        }

        return $size;
    }
}
