@extends('layouts.app')
@section('title', 'Artists · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Artists'])

<form method="GET" class="inline-search">@icon('search')<input type="search" name="q" value="{{ $q }}" placeholder="Search artists"></form>
<p class="muted">Artist biographies are never generated. Upload a photo you have the rights to; otherwise album artwork is used.</p>

<div class="edit-cards">
    @forelse ($artists as $artist)
        <form method="POST" action="{{ route('admin.artists.update', $artist) }}" enctype="multipart/form-data" class="edit-card panel">
            @csrf @method('PUT')
            <label class="cover-picker cover-picker--sm cover-picker--round">
                @include('partials.cover', ['src' => $artist->imageUrl(), 'label' => $artist->name, 'seed' => 'ar'.$artist->id, 'round' => true])
                <span class="cover-picker__hint">@icon('image')</span>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" data-preview-input>
            </label>
            <div class="edit-card__fields">
                <label class="field"><span class="field__label">Name</span><input type="text" name="name" value="{{ $artist->name }}" required maxlength="250"></label>
                <div class="edit-card__foot">
                    @if ($artist->image_path)<label class="check"><input type="checkbox" name="remove_image" value="1"><span class="check__box">@icon('check')</span><span>Remove photo</span></label>@endif
                    <span class="muted">{{ Html::plural($artist->tracks_count, 'track') }} · {{ Html::plural($artist->albums_count, 'album') }}</span>
                    <a href="{{ route('artists.show', $artist) }}" class="link-quiet">View</a>
                    <button class="btn btn--primary btn--sm" type="submit">Save</button>
                </div>
            </div>
        </form>
    @empty
        <p class="muted">No artists.</p>
    @endforelse
</div>
<nav class="pager">
    @if ($artists->previousPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $artists->previousPageUrl() }}">← Previous</a>@endif
    <span class="muted">Page {{ $artists->currentPage() }} of {{ $artists->lastPage() }}</span>
    @if ($artists->nextPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $artists->nextPageUrl() }}">Next →</a>@endif
</nav>
@endsection
