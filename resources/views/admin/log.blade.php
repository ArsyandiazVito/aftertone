@extends('layouts.app')
@section('title', 'Import #'.$log->id.' · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Import #'.$log->id])

<div class="stat-grid">
    <div class="stat"><span class="stat__label">Status</span><strong class="stat__value stat__value--sm">{{ str_replace('_', ' ', $log->status) }}</strong><span class="stat__foot">{{ $log->source }} · {{ $log->user?->name ?? 'system' }}</span></div>
    <div class="stat"><span class="stat__label">Added</span><strong class="stat__value">{{ $log->added }}</strong></div>
    <div class="stat"><span class="stat__label">Alternate versions</span><strong class="stat__value">{{ $log->duplicates }}</strong></div>
    <div class="stat"><span class="stat__label">Unchanged</span><strong class="stat__value">{{ $log->skipped }}</strong><span class="stat__foot">{{ $log->updated }} updated</span></div>
    <div class="stat {{ $log->failed ? 'stat--warn' : '' }}"><span class="stat__label">Failed</span><strong class="stat__value">{{ $log->failed }}</strong></div>
</div>

<section class="panel">
    <h2 class="panel__title">Messages</h2>
    <p class="muted">
        Started {{ $log->started_at?->format('d M Y H:i:s') ?? '—' }} · finished {{ $log->finished_at?->format('H:i:s') ?? 'still running / queued' }}
        @if ($log->status === 'queued' || $log->status === 'running') · <a href="{{ route('admin.logs.show', $log) }}">refresh</a>@endif
    </p>
    @if (empty($log->messages))
        <p class="muted">No messages.</p>
    @else
        <ul class="log-lines">
            @foreach ($log->messages as $m)
                <li class="log-line log-line--{{ $m['level'] }}"><span class="tag">{{ $m['level'] }}</span><span class="break">{{ $m['message'] }}</span></li>
            @endforeach
        </ul>
    @endif
    <div class="form__actions">
        <a href="{{ route('admin.tracks.index', ['filter' => 'review']) }}" class="btn btn--outline btn--sm">Review flagged tracks</a>
        <a href="{{ route('admin.import') }}" class="btn btn--ghost btn--sm">Back to import</a>
    </div>
</section>
@endsection
