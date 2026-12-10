@extends('layouts.app')
@section('title', 'Recently Played')
@section('nav', 'recent')
@section('page_class', 'page--recent')

@section('content')
<header class="page-head page-head--row">
    <div>
        <p class="eyebrow">History</p>
        <h1 class="display">Recently played</h1>
        @if ($paused)
            <p class="notice notice--warn">@icon('eye-off') Listening history is paused. New plays aren't being recorded — <a href="{{ route('settings') }}#privacy">change in Settings</a>.</p>
        @endif
    </div>
    @if ($recentTracks->isNotEmpty())
        <button class="btn btn--primary" data-play="recent:me">@icon('play') Play recent</button>
    @endif
</header>

@if ($recentTracks->isEmpty())
    @include('partials.empty', ['icon' => 'clock', 'title' => 'Nothing played yet', 'text' => 'Songs appear here after you listen to them for a few seconds.', 'action' => ['url' => route('home'), 'label' => 'Start listening']])
@else
    <section class="section">
        @include('partials.section-head', ['title' => 'Last played songs', 'sub' => 'Each song once, most recent first.'])
        @include('partials.track-list', ['tracks' => $recentTracks, 'context' => 'Recently played'])
    </section>

    <section class="section">
        @include('partials.section-head', ['title' => 'Listening history', 'sub' => 'Every session with the real time you listened.'])
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Song</th><th>When</th><th class="num">Listened</th><th>Status</th></tr></thead>
                <tbody>
                @foreach ($history as $listen)
                    <tr>
                        <td>
                            @if ($listen->track)
                                <strong>{{ $listen->track->title }}</strong><span class="muted"> — {{ $listen->track->artistNames() }}</span>
                            @else
                                <span class="muted">Removed track</span>
                            @endif
                        </td>
                        <td><time datetime="{{ $listen->started_at->toIso8601String() }}" title="{{ $listen->started_at->format('d M Y H:i') }}">{{ $listen->started_at->diffForHumans() }}</time></td>
                        <td class="num mono">{{ Html::duration($listen->listened_seconds) }}</td>
                        <td>
                            @if ($listen->completed)<span class="tag tag--ok">Finished</span>
                            @elseif ($listen->counted)<span class="tag">Counted</span>
                            @else<span class="tag tag--muted">Skipped</span>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if ($history->hasPages())
            <nav class="pager">
                @if ($history->previousPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $history->previousPageUrl() }}">← Newer</a>@endif
                <span class="muted">Page {{ $history->currentPage() }} of {{ $history->lastPage() }}</span>
                @if ($history->nextPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $history->nextPageUrl() }}">Older →</a>@endif
            </nav>
        @endif
    </section>
@endif
@endsection
