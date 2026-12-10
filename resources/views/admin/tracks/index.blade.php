@extends('layouts.app')
@section('title', 'Tracks · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Tracks'])

<div class="toolbar toolbar--admin">
    <form method="GET" action="{{ route('admin.tracks.index') }}" class="inline-search">
        @icon('search')
        <input type="search" name="q" value="{{ $q }}" placeholder="Title, artist or file path">
        <input type="hidden" name="filter" value="{{ $filter }}">
    </form>
    <nav class="pills pills--sm">
        @foreach (['all' => 'All', 'review' => 'Needs review', 'alternates' => 'Alternate versions', 'hidden' => 'Hidden', 'unplayable' => 'Unplayable', 'nolyrics' => 'No lyrics', 'local' => 'Local files', 'youtube' => 'YouTube'] as $k => $label)
            <a class="pill" href="{{ route('admin.tracks.index', ['filter' => $k, 'q' => $q ?: null]) }}" @if($filter === $k) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
</div>

@if ($tracks->isEmpty())
    @include('partials.empty', ['icon' => 'music', 'title' => 'No tracks match', 'action' => ['url' => route('admin.import'), 'label' => 'Import music']])
@else
<div class="table-wrap">
    <table class="table">
        <thead><tr><th></th><th>Title</th><th>Album</th><th>Format</th><th class="num">Length</th><th class="num">Plays</th><th>Flags</th><th></th></tr></thead>
        <tbody>
        @foreach ($tracks as $t)
            <tr>
                <td class="cell-art">@include('partials.cover', ['src' => $t->coverUrl(), 'label' => $t->title, 'seed' => 'al'.$t->album_id, 'class' => 'cover--xs'])</td>
                <td><a href="{{ route('admin.tracks.edit', $t) }}"><strong>{{ $t->title }}</strong></a><br><span class="muted">{{ $t->artistNames() }}</span></td>
                <td>{{ $t->album?->title }}</td>
                <td class="mono">{{ strtoupper($t->format ?? '?') }}@if($t->bitrate)<span class="muted"> {{ round($t->bitrate / 1000) }}k</span>@endif</td>
                <td class="num mono">{{ Html::duration($t->duration) }}</td>
                <td class="num mono">{{ $t->play_count }}</td>
                <td class="flags">
                    @if ($t->needs_review)<span class="tag tag--warn" title="{{ $t->review_notes }}">review</span>@endif
                    @if ($t->duplicate_of_id)<span class="tag tag--muted">alt of #{{ $t->duplicate_of_id }}</span>@elseif($t->is_hidden)<span class="tag tag--muted">hidden</span>@endif
                    @if (! $t->is_playable)<span class="tag tag--bad">unplayable</span>@endif
                    @if ($t->lyric)<span class="tag">{{ $t->lyric->type === 'lrc' ? 'synced lyrics' : 'lyrics' }}</span>@endif
                </td>
                <td><a class="icon-btn icon-btn--sm" href="{{ route('admin.tracks.edit', $t) }}" aria-label="Edit {{ $t->title }}">@icon('pencil')</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<nav class="pager">
    @if ($tracks->previousPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $tracks->previousPageUrl() }}">← Previous</a>@endif
    <span class="muted">{{ $tracks->total() }} tracks · page {{ $tracks->currentPage() }} of {{ $tracks->lastPage() }}</span>
    @if ($tracks->nextPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $tracks->nextPageUrl() }}">Next →</a>@endif
</nav>
@endif
@endsection
