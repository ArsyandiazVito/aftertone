@extends('layouts.app')
@section('title', 'Rewind '.$year)
@section('nav', 'stats')
@section('page_class', 'page--rewind')

@section('content')
<header class="rewind-head">
    <p class="eyebrow">AFTERTONE Rewind</p>
    <h1 class="display display--rewind">{{ $year }}<em>, played back.</em></h1>
    @if (count($years) > 1)
        <nav class="pills">
            @foreach ($years as $y)
                <a href="{{ route('rewind', ['year' => $y]) }}" class="pill" @if($y === $year) aria-current="page" @endif>{{ $y }}</a>
            @endforeach
        </nav>
    @endif
</header>

@if (! $enough)
    <div class="rewind-empty panel">
        <div class="empty__icon">@icon('rewind')</div>
        <h2>Not enough listening yet</h2>
        <p>Rewind needs at least 30 minutes and 5 counted plays in {{ $year }} to say anything meaningful.
           So far: <strong>{{ $summary['minutes'] }} min</strong> and <strong>{{ Html::plural($summary['plays'], 'play') }}</strong>.
           Keep listening — this page fills itself in from your real history.</p>
        <a href="{{ route('home') }}" class="btn btn--primary">Keep listening</a>
    </div>
@else
    @php($peakHour = array_keys($activity['hours'], max($activity['hours']))[0])
    @php($peakDay = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'][array_keys($activity['days'], max($activity['days']))[0]])
    <div class="rewind-grid">
        <div class="rewind-card rewind-card--big">
            <span class="eyebrow">You listened for</span>
            <strong class="rewind-card__num">{{ number_format($summary['minutes']) }}</strong>
            <span class="rewind-card__unit">minutes</span>
            <p>That's {{ Html::plural($summary['plays'], 'play') }} across {{ Html::plural($summary['unique'], 'different song') }}.</p>
        </div>
        @if ($topArtists->isNotEmpty())
        <div class="rewind-card">
            <span class="eyebrow">Your top artist</span>
            <a href="{{ route('artists.show', $topArtists[0]->id) }}" class="rewind-card__name">{{ $topArtists[0]->name }}</a>
            <p>{{ Html::longDuration($topArtists[0]->seconds) }} together.</p>
        </div>
        @endif
        <div class="rewind-card">
            <span class="eyebrow">Your hour</span>
            <strong class="rewind-card__name mono">{{ sprintf('%02d:00', $peakHour) }}</strong>
            <p>Most of your listening happened around this time — mostly on {{ $peakDay }}s.</p>
        </div>
        @if ($topGenres->isNotEmpty())
        <div class="rewind-card">
            <span class="eyebrow">Your sound</span>
            <strong class="rewind-card__name">{{ $topGenres->pluck('name')->implode(' · ') }}</strong>
        </div>
        @endif
    </div>

    <div class="split">
        <section class="section panel">
            @include('partials.section-head', ['title' => 'Top songs of '.$year])
            @include('partials.track-list', ['tracks' => $topTracks->pluck('track'), 'context' => 'Rewind '.$year, 'compact' => true, 'showAlbum' => false])
        </section>
        <section class="section panel">
            @include('partials.section-head', ['title' => 'Top artists of '.$year])
            <ol class="rank">
                @foreach ($topArtists as $i => $a)
                    <li class="rank__item"><span class="rank__n">{{ $i + 1 }}</span><a href="{{ route('artists.show', $a->id) }}" class="rank__name">{{ $a->name }}</a><span class="rank__val mono">{{ round($a->seconds / 60) }} min</span></li>
                @endforeach
            </ol>
        </section>
    </div>
@endif
@endsection
