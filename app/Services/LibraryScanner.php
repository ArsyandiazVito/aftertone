<?php

namespace App\Services;

use App\Models\Album;
use App\Models\Artist;
use App\Models\Genre;
use App\Models\ImportLog;
use App\Models\Lyric;
use App\Models\Track;
use App\Support\Text;
use Illuminate\Support\Facades\DB;

/**
 * Scans the music folder and imports tracks. Safe to run repeatedly:
 * files are identified by SHA-1 so re-scans never create duplicates, and
 * original files are only ever read, never modified, moved or renamed.
 */
class LibraryScanner
{
    private ImportLog $log;

    private array $messages = [];

    private array $seenPaths = [];

    private bool $refresh = false;

    /** True while importing a folder that prepareDirectory() has looked at. */
    private bool $prepared = false;

    private array $metaCache = [];

    private array $hashCache = [];

    /** Real paths whose title tag is a copy of another file's — use the filename. */
    private array $filenameTitles = [];

    public function __construct(
        private MetadataReader $reader,
        private ArtworkStore $artwork,
    ) {}

    public static function root(): string
    {
        $root = config('aftertone.music_path');
        if (! is_dir($root)) {
            @mkdir($root, 0755, true);
        }

        return rtrim(realpath($root) ?: $root, '/\\');
    }

