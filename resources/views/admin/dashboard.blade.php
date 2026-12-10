@extends('layouts.app')
@section('title', 'Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Overview'])

<div class="stat-grid">
    <a class="stat" href="{{ route('admin.tracks.index') }}"><span class="stat__label">Tracks</span><strong class="stat__value">{{ number_format($counts['tracks']) }}</strong><span class="stat__foot">{{ $counts['albums'] }} albums · {{ $counts['artists'] }} artists</span></a>
    <a class="stat" href="{{ route('admin.users') }}"><span class="stat__label">Users</span><strong class="stat__value">{{ number_format($counts['users']) }}</strong><span class="stat__foot">{{ $listening['active30'] }} listened in the last 30 days</span></a>
    <div class="stat"><span class="stat__label">Listening</span><strong class="stat__value">{{ number_format($listening['hours'], 1) }}<small> h</small></strong><span class="stat__foot">{{ number_format($listening['plays']) }} plays · {{ number_format($listening['plays30']) }} this month</span></div>
    <a class="stat {{ $counts['review'] ? 'stat--warn' : '' }}" href="{{ route('admin.tracks.index', ['filter' => 'review']) }}"><span class="stat__label">Needs review</span><strong class="stat__value">{{ $counts['review'] }}</strong><span class="stat__foot">missing or inferred metadata</span></a>
    <a class="stat" href="{{ route('admin.tracks.index', ['filter' => 'alternates']) }}"><span class="stat__label">Alternate versions</span><strong class="stat__value">{{ $counts['alternates'] }}</strong><span class="stat__foot">same song, other format (hidden)</span></a>
    <a class="stat {{ $counts['unplayable'] ? 'stat--warn' : '' }}" href="{{ route('admin.tracks.index', ['filter' => 'unplayable']) }}"><span class="stat__label">Unplayable</span><strong class="stat__value">{{ $counts['unplayable'] }}</strong><span class="stat__foot">format or missing file</span></a>
</div>

<div class="split">
    <section class="section panel">
        <h2 class="panel__title">Storage</h2>
        <dl class="info-list">
            <dt>Music library</dt><dd>{{ Html::bytes($storage['library']) }}</dd>
            <dt>Artwork & media</dt><dd>{{ Html::bytes($storage['media']) }}</dd>
            <dt>Free disk space</dt><dd>{{ $storage['free'] ? Html::bytes($storage['free']) : 'unknown' }}</dd>
            <dt>Library folder</dt><dd class="mono break">{{ $storage['music_path'] }}</dd>
            <dt>Writable</dt><dd>{!! $storage['music_writable'] ? '<span class="tag tag--ok">music</span>' : '<span class="tag tag--bad">music not writable</span>' !!} {!! $storage['media_writable'] ? '<span class="tag tag--ok">media</span>' : '<span class="tag tag--bad">media not writable</span>' !!}</dd>
        </dl>
    </section>
    <section class="section panel">
        <h2 class="panel__title">System health</h2>
        <dl class="info-list">
            <dt>PHP / Laravel</dt><dd>{{ $health['php'] }} / {{ $health['laravel'] }}</dd>
            <dt>Database</dt><dd>{!! $health['database'] ? '<span class="tag tag--ok">connected</span>' : '<span class="tag tag--bad">error</span>' !!}</dd>
            <dt>Metadata reader</dt><dd>{!! $health['getid3'] ? '<span class="tag tag--ok">getID3</span>' : '<span class="tag tag--bad">getID3 missing</span>' !!} {!! $health['ffprobe'] ? '<span class="tag tag--ok">ffprobe</span>' : '<span class="tag tag--muted">no ffprobe (optional)</span>' !!}</dd>
            <dt>Conversion</dt><dd>{!! $health['ffmpeg'] ? '<span class="tag tag--ok">ffmpeg available</span>' : '<span class="tag tag--muted">no ffmpeg (optional)</span>' !!}</dd>
            <dt>Images</dt><dd>{!! $health['gd'] ? '<span class="tag tag--ok">GD</span>' : '<span class="tag tag--warn">GD missing — artwork kept at original size</span>' !!}</dd>
            <dt>Environment</dt><dd>{{ $health['env'] }} @if ($health['debug'] && $health['env'] === 'production')<span class="tag tag--bad">APP_DEBUG is on in production!</span>@elseif($health['debug'])<span class="tag tag--muted">debug on</span>@endif</dd>
            <dt>Upload limits</dt><dd>upload_max_filesize {{ $health['upload_max'] }} · post_max_size {{ $health['post_max'] }}</dd>
            <dt>Queue</dt><dd>{{ $health['queue_pending'] }} pending · {{ $health['queue_failed'] }} failed</dd>
            <dt>YouTube</dt><dd>@if($health['youtube'] === 'search')<span class="tag tag--ok">search + links</span>@elseif($health['youtube'] === 'links')<span class="tag tag--warn">links only — add an API key</span>@else<span class="tag tag--muted">off</span>@endif <a href="{{ route('admin.settings') }}#youtube" class="link-quiet">settings</a> · {{ $counts['youtube'] }} saved videos</dd>
            <dt>Mail</dt><dd>{{ $health['mail'] }} @if($health['mail'] === 'log')<span class="tag tag--muted">emails go to the log file</span>@endif</dd>
        </dl>
    </section>
</div>

<div class="split">
    <section class="section panel">
        <h2 class="panel__title">Most played</h2>
        @if ($topTracks->isEmpty())
            <p class="muted">No plays recorded yet.</p>
        @else
            <ol class="rank">
                @foreach ($topTracks as $i => $t)
                    <li class="rank__item"><span class="rank__n">{{ $i + 1 }}</span><a class="rank__name" href="{{ route('admin.tracks.edit', $t) }}">{{ $t->title }} <span class="muted">— {{ $t->artistNames() }}</span></a><span class="rank__val mono">{{ $t->play_count }}</span></li>
                @endforeach
            </ol>
        @endif
    </section>
    <section class="section panel">
        <h2 class="panel__title">Recent imports</h2>
        @include('admin._logs-table', ['logs' => $logs])
        <a href="{{ route('admin.import') }}" class="btn btn--primary btn--sm">@icon('upload') Import music</a>
    </section>
</div>
@endsection
