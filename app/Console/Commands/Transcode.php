<?php

namespace App\Console\Commands;

use App\Models\Track;
use App\Services\LibraryScanner;
use App\Services\Tools;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Optional conversion workflow. Creates browser-friendly MP3 copies in
 * <music>/_converted without touching the originals, then makes the copy the
 * visible version and hides the original.
 */
class Transcode extends Command
{
    protected $signature = 'aftertone:transcode
        {--lossless : Also convert FLAC/WAV to MP3 320k to save bandwidth}
        {--dry-run : Only list what would be converted}';

    protected $description = 'Convert unplayable (or lossless) tracks to MP3 copies using ffmpeg';

    public function handle(LibraryScanner $scanner): int
    {
        $ffmpeg = Tools::ffmpeg();
        if (! $ffmpeg) {
            $this->error('ffmpeg was not found. Install it or set AFTERTONE_FFMPEG in .env.');

            return self::FAILURE;
        }

        $query = Track::query()->where('source', 'local')->whereNull('duplicate_of_id');
        $query->where(function ($q) {
            $q->where('is_playable', false);
            if ($this->option('lossless')) {
                $q->orWhereIn('format', ['flac', 'wav']);
            }
        });
        $tracks = $query->get()->filter(fn (Track $t) => is_file($t->absolutePath()));

        if ($tracks->isEmpty()) {
            $this->info('Nothing to convert.');

            return self::SUCCESS;
        }

        $root = LibraryScanner::root();
        $outDir = $root.DIRECTORY_SEPARATOR.'_converted';
        if (! is_dir($outDir)) {
            mkdir($outDir, 0755, true);
        }

        $log = $scanner->beginLog('transcode', null);
        foreach ($tracks as $track) {
            $target = $outDir.DIRECTORY_SEPARATOR.'track-'.$track->id.'.mp3';
            $this->line("→ {$track->title} ({$track->format})");
            if ($this->option('dry-run')) {
                continue;
            }
            $cmd = escapeshellarg($ffmpeg).' -v error -y -i '.escapeshellarg($track->absolutePath())
                .' -map 0:a:0 -c:a libmp3lame -b:a 320k -map_metadata 0 -id3v2_version 3 '.escapeshellarg($target);
            Tools::run($cmd);
            if (! is_file($target) || filesize($target) < 1024) {
                $this->error('   conversion failed');

                continue;
            }

            $copy = $scanner->importFile($target, $root);
            if (! $copy) {
                continue;
            }
            DB::transaction(function () use ($track, $copy) {
                // The copy inherits the curated metadata of the original.
                $copy->forceFill([
                    'title' => $track->title,
                    'album_id' => $track->album_id,
                    'track_number' => $track->track_number,
                    'disc_number' => $track->disc_number,
                    'year' => $track->year,
                    'is_hidden' => $track->is_hidden,
                    'duplicate_of_id' => null,
                    'needs_review' => false,
                    'review_notes' => 'Browser-friendly copy of track #'.$track->id,
                    'play_count' => $track->play_count,
                ])->save();
                $copy->artists()->sync($track->artists->mapWithKeys(fn ($a) => [$a->id => ['position' => $a->pivot->position]])->all());
                $copy->genres()->sync($track->genres->pluck('id')->all());
                if ($track->lyric && ! $copy->lyric) {
                    $copy->lyric()->create($track->lyric->only(['type', 'content', 'source']));
                }
                // (ids are read first: MySQL cannot update a table it selects from)
                $inPlaylists = DB::table('playlist_track')->where('track_id', $copy->id)->pluck('playlist_id')->all();
                DB::table('playlist_track')->where('track_id', $track->id)->whereNotIn('playlist_id', $inPlaylists)->update(['track_id' => $copy->id]);
                $likedBy = DB::table('liked_tracks')->where('track_id', $copy->id)->pluck('user_id')->all();
                DB::table('liked_tracks')->where('track_id', $track->id)->whereNotIn('user_id', $likedBy)->update(['track_id' => $copy->id]);
                Track::where('duplicate_of_id', $track->id)->update(['duplicate_of_id' => $copy->id]);
                $track->forceFill(['duplicate_of_id' => $copy->id, 'is_hidden' => true, 'needs_review' => false])->save();
            });
            $this->info('   done');
        }
        $scanner->finish('completed');

        return self::SUCCESS;
    }
}