    /** Sub-folders (relative) for the admin folder picker. */
    public static function folders(int $depth = 3): array
    {
        $root = self::root();
        $out = [''];
        if (! is_dir($root)) {
            return $out;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        $it->setMaxDepth($depth - 1);
        foreach ($it as $item) {
            if ($item->isDir()) {
                $out[] = ltrim(str_replace('\\', '/', substr($item->getPathname(), strlen($root))), '/');
            }
        }
        sort($out);

        return $out;
    }

    /** Resolve a user-supplied sub-folder safely inside the music root. */
    public static function resolveFolder(?string $relative): ?string
    {
        $root = self::root();
        $relative = trim((string) $relative, "/\\ \t");
        if ($relative === '') {
            return $root;
        }
        $real = realpath($root.DIRECTORY_SEPARATOR.$relative);
        if (! $real || ! is_dir($real) || ! str_starts_with($real.DIRECTORY_SEPARATOR, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $real;
    }

    public function scan(?string $folder = null, string $source = 'scan', ?int $userId = null, ?ImportLog $log = null, bool $refresh = false): ImportLog
    {
        @set_time_limit(0);
        $root = self::root();
        $target = self::resolveFolder($folder);
        $this->refresh = $refresh;

        $this->log = $log ?? ImportLog::create([
            'user_id' => $userId,
            'source' => $source,
            'status' => 'running',
            'started_at' => now(),
        ]);
        $this->log->forceFill(['status' => 'running', 'started_at' => $this->log->started_at ?? now()])->save();

        if (! $target) {
            $this->note('error', 'Folder is outside the music library or does not exist.');

            return $this->finish('failed');
        }
        if ($refresh) {
            $this->note('info', 'Refresh mode: tags of already-imported songs are re-read. Tracks locked by a manual edit are left alone.');
        }

        try {
            $byDir = [];
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($target, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $ext = strtolower($file->getExtension());
                if (in_array($ext, config('aftertone.audio_extensions'), true)) {
                    $byDir[$file->getPath()][] = $file->getPathname();
                }
            }

            foreach ($byDir as $dir => $files) {
                $folderImage = $this->findFolderImage($dir);
                usort($files, fn ($a, $b) => $this->preferenceRank($a) <=> $this->preferenceRank($b) ?: strnatcasecmp($a, $b));
                $this->prepareDirectory($files);
                foreach ($files as $path) {
                    $this->importFile($path, $root, $folderImage);
                }
                $this->resetDirectory();
            }

            if ($target === $root) {
                $this->markMissing();
            }
            $status = $this->log->failed > 0 ? 'completed_with_errors' : 'completed';

            return $this->finish($status);
        } catch (\Throwable $e) {
            report($e);
            $this->note('error', 'Scan aborted: '.$e->getMessage());

            return $this->finish('failed');
        }
    }

    /**
     * Look at a whole folder before importing it. Files whose tags were
     * copy-pasted from another song (several *different* files carrying the
     * exact same title tag) get their title from the filename instead, which
     * is what the person actually named them. Alternate formats of one song
     * ("Song.mp3" + "Song.flac") share a filename stem and are not affected.
     */
    private function prepareDirectory(array $files): void
    {
        $this->resetDirectory();
        $this->prepared = true;

        $needsWork = $this->refresh;
        foreach ($files as $path) {
            $real = realpath($path);
            if (! $real) {
                continue;
            }
            $hash = $this->hashCache[$real] = sha1_file($real);
            if (! $needsWork && $hash && ! Track::where('file_hash', $hash)->exists()) {
                $needsWork = true;
            }
        }
        if (! $needsWork) {
            return; // nothing new here — skip reading tags entirely
        }

        $groups = [];
        foreach ($files as $path) {
            $real = realpath($path);
            if (! $real) {
                continue;
            }
            $title = $this->meta($real)['title'] ?? null;
            if ($title) {
                $groups[Text::key($title)][Text::stemKey(basename($real))][] = $real;
            }
        }
        foreach ($groups as $stems) {
            if (count($stems) < 2) {
                continue;
            }
            foreach ($stems as $paths) {
                foreach ($paths as $real) {
                    $this->filenameTitles[$real] = true;
                }
            }
        }
    }

    private function resetDirectory(): void
    {
        $this->prepared = false;
        $this->metaCache = [];
        $this->hashCache = [];
        $this->filenameTitles = [];
    }

    private function meta(string $real): array
    {
        return $this->metaCache[$real] ??= $this->reader->read($real);
    }

    private static function variantKey(string $relative, string $real): string
    {
        return sha1(strtolower(str_replace('\\', '/', dirname($relative))).'|'.Text::stemKey(basename($real)));
    }

    /**
     * Work out title / artists / album from tags, falling back to the
     * filename and folder name. Returns the review notes it raised.
     */
    private function describe(array $meta, string $real, string $relative, string $root): array
    {
        $review = [];

        $title = $meta['title'];
        $useFilename = isset($this->filenameTitles[$real]);
        if ($title && ! $useFilename && ! $this->prepared) {
            // Single-file import (upload): compare with what is already in the same folder.
            $dir = strtolower(str_replace('\\', '/', dirname($relative)));
            $variant = self::variantKey($relative, $real);
            $useFilename = Track::where('source', 'local')->where('title', $title)->where('variant_key', '!=', $variant)
                ->pluck('file_path')
                ->contains(fn ($p) => strtolower(dirname($p)) === $dir);
        }
        if ($title && $useFilename) {
            $fromName = Text::titleFromFilename(basename($real));
            if (Text::key($fromName) !== Text::key($title)) {
                $review[] = "Title taken from the filename — the title tag \"{$title}\" is shared by several different files in this folder";
                $title = $fromName;
            }
        }
        if (! $title) {
            $title = Text::titleFromFilename(basename($real));
            $review[] = 'Title inferred from filename';
        }

        $artistNames = $meta['artists'];
        if (! $artistNames) {
            $artistNames = [$meta['album_artist'] ?: 'Unknown Artist'];
            $review[] = 'Artist missing';
        }
        $albumTitle = $meta['album'];
        if (! $albumTitle) {
            $folderName = basename(dirname($real));
            $albumTitle = dirname($real) === $root ? 'Singles' : trim(str_replace('_', ' ', $folderName));
            $review[] = 'Album inferred from folder name';
        }
        $format = $meta['format'];
        $playable = $format && in_array($format, config('aftertone.playable_formats'), true);
        if (! $playable) {
            $review[] = 'Format "'.($format ?: 'unknown').'" is not playable in browsers — convert it with `php artisan aftertone:transcode`';
        }
        if (! $meta['duration']) {
            $review[] = 'Duration could not be read';
        }

        return compact('title', 'artistNames', 'albumTitle', 'format', 'playable', 'review');
    }

    /** Import a single file (used by uploads too). */
    public function importFile(string $path, ?string $root = null, ?string $folderImage = null): ?Track
    {
        $root ??= self::root();
        $real = realpath($path);
        if (! $real || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
            $this->note('error', basename($path).': outside the music library, skipped.');
            $this->bump('failed');

            return null;
        }
        $relative = ltrim(str_replace('\\', '/', substr($real, strlen($root))), '/');
        $this->seenPaths[$relative] = true;
        $folderImage ??= $this->findFolderImage(dirname($real));

        try {
            $hash = $this->hashCache[$real] ?? sha1_file($real);
            $size = filesize($real) ?: 0;

            // 1. Same audio file as before (identified by content hash).
            $existing = Track::where('file_hash', $hash)->first();
            if ($existing) {
                $changed = false;
                if ($existing->file_path !== $relative && ! is_file($existing->absolutePath())) {
                    $existing->update(['file_path' => $relative, 'is_playable' => in_array($existing->format, config('aftertone.playable_formats'), true)]);
                    $this->note('info', "{$relative}: file moved, path updated.");
                    $changed = true;
                }
                if ($this->refresh && $existing->file_path === $relative && ! $existing->duplicate_of_id) {
                    if ($existing->metadata_locked) {
                        $this->note('info', "{$relative}: edited by hand in Admin (locked) — tags not re-read.");
                    } else {
                        $changed = $this->refreshTrack($existing, $real, $relative, $root, $folderImage) || $changed;
                    }
                }
                $this->bump($changed ? 'updated' : 'skipped');

                return $existing;
            }

            // 2. Same path, different content: the file was re-saved (e.g. tags fixed
            //    in Mp3tag). Update the existing track so likes/playlists/history stay.
            $atPath = Track::where('source', 'local')->where('file_path', $relative)->first();
            if ($atPath) {
                $meta = $this->meta($real);
                $atPath->forceFill([
                    'file_hash' => $hash,
                    'file_size' => $size,
                    'format' => $meta['format'] ?: $atPath->format,
                    'mime' => $meta['mime'] ?: $atPath->mime,
                    'bitrate' => $meta['bitrate'] ?: $atPath->bitrate,
                    'sample_rate' => $meta['sample_rate'] ?: $atPath->sample_rate,
                    'duration' => $meta['duration'] ?: $atPath->duration,
                    'is_playable' => $meta['format'] && in_array($meta['format'], config('aftertone.playable_formats'), true),
                ])->save();
                $this->note('info', "{$relative}: file changed on disk — existing track updated in place (likes, playlists and history kept).");
                if (! $atPath->metadata_locked && ! $atPath->duplicate_of_id) {
                    $this->refreshTrack($atPath, $real, $relative, $root, $folderImage);
                } elseif ($atPath->metadata_locked) {
                    $this->note('info', "{$relative}: edited by hand in Admin (locked) — title/artist/album kept.");
                }
                $this->bump('updated');

                return $atPath;
            }

            // 3. New file.
            $meta = $this->meta($real);
            ['title' => $title, 'artistNames' => $artistNames, 'albumTitle' => $albumTitle, 'format' => $format, 'playable' => $playable, 'review' => $review]
                = $this->describe($meta, $real, $relative, $root);
            foreach ($meta['errors'] as $err) {
                $this->note('warning', "{$relative}: {$err}");
            }

            $track = DB::transaction(function () use ($real, $relative, $hash, $size, $meta, $title, $artistNames, $albumTitle, $format, $playable, $folderImage, &$review) {
                $artists = array_map(fn ($n) => Artist::findOrCreateByName($n), $artistNames);
                $albumArtist = $meta['album_artist'] ? Artist::findOrCreateByName($meta['album_artist']) : $artists[0];
                $album = Album::findOrCreateFor($albumArtist, $albumTitle);
                if ($meta['year'] && ! $album->year) {
                    $album->year = $meta['year'];
                }

                // Artwork: embedded picture first, then a cover image in the folder.
                $embedded = $meta['picture'] ? $this->artwork->storeBytes($meta['picture']['data']) : null;
                $folderArt = $folderImage ? $this->artwork->storeFile($folderImage) : null;
                $trackArtwork = null;
                if (! $album->cover_path && ($embedded || $folderArt)) {
                    $album->cover_path = $embedded ?: $folderArt;
                    $album->accent_color = $this->artwork->accentColor('artwork', $album->cover_path);
                } elseif ($embedded && $embedded !== $album->cover_path) {
                    $trackArtwork = $embedded;
                }
                if (! $album->cover_path) {
                    $review[] = 'No artwork found';
                }
                $album->save();

                $variantKey = self::variantKey($relative, $real);
                $primary = Track::where('variant_key', $variantKey)->whereNull('duplicate_of_id')->get()
                    ->first(fn (Track $t) => ! $meta['duration'] || ! $t->duration || abs($t->duration - $meta['duration']) <= 2.5);

                $possibleDupe = null;
                if (! $primary && $meta['duration']) {
                    $possibleDupe = Track::where('source', 'local')->where('title', $title)
                        ->whereNull('duplicate_of_id')
                        ->whereHas('artists', fn ($q) => $q->where('artists.id', $artists[0]->id))
                        ->get()
                        ->first(fn (Track $t) => abs($t->duration - $meta['duration']) <= 1.5);
                    if ($possibleDupe) {
                        $review[] = "Possible duplicate of track #{$possibleDupe->id}";
                    }
                }

                $track = Track::create([
                    'album_id' => $album->id,
                    'title' => mb_substr($title, 0, 250),
                    'track_number' => $meta['track_number'],
                    'disc_number' => $meta['disc_number'] ?: 1,
                    'year' => $meta['year'],
                    'duration' => $meta['duration'] ?: 0,
                    'file_path' => $relative,
                    'file_hash' => $hash,
                    'file_size' => $size,
                    'format' => $format,
                    'mime' => $meta['mime'],
                    'bitrate' => $meta['bitrate'],
                    'sample_rate' => $meta['sample_rate'],
                    'artwork_path' => $trackArtwork,
                    'variant_key' => $variantKey,
                    'duplicate_of_id' => $primary?->id,
                    'is_hidden' => (bool) $primary,
                    'is_playable' => $playable,
                    'needs_review' => (bool) $review && ! $primary,
                    'review_notes' => $review ? implode("\n", array_unique($review)) : null,
                ]);

                $sync = [];
                foreach ($artists as $i => $artist) {
                    $sync[$artist->id] = ['position' => $i];
                }
                $track->artists()->sync($sync);

                $genreIds = array_filter(array_map(fn ($g) => Genre::findOrCreateByName($g)?->id, $meta['genres']));
                $track->genres()->sync($genreIds);

                $lyrics = $this->sidecarLyrics($real) ?? ($meta['lyrics'] ? ['content' => $meta['lyrics'], 'source' => 'embedded'] : null);
                if ($lyrics) {
                    Lyric::create([
                        'track_id' => $track->id,
                        'type' => Lyric::detectType($lyrics['content']),
                        'content' => $lyrics['content'],
                        'source' => $lyrics['source'],
                    ]);
                }

                if ($primary) {
                    $this->note('info', "{$relative}: alternate version ({$format}) of \"{$primary->title}\" — kept hidden, original file untouched.");
                }

                return $track;
            });

            $this->bump($track->duplicate_of_id ? 'duplicates' : 'added');
            if (! $track->duplicate_of_id) {
                $this->note('success', "{$relative}: imported \"{$track->title}\".");
            }

            return $track;
        } catch (\Throwable $e) {
            report($e);
            $this->note('error', "{$relative}: ".$e->getMessage());
            $this->bump('failed');

            return null;
        }
    }

    /**
     * Re-read tags into an existing track. The row (and so its likes,
     * playlist entries, play counts and history) is kept; only the catalog
     * fields change. Returns true when anything actually changed.
     */
    private function refreshTrack(Track $track, string $real, string $relative, string $root, ?string $folderImage): bool
    {
        $meta = $this->meta($real);
        $d = $this->describe($meta, $real, $relative, $root);
        foreach ($meta['errors'] as $err) {
            $this->note('warning', "{$relative}: {$err}");
        }
        $oldTitle = $track->title;
        $oldAlbumId = $track->album_id;

        $changed = DB::transaction(function () use ($track, $meta, $d, $real, $folderImage) {
            $review = $d['review'];
            $artists = array_map(fn ($n) => Artist::findOrCreateByName($n), $d['artistNames']);
            $albumArtist = $meta['album_artist'] ? Artist::findOrCreateByName($meta['album_artist']) : $artists[0];
            $album = Album::findOrCreateFor($albumArtist, $d['albumTitle']);
            if ($meta['year'] && ! $album->year) {
                $album->year = $meta['year'];
            }
            $embedded = $meta['picture'] ? $this->artwork->storeBytes($meta['picture']['data']) : null;
            if (! $album->cover_path) {
                $cover = $embedded ?: ($folderImage ? $this->artwork->storeFile($folderImage) : null)
                    ?: $track->album?->cover_path;
                if ($cover) {
                    $album->cover_path = $cover;
                    $album->accent_color = $this->artwork->accentColor('artwork', $cover);
                }
            }
            if (! $album->cover_path && ! $track->artwork_path) {
                $review[] = 'No artwork found';
            }
            $album->save();

            $track->fill([
                'album_id' => $album->id,
                'title' => mb_substr($d['title'], 0, 250),
                'track_number' => $meta['track_number'],
                'disc_number' => $meta['disc_number'] ?: 1,
                'year' => $meta['year'],
                'is_playable' => $d['playable'],
            ]);
            if ($meta['duration']) {
                $track->duration = $meta['duration'];
            }
            if ($embedded) {
                $track->artwork_path = $embedded !== $album->cover_path ? $embedded : null;
            }
            $changed = $track->isDirty(['album_id', 'title', 'track_number', 'disc_number', 'year', 'artwork_path']);
            $track->needs_review = (bool) $review;
            $track->review_notes = $review ? implode("\n", array_unique($review)) : null;
            $track->save();

            $sync = [];
            foreach ($artists as $i => $artist) {
                $sync[$artist->id] = ['position' => $i];
            }
            $res = $track->artists()->sync($sync);
            $changed = $changed || $res['attached'] || $res['detached'] || $res['updated'];

            $genreIds = array_filter(array_map(fn ($g) => Genre::findOrCreateByName($g)?->id, $meta['genres']));
            $res = $track->genres()->sync($genreIds);
            $changed = $changed || $res['attached'] || $res['detached'];

            // Lyrics are only added when the track has none — never overwrite lyrics someone entered.
            if (! $track->lyric()->exists()) {
                $lyrics = $this->sidecarLyrics($real) ?? ($meta['lyrics'] ? ['content' => $meta['lyrics'], 'source' => 'embedded'] : null);
                if ($lyrics) {
                    Lyric::create([
                        'track_id' => $track->id,
                        'type' => Lyric::detectType($lyrics['content']),
                        'content' => $lyrics['content'],
                        'source' => $lyrics['source'],
                    ]);
                    $changed = true;
                }
            }

            return $changed;
        });

        // An album left with no tracks (e.g. its tag was corrected) is removed.
        if ($oldAlbumId && $oldAlbumId !== $track->album_id) {
            Album::whereKey($oldAlbumId)->whereDoesntHave('tracks')->delete();
        }

        if ($changed) {
            $this->note('success', $oldTitle !== $track->title
                ? "{$relative}: \"{$oldTitle}\" → \"{$track->title}\"."
                : "{$relative}: tags re-read, details updated.");
        }

        return $changed;
    }

    public function beginLog(string $source, ?int $userId): ImportLog
    {
        return $this->log = ImportLog::create([
            'user_id' => $userId,
            'source' => $source,
            'status' => 'running',
            'started_at' => now(),
        ]);
    }

    public function finish(string $status): ImportLog
    {
        $this->log->forceFill([
            'status' => $status,
            'finished_at' => now(),
            'messages' => array_slice($this->messages, 0, 800),
        ])->save();

        return $this->log;
    }

    private function markMissing(): void
    {
        Track::query()->where('source', 'local')->select(['id', 'file_path', 'is_playable', 'review_notes'])->chunkById(500, function ($tracks) {
            foreach ($tracks as $track) {
                if (! isset($this->seenPaths[$track->file_path]) && ! is_file($track->absolutePath())) {
                    $track->forceFill([
                        'is_playable' => false,
                        'needs_review' => true,
                        'review_notes' => trim(($track->review_notes ? $track->review_notes."\n" : '').'Audio file is missing from the library folder'),
                    ])->save();
                    $this->note('warning', "{$track->file_path}: file missing, track disabled.");
                }
            }
        });
    }

    private function findFolderImage(string $dir): ?string
    {
        $images = glob($dir.DIRECTORY_SEPARATOR.'*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}', GLOB_BRACE) ?: [];
        if (! $images) {
            return null;
        }
        foreach ($images as $img) {
            if (preg_match('/^(cover|folder|front|album|art(work)?)\./i', basename($img))) {
                return $img;
            }
        }

        return $images[0];
    }

    private function sidecarLyrics(string $audio): ?array
    {
        $dir = dirname($audio);
        $stem = Text::stemKey(basename($audio));
        foreach (glob($dir.DIRECTORY_SEPARATOR.'*.{lrc,LRC,txt}', GLOB_BRACE) ?: [] as $file) {
            if (Text::stemKey(preg_replace('/\.(lrc|txt)$/i', '', basename($file))) === $stem && filesize($file) < 512 * 1024) {
                $content = trim((string) file_get_contents($file));
                if ($content !== '') {
                    return ['content' => mb_convert_encoding($content, 'UTF-8', 'UTF-8, ISO-8859-1'), 'source' => 'sidecar file'];
                }
            }
        }

        return null;
    }

    private function preferenceRank(string $path): int
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $ext = match ($ext) {
            'mpeg', 'mpga' => 'mp3',
            'oga' => 'ogg',
            default => $ext,
        };
        $rank = array_search($ext, config('aftertone.format_preference'), true);

        return $rank === false ? 99 : $rank;
    }

    private function bump(string $field): void
    {
        if (isset($this->log)) {
            $this->log->increment($field);
        }
    }

    private function note(string $level, string $message): void
    {
        $this->messages[] = ['level' => $level, 'message' => $message, 'at' => now()->toDateTimeString()];
    }

    public function messages(): array
    {
        return $this->messages;
    }
}
