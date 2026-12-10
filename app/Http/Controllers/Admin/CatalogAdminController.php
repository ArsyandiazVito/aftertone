<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Album;
use App\Models\Artist;
use App\Models\Genre;
use App\Services\ArtworkStore;
use App\Support\Text;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CatalogAdminController extends Controller
{
    public function albums(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $albums = Album::with('artist')->withCount('tracks')
            ->when($q !== '', fn ($w) => $w->where('title', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->orderBy('title')->paginate(40)->withQueryString();

        return view('admin.albums', compact('albums', 'q'));
    }

    public function updateAlbum(Request $request, Album $album, ArtworkStore $artwork)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:250'],
            'artist' => ['nullable', 'string', 'max:250'],
            'year' => ['nullable', 'integer', 'between:1800,2100'],
            'cover' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $artistId = filled($data['artist'] ?? null) ? Artist::findOrCreateByName($data['artist'])->id : null;
        $clash = Album::where('artist_id', $artistId)->where('title_key', Text::key($data['title']))->where('id', '!=', $album->id)->first();
        if ($clash) {
            return back()->withErrors(['title' => "\"{$clash->title}\" already exists for this artist."]);
        }

        $album->title = $data['title'];
        $album->artist_id = $artistId;
        $album->year = $data['year'] ?? null;
        $album->is_single = $request->boolean('is_single');
        if ($request->hasFile('cover') && ($file = $artwork->storeFile($request->file('cover')->getRealPath()))) {
            $album->cover_path = $file;
            $album->accent_color = $artwork->accentColor('artwork', $file);
        }
        $album->save();

        return back()->with('status', 'Album saved.');
    }

    public function artists(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $artists = Artist::withCount(['tracks', 'albums'])
            ->when($q !== '', fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->orderBy('name')->paginate(40)->withQueryString();

        return view('admin.artists', compact('artists', 'q'));
    }

    public function updateArtist(Request $request, Artist $artist, ArtworkStore $artwork)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:250'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $key = Text::key($data['name']);
        if (Artist::where('name_key', $key)->where('id', '!=', $artist->id)->exists()) {
            return back()->withErrors(['name' => 'Another artist already uses that name.']);
        }
        $artist->name = $data['name'];
        $artist->name_key = $key;
        if ($request->boolean('remove_image')) {
            $artist->image_path = null;
        }
        if ($request->hasFile('image') && ($file = $artwork->storeFile($request->file('image')->getRealPath()))) {
            $artist->image_path = $file;
        }
        $artist->save();

        return back()->with('status', 'Artist saved.');
    }

    public function genres()
    {
        return view('admin.genres', ['genres' => Genre::withCount('tracks')->orderBy('name')->get()]);
    }

    public function storeGenre(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $slug = Str::slug($data['name']);
        if (! $slug || Genre::where('slug', $slug)->exists()) {
            return back()->withErrors(['name' => 'That genre already exists.']);
        }
        Genre::create(['name' => $data['name'], 'slug' => $slug]);

        return back()->with('status', 'Genre added.');
    }

    public function updateGenre(Request $request, Genre $genre)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $slug = Str::slug($data['name']);
        if (! $slug || Genre::where('slug', $slug)->where('id', '!=', $genre->id)->exists()) {
            return back()->withErrors(['name' => 'That genre already exists.']);
        }
        $genre->update(['name' => $data['name'], 'slug' => $slug]);

        return back()->with('status', 'Genre renamed.');
    }

    public function destroyGenre(Genre $genre)
    {
        $genre->delete();

        return back()->with('status', 'Genre removed (tracks were kept).');
    }
}
