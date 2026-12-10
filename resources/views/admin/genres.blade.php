@extends('layouts.app')
@section('title', 'Genres · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Genres'])

<section class="panel">
    <form method="POST" action="{{ route('admin.genres.store') }}" class="inline-form">
        @csrf
        <label class="field @error('name') has-error @enderror"><span class="field__label">New genre</span><input type="text" name="name" maxlength="80" required placeholder="e.g. Midwest emo"></label>
        <button class="btn btn--primary" type="submit">@icon('plus') Add</button>
    </form>
    @error('name')<span class="field__error">{{ $message }}</span>@enderror
    <p class="muted">Assign genres to tracks from each track's edit page (comma separated).</p>
</section>

<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Genre</th><th class="num">Tracks</th><th></th></tr></thead>
        <tbody>
        @forelse ($genres as $genre)
            <tr>
                <td>
                    <form method="POST" action="{{ route('admin.genres.update', $genre) }}" class="inline-form inline-form--tight">
                        @csrf @method('PUT')
                        <input type="text" name="name" value="{{ $genre->name }}" maxlength="80" aria-label="Genre name">
                        <button class="btn btn--ghost btn--sm" type="submit">Rename</button>
                    </form>
                </td>
                <td class="num">{{ $genre->tracks_count }}</td>
                <td class="right">
                    <form method="POST" action="{{ route('admin.genres.destroy', $genre) }}" data-confirm="Remove the genre “{{ $genre->name }}”? Tracks are kept.">
                        @csrf @method('DELETE')
                        <button class="icon-btn icon-btn--sm" aria-label="Delete {{ $genre->name }}">@icon('trash')</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="3" class="muted">No genres yet. They are created automatically from file tags during import.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
