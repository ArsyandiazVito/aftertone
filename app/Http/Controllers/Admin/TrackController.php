<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ScanLibraryJob;
use App\Models\Album;
use App\Models\Artist;
use App\Models\Genre;
use App\Models\ImportLog;
use App\Models\Lyric;
use App\Models\Track;
use App\Services\ArtworkStore;
use App\Services\LibraryScanner;
use App\Support\Text;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TrackController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->query('filter', 'all');
        $q = trim((string) $request->query('q', ''));

        $tracks = Track::with(['artists:id,name', 'album:id,title,cover_path', 'lyric:id,track_id,type'])
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $query->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('file_path', 'like', $like)
                    ->orWhereHas('artists', fn ($a) => $a->where('name', 'like', $like)));
            })
            ->when($filter === 'review', fn ($w) => $w->where('needs_review', true))
            ->when($filter === 'alternates', fn ($w) => $w->whereNotNull('duplicate_of_id'))
            ->when($filter === 'hidden', fn ($w) => $w->where('is_hidden', true))
            ->when($filter === 'unplayable', fn ($w) => $w->where('is_playable', false))
            ->when($filter === 'nolyrics', fn ($w) => $w->doesntHave('lyric'))
            ->when($filter === 'youtube', fn ($w) => $w->where('source', 'youtube'))
            ->when($filter === 'local', fn ($w) => $w->where('source', 'local'))
            ->orderByDesc('id')
            ->paginate(40)->withQueryString();

        return view('admin.tracks.index', compact('tracks', 'filter', 'q'));
    }

    public function edit(Track $track)
    {
        $track->load(['artists', 'album.artist', 'genres', 'lyric', 'duplicateOf']);

        return view('admin.tracks.edit', [
            'track' => $track,
            'alternates' => Track::where('duplicate_of_id', $track->id)->get(),
            'fileExists' => $track->isYoutube() || is_file($track->absolutePath()),
        ]);
    }

    public function update(Request $request, Track $track, ArtworkStore $artwork)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:250'],
            'artists' => ['required', 'string', 'max:500'],
            'album' => ['nullable', 'string', 'max:250'],
            'album_artist' => ['nullable', 'string', 'max:250'],
            'genres' => ['nullable', 'string', 'max:500'],
            'year' => ['nullable', 'integer', 'between:1800,2100'],
            'track_number' => ['nullable', 'integer', 'between:1,999'],
            'disc_number' => ['nullable', 'integer', 'between:1,99'],
            'lyrics' => ['nullable', 'string', 'max:100000'],
            'lyrics_file' => ['nullable', 'file', 'max:512', 'mimes:txt,lrc'],
            'artwork' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        DB::transaction(function () use ($request, $track, $data, $artwork) {
            $artistNames = array_values(array_filter(array_map('trim', explode(',', $data['artists']))));
            $artists = array_map(fn ($n) => Artist::findOrCreateByName($n), $artistNames ?: ['Unknown Artist']);
            $sync = [];
            foreach ($artists as $i => $a) {
                $sync[$a->id] = ['position' => $i];
            }
            $track->artists()->sync($sync);

            if (filled($data['album'] ?? null)) {
                $albumArtist = filled($data['album_artist'] ?? null) ? Artist::findOrCreateByName($data['album_artist']) : $artists[0];
                $album = Album::findOrCreateFor($albumArtist, $data['album']);
                if (! $album->cover_path && $track->album?->cover_path) {
                    $album->forceFill(['cover_path' => $track->album->cover_path, 'accent_color' => $track->album->accent_color])->save();
                }
                $track->album_id = $album->id;
                $track->setRelation('album', $album);
            }
            if (! empty($data['year']) && $track->album && ! $track->album->year) {
                $track->album->forceFill(['year' => $data['year']])->save();
            }

            $genreIds = array_filter(array_map(fn ($g) => Genre::findOrCreateByName($g)?->id, explode(',', (string) ($data['genres'] ?? ''))));
            $track->genres()->sync($genreIds);

            $track->fill([
                'title' => $data['title'],
                'year' => $data['year'] ?? null,
                'track_number' => $data['track_number'] ?? null,
                'disc_number' => $data['disc_number'] ?? 1,
            ]);
            $track->is_hidden = $request->boolean('is_hidden');
            $track->needs_review = $request->boolean('needs_review');
            // Manual edits are protected from `aftertone:scan --refresh` unless the admin unticks the lock.
            $track->metadata_locked = $request->has('metadata_lock_present') ? $request->boolean('metadata_locked') : true;
            if (! $track->needs_review) {
                $track->review_notes = null;
            }

            if ($request->hasFile('artwork')) {
                $file = $artwork->storeFile($request->file('artwork')->getRealPath());
                if ($file) {
                    $track->artwork_path = null;
                    $track->album?->forceFill(['cover_path' => $file, 'accent_color' => $artwork->accentColor('artwork', $file)])->save();
                }
            }
            $track->save();

            $lyrics = $data['lyrics'] ?? null;
            if ($request->hasFile('lyrics_file')) {
                $lyrics = trim((string) file_get_contents($request->file('lyrics_file')->getRealPath()));
                $lyrics = mb_convert_encoding($lyrics, 'UTF-8', 'UTF-8, ISO-8859-1');
            }
            if (filled($lyrics)) {
                Lyric::updateOrCreate(['track_id' => $track->id], [
                    'content' => $lyrics,
                    'type' => Lyric::detectType($lyrics),
                    'source' => $request->hasFile('lyrics_file') ? 'LRC upload' : 'manual entry',
                ]);
            } elseif ($request->boolean('remove_lyrics')) {
                $track->lyric()->delete();
            }
        });

        // Clean up albums/artists left without tracks.
        Album::doesntHave('tracks')->delete();
        Artist::doesntHave('tracks')->doesntHave('albums')->delete();

        return redirect()->route('admin.tracks.edit', $track)->with('status', 'Track saved.');
    }

    public function promote(Track $track)
    {
        // Make an alternate version the visible one and hide the previous primary.
        $primary = $track->duplicateOf;
        abort_unless($primary, 404);

        DB::transaction(function () use ($track, $primary) {
            $track->forceFill(['duplicate_of_id' => null, 'is_hidden' => false])->save();
            Track::where('duplicate_of_id', $primary->id)->where('id', '!=', $track->id)->update(['duplicate_of_id' => $track->id]);
            $primary->forceFill(['duplicate_of_id' => $track->id, 'is_hidden' => true])->save();
            $track->artists()->sync($primary->artists->mapWithKeys(fn ($a) => [$a->id => ['position' => $a->pivot->position]])->all());
            $track->genres()->sync($primary->genres->pluck('id')->all());
            $track->forceFill(['title' => $primary->title, 'album_id' => $primary->album_id, 'play_count' => $primary->play_count])->save();
            DB::table('playlist_track')->where('track_id', $primary->id)->update(['track_id' => $track->id]);
            $liked = DB::table('liked_tracks')->where('track_id', $track->id)->pluck('user_id')->all();
            DB::table('liked_tracks')->where('track_id', $primary->id)->whereNotIn('user_id', $liked)->update(['track_id' => $track->id]);
            if ($primary->lyric && ! $track->lyric) {
                $primary->lyric->update(['track_id' => $track->id]);
            }
        });

        return redirect()->route('admin.tracks.edit', $track)->with('status', 'This version is now the one listeners hear.');
    }

    public function destroy(Track $track)
    {
        // Removes the catalog entry only — the audio file on disk is never deleted.
        Track::where('duplicate_of_id', $track->id)->update(['duplicate_of_id' => null, 'is_hidden' => false]);
        $track->delete();
        Album::doesntHave('tracks')->delete();

        return redirect()->route('admin.tracks.index')->with('status', 'Track removed from the catalog. The audio file was left untouched; a rescan will import it again.');
    }

    public function import()
    {
        return view('admin.import', [
            'folders' => LibraryScanner::folders(),
            'root' => LibraryScanner::root(),
            'maxMb' => (int) config('aftertone.max_upload_mb'),
            'phpMax' => ini_get('upload_max_filesize'),
            'logs' => ImportLog::latest('id')->limit(5)->get(),
        ]);
    }

    public function scan(Request $request, LibraryScanner $scanner)
    {
        $data = $request->validate([
            'folder' => ['nullable', 'string', 'max:500'],
            'background' => ['nullable', 'boolean'],
            'refresh' => ['nullable', 'boolean'],
        ]);
        $refresh = $request->boolean('refresh');
        if (LibraryScanner::resolveFolder($data['folder'] ?? null) === null) {
            return back()->withErrors(['folder' => 'That folder is not inside the music library.']);
        }

        if ($request->boolean('background')) {
            $log = ImportLog::create(['user_id' => $request->user()->id, 'source' => 'queue', 'status' => 'queued']);
            ScanLibraryJob::dispatch($data['folder'] ?? null, $log->id, $refresh);

            return redirect()->route('admin.logs.show', $log)->with('status', 'Scan queued. It runs when `php artisan queue:work` is active.');
        }

        $log = $scanner->scan($data['folder'] ?? null, 'scan', $request->user()->id, null, $refresh);

        return redirect()->route('admin.logs.show', $log)->with('status', "Scan finished: {$log->added} added, {$log->duplicates} alternate versions, {$log->updated} updated, {$log->skipped} unchanged, {$log->failed} failed.");
    }

    /** Multi-file upload; each request carries one file so progress is per file. */
    public function upload(Request $request, LibraryScanner $scanner)
    {
        $max = (int) config('aftertone.max_upload_mb') * 1024;
        $exts = implode(',', config('aftertone.audio_extensions'));
        $request->validate([
            'file' => ['required', 'file', "max:{$max}", "extensions:{$exts}"],
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $mime = (string) $file->getMimeType();
        $okMime = str_starts_with($mime, 'audio/') || str_starts_with($mime, 'video/') || in_array($mime, ['application/octet-stream', 'application/ogg'], true);
        if (! $okMime) {
            return response()->json(['message' => "Rejected: {$file->getClientOriginalName()} does not look like audio ({$mime})."], 422);
        }

        $dir = LibraryScanner::root().DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.now()->format('Y-m');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = Text::safeFilename($file->getClientOriginalName(), $ext);
        $file->move($dir, $name);

        $scanner->beginLog('upload', $request->user()->id);
        $track = $scanner->importFile($dir.DIRECTORY_SEPARATOR.$name);
        $log = $scanner->finish($track ? 'completed' : 'failed');

        if (! $track) {
            $msg = collect($log->messages)->firstWhere('level', 'error')['message'] ?? 'Import failed.';

            return response()->json(['message' => $msg], 422);
        }

        return response()->json([
            'message' => $track->duplicate_of_id
                ? "{$track->title}: saved as an alternate version"
                : ($log->skipped ? "{$track->title}: already in the library" : "{$track->title}: imported"),
            'track' => ['id' => $track->id, 'title' => $track->title, 'edit' => route('admin.tracks.edit', $track)],
            'review' => (bool) $track->needs_review,
        ]);
    }
}
