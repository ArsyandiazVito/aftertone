@extends('layouts.app')
@section('title', 'Playlists')
@section('nav', 'playlists')
@section('page_class', 'page--playlists')

@section('content')
<header class="page-head page-head--row">
    <div>
        <p class="eyebrow">Playlists</p>
        <h1 class="display">Mixtapes &amp; <em>collections</em></h1>
    </div>
    <button class="btn btn--primary" data-action="new-playlist">@icon('plus') New playlist</button>
</header>

<section class="section">
    @include('partials.section-head', ['idx' => '01', 'title' => 'Made by you'])
    @if ($mine->isEmpty())
        @include('partials.empty', ['icon' => 'list-music', 'title' => 'No playlists yet', 'text' => 'Create one here or from any song\'s ••• menu → Add to playlist.'])
    @else
        <div class="grid-cards">@foreach ($mine as $playlist) @include('partials.card-playlist', ['playlist' => $playlist]) @endforeach</div>
    @endif
</section>

<section class="section">
    @include('partials.section-head', ['idx' => '02', 'title' => 'Public playlists', 'sub' => 'Shared by other listeners on this server.'])
    @if ($public->isEmpty())
        <p class="muted">No one has shared a public playlist yet.</p>
    @else
        <div class="grid-cards">@foreach ($public as $playlist) @include('partials.card-playlist', ['playlist' => $playlist]) @endforeach</div>
    @endif
</section>
@endsection
