@extends('layouts.app')
@section('title', 'Albums · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Albums'])

<form method="GET" class="inline-search">@icon('search')<input type="search" name="q" value="{{ $q }}" placeholder="Search albums"></form>

<div class="edit-cards">
    @forelse ($albums as $album)
        <form method="POST" action="{{ route('admin.albums.update', $album) }}" enctype="multipart/form-data" class="edit-card panel">
            @csrf @method('PUT')
            <label class="cover-picker cover-picker--sm">
                @include('partials.cover', ['src' => $album->coverUrl(), 'label' => $album->title, 'seed' => 'al'.$album->id])
                <span class="cover-picker__hint">@icon('image')</span>
                <input type="file" name="cover" accept="image/jpeg,image/png,image/webp" data-preview-input>
            </label>
            <div class="edit-card__fields">
                <label class="field"><span class="field__label">Title</span><input type="text" name="title" value="{{ $album->title }}" required maxlength="250"></label>
                <div class="form__row">
                    <label class="field"><span class="field__label">Album artist</span><input type="text" name="artist" value="{{ $album->artist?->name }}"></label>
                    <label class="field field--narrow"><span class="field__label">Year</span><input type="number" name="year" value="{{ $album->year }}" min="1800" max="2100"></label>
                </div>
                <div class="edit-card__foot">
                    <label class="check"><input type="checkbox" name="is_single" value="1" @checked($album->is_single)><span class="check__box">@icon('check')</span><span>Single / EP</span></label>
                    <span class="muted">{{ Html::plural($album->tracks_count, 'track') }}</span>
                    <a href="{{ route('albums.show', $album) }}" class="link-quiet">View</a>
                    <button class="btn btn--primary btn--sm" type="submit">Save</button>
                </div>
            </div>
        </form>
    @empty
        <p class="muted">No albums.</p>
    @endforelse
</div>
<nav class="pager">
    @if ($albums->previousPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $albums->previousPageUrl() }}">← Previous</a>@endif
    <span class="muted">Page {{ $albums->currentPage() }} of {{ $albums->lastPage() }}</span>
    @if ($albums->nextPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $albums->nextPageUrl() }}">Next →</a>@endif
</nav>
@endsection
