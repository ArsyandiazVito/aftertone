@extends('layouts.app')
@section('title', 'Listening Stats')
@section('nav', 'stats')
@section('page_class', 'page--stats')

@section('content')
@php
    $delta = function ($now, $prev) {
        if ($prev <= 0) return $now > 0 ? 'new' : null;
        $p = round(($now - $prev) / $prev * 100);
        return ($p >= 0 ? '+' : '').$p.'%';
    };
    $dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $maxDay = max(1, max($activity['days']));
    $maxHour = max(1, max($activity['hours']));
@endphp
<header class="page-head page-head--row">
    <div>
        <p class="eyebrow">Your listening</p>
        <h1 class="display">Stats</h1>
        <p class="page-head__sub">Calculated from the time you actually listened — skips and seeks don't inflate anything.</p>
    </div>
    <a href="{{ route('rewind') }}" class="btn btn--glass">@icon('rewind') AFTERTONE Rewind</a>
</header>

@if ($total['seconds'] < 1)
    @include('partials.empty', ['icon' => 'chart', 'title' => 'No listening data yet', 'text' => 'Play some music — stats appear as soon as you\'ve listened for a few seconds.', 'action' => ['url' => route('home'), 'label' => 'Start listening']])
@else
<div class="stat-grid">
    <div class="stat">
        <span class="stat__label">Total listening</span>
        <strong class="stat__value">{{ number_format($total['minutes']) }}<small> min</small></strong>
        <span class="stat__foot">{{ Html::longDuration($total['seconds']) }}</span>
    </div>
    <div class="stat">
        <span class="stat__label">Plays</span>
        <strong class="stat__value">{{ number_format($total['plays']) }}</strong>
        <span class="stat__foot">listens over {{ config('aftertone.listen_threshold_seconds') }}s (or half a song)</span>
    </div>
    <div class="stat">
        <span class="stat__label">Unique songs</span>
        <strong class="stat__value">{{ number_format($total['unique']) }}</strong>
        <span class="stat__foot">different tracks played</span>
    </div>
    <div class="stat">
        <span class="stat__label">Last 7 days</span>
        <strong class="stat__value">{{ number_format($periods['week']['minutes']) }}<small> min</small></strong>
        <span class="stat__foot">
            @if ($d = $delta($periods['week']['seconds'], $periods['prev_week']['seconds']))<span class="delta">{{ $d }}</span> vs previous week @else no change @endif
        </span>
    </div>
    <div class="stat">
        <span class="stat__label">Last 30 days</span>
        <strong class="stat__value">{{ number_format($periods['month']['minutes']) }}<small> min</small></strong>
        <span class="stat__foot">
            {{ Html::plural($periods['month']['plays'], 'play') }}
            @if ($d = $delta($periods['month']['seconds'], $periods['prev_month']['seconds'])) · <span class="delta">{{ $d }}</span>@endif
        </span>
    </div>
</div>

<div class="split">
    <section class="section panel">
        @include('partials.section-head', ['title' => 'Activity by day', 'sub' => 'Minutes listened, last 12 months'])
        <div class="bars" role="img" aria-label="Minutes listened per weekday">
            @foreach ($activity['days'] as $i => $mins)
                <div class="bars__col" title="{{ $dayNames[$i] }}: {{ $mins }} min">
                    <span class="bars__val">{{ round($mins) }}</span>
                    <span class="bars__bar" style="--v: {{ $mins / $maxDay }}"></span>
                    <span class="bars__label">{{ $dayNames[$i] }}</span>
                </div>
            @endforeach
        </div>
    </section>
    <section class="section panel">
        @include('partials.section-head', ['title' => 'Activity by hour', 'sub' => 'When you press play ('.config('app.timezone').')'])
        <div class="bars bars--hours" role="img" aria-label="Minutes listened per hour of day">
            @foreach ($activity['hours'] as $h => $mins)
                <div class="bars__col" title="{{ sprintf('%02d:00', $h) }} — {{ $mins }} min">
                    <span class="bars__bar" style="--v: {{ $mins / $maxHour }}"></span>
                    <span class="bars__label">{{ $h % 6 === 0 ? sprintf('%02d', $h) : '' }}</span>
                </div>
            @endforeach
        </div>
    </section>
</div>

<div class="split">
    <section class="section panel">
        @include('partials.section-head', ['title' => 'Favourite artists'])
        <ol class="rank">
            @foreach ($topArtists as $i => $a)
                <li class="rank__item">
                    <span class="rank__n">{{ $i + 1 }}</span>
                    <a href="{{ route('artists.show', $a->id) }}" class="rank__name">{{ $a->name }}</a>
                    <span class="rank__val mono">{{ Html::longDuration($a->seconds) }}</span>
                </li>
            @endforeach
        </ol>
    </section>
    <section class="section panel">
        @include('partials.section-head', ['title' => 'Favourite genres'])
        @if ($topGenres->isEmpty())
            <p class="muted">Your tracks don't have genre tags yet.</p>
        @else
            @php($gMax = max(1, $topGenres->max('seconds')))
            <ul class="meter-list">
                @foreach ($topGenres as $g)
                    <li><a href="{{ route('genres.show', $g->slug) }}">{{ $g->name }}</a><span class="meter"><span style="--v: {{ $g->seconds / $gMax }}"></span></span><span class="mono muted">{{ round($g->seconds / 60) }}m</span></li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

<section class="section">
    @include('partials.section-head', ['title' => 'Most played songs'])
    @php($top = $topTracks->pluck('track'))
    @php($playsById = $topTracks->mapWithKeys(fn ($r) => [$r['track']->id => $r['plays']]))
    @include('partials.track-list', ['tracks' => $top, 'context' => 'Your most played', 'meta' => fn ($t) => Html::plural($playsById[$t->id] ?? 0, 'play')])
</section>
@endif
@endsection
