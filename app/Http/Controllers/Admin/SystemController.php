<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Album;
use App\Models\Artist;
use App\Models\ImportLog;
use App\Models\MediaAsset;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Text;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SystemController extends Controller
{
    public function users(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $users = User::withCount(['playlists', 'listens'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('email', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderBy('name')->paginate(40)->withQueryString();

        return view('admin.users', compact('users', 'q'));
    }

    public function updateUser(Request $request, User $user)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['make_admin', 'make_user', 'suspend', 'reactivate', 'verify'])],
        ]);
        abort_if((int) $user->id === (int) $request->user()->id && in_array($data['action'], ['make_user', 'suspend'], true), 422, 'You cannot demote or suspend yourself.');

        match ($data['action']) {
            'make_admin' => $user->forceFill(['role' => 'admin'])->save(),
            'make_user' => $user->forceFill(['role' => 'user'])->save(),
            'suspend' => $user->forceFill(['suspended_at' => now()])->save(),
            'reactivate' => $user->forceFill(['suspended_at' => null])->save(),
            'verify' => $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save(),
        };

        return back()->with('status', "{$user->name} updated.");
    }

    public function media()
    {
        $slots = [];
        foreach (config('aftertone.video_slots') as $slot => $meta) {
            $slots[$slot] = [
                'label' => $meta['label'],
                'asset' => MediaAsset::where('slot', $slot)->first(),
                'resolved' => MediaAsset::background($slot),
            ];
        }

        return view('admin.media', compact('slots'));
    }

    public function updateMedia(Request $request, string $slot)
    {
        abort_unless(array_key_exists($slot, config('aftertone.video_slots')), 404);
        $request->validate([
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm', 'max:51200'],
            'poster' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $asset = MediaAsset::firstOrNew(['slot' => $slot]);
        $asset->enabled = $request->boolean('enabled');
        if ($request->boolean('reset')) {
            $asset->video_path = null;
            $asset->poster_path = null;
        }
        // Backgrounds are shown to guests on the login/register pages, so they live in public/.
        $dir = public_path('videos/custom');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        if ($request->hasFile('video')) {
            $file = $request->file('video');
            $name = Text::safeFilename($slot.'-video', strtolower($file->getClientOriginalExtension()) === 'webm' ? 'webm' : 'mp4');
            $file->move($dir, $name);
            $asset->video_path = $name;
        }
        if ($request->hasFile('poster')) {
            $file = $request->file('poster');
            $ext = in_array(strtolower($file->getClientOriginalExtension()), ['png', 'webp'], true) ? strtolower($file->getClientOriginalExtension()) : 'jpg';
            $name = Text::safeFilename($slot.'-poster', $ext);
            $file->move($dir, $name);
            $asset->poster_path = $name;
        }
        $asset->save();

        return back()->with('status', 'Background updated.');
    }

    public function settings()
    {
        return view('admin.settings', [
            'albums' => Album::with('artist')->orderBy('title')->get(),
            'artists' => Artist::orderBy('name')->get(),
            'featuredAlbum' => SiteSetting::get('featured_album_id'),
            'featuredArtists' => array_filter(explode(',', (string) SiteSetting::get('featured_artist_ids', ''))),
            'tagline' => SiteSetting::get('hero_tagline'),
            'registration' => SiteSetting::flag('allow_registration', (bool) config('aftertone.allow_registration')),
            'youtubeEnabled' => \App\Services\YouTube::enabled(),
            'youtubeKeyFromEnv' => (bool) config('aftertone.youtube_key'),
            'youtubeKeySet' => (bool) \App\Services\YouTube::key(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'featured_album_id' => ['nullable', 'integer', 'exists:albums,id'],
            'featured_artist_ids' => ['nullable', 'array', 'max:12'],
            'featured_artist_ids.*' => ['integer', 'exists:artists,id'],
            'hero_tagline' => ['nullable', 'string', 'max:160'],
            'youtube_api_key' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-]+$/'],
        ], ['youtube_api_key.regex' => 'That does not look like a Google API key.']);
        SiteSetting::put('featured_album_id', $data['featured_album_id'] ?? null);
        SiteSetting::put('featured_artist_ids', implode(',', $data['featured_artist_ids'] ?? []));
        SiteSetting::put('hero_tagline', $data['hero_tagline'] ?? null);
        SiteSetting::put('allow_registration', $request->boolean('allow_registration'));
        SiteSetting::put('youtube_enabled', $request->boolean('youtube_enabled'));
        if ($request->boolean('remove_youtube_key')) {
            SiteSetting::put('youtube_api_key', null);
        } elseif (filled($data['youtube_api_key'] ?? null)) {
            SiteSetting::put('youtube_api_key', trim($data['youtube_api_key']));
        }

        return back()->with('status', 'Site settings saved.');
    }

    public function logs()
    {
        $logFile = storage_path('logs/laravel.log');
        $tail = [];
        if (is_file($logFile)) {
            $size = filesize($logFile);
            $fh = fopen($logFile, 'r');
            fseek($fh, max(0, $size - 60000));
            $chunk = stream_get_contents($fh);
            fclose($fh);
            // Only show entry headlines (no stack traces / secrets).
            preg_match_all('/^\[(\d{4}-\d{2}-\d{2} [\d:]+)\] \w+\.(\w+): (.{0,300})/m', (string) $chunk, $m, PREG_SET_ORDER);
            foreach (array_slice(array_reverse($m), 0, 60) as $row) {
                $tail[] = ['at' => $row[1], 'level' => strtolower($row[2]), 'message' => $row[3]];
            }
        }

        return view('admin.logs', [
            'imports' => ImportLog::with('user')->latest('id')->paginate(25),
            'appErrors' => $tail,
        ]);
    }

    public function showLog(ImportLog $log)
    {
        return view('admin.log', ['log' => $log]);
    }
}
