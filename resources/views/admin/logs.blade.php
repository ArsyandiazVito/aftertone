@extends('layouts.app')
@section('title', 'Logs · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Logs'])

<section class="panel">
    <h2 class="panel__title">Import logs</h2>
    @include('admin._logs-table', ['logs' => $imports])
    <nav class="pager">
        @if ($imports->previousPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $imports->previousPageUrl() }}">← Newer</a>@endif
        @if ($imports->nextPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $imports->nextPageUrl() }}">Older →</a>@endif
    </nav>
</section>

<section class="panel">
    <h2 class="panel__title">Application errors</h2>
    <p class="muted">Latest entries from <code>storage/logs/laravel.log</code> (headlines only — stack traces stay on the server).</p>
    @if (empty($appErrors))
        <p class="muted">Nothing logged. 🎧</p>
    @else
        <ul class="log-lines">
            @foreach ($appErrors as $e)
                <li class="log-line log-line--{{ $e['level'] }}"><span class="mono muted">{{ $e['at'] }}</span><span class="tag">{{ $e['level'] }}</span><span class="break">{{ $e['message'] }}</span></li>
            @endforeach
        </ul>
    @endif
</section>
@endsection
