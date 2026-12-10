@if ($logs->isEmpty())
    <p class="muted">No imports yet.</p>
@else
<div class="table-wrap">
    <table class="table table--compact">
        <thead><tr><th>#</th><th>Source</th><th>Status</th><th class="num">Added</th><th class="num">Alt.</th><th class="num">Failed</th><th>When</th></tr></thead>
        <tbody>
        @foreach ($logs as $log)
            <tr>
                <td><a href="{{ route('admin.logs.show', $log) }}">#{{ $log->id }}</a></td>
                <td>{{ $log->source }}</td>
                <td><span class="tag {{ $log->status === 'completed' ? 'tag--ok' : (str_contains($log->status, 'error') || $log->status === 'failed' ? 'tag--bad' : '') }}">{{ str_replace('_', ' ', $log->status) }}</span></td>
                <td class="num">{{ $log->added }}</td>
                <td class="num">{{ $log->duplicates }}</td>
                <td class="num">{{ $log->failed }}</td>
                <td class="muted">{{ $log->created_at?->diffForHumans() }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
