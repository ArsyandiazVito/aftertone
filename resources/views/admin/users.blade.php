@extends('layouts.app')
@section('title', 'Users · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Users'])

<form method="GET" class="inline-search">@icon('search')<input type="search" name="q" value="{{ $q }}" placeholder="Name or email"></form>

<div class="table-wrap">
    <table class="table">
        <thead><tr><th>User</th><th>Role</th><th>Status</th><th class="num">Playlists</th><th class="num">Sessions</th><th>Joined</th><th></th></tr></thead>
        <tbody>
        @foreach ($users as $u)
            <tr>
                <td><strong>{{ $u->name }}</strong><br><span class="muted">{{ $u->email }}</span></td>
                <td>@if ($u->isAdmin())<span class="tag tag--accent">admin</span>@else<span class="tag tag--muted">listener</span>@endif</td>
                <td>
                    @if ($u->isSuspended())<span class="tag tag--bad">suspended</span>
                    @elseif (! $u->email_verified_at && config('aftertone.require_email_verification'))<span class="tag tag--warn">unverified</span>
                    @else<span class="tag tag--ok">active</span>@endif
                </td>
                <td class="num">{{ $u->playlists_count }}</td>
                <td class="num">{{ $u->listens_count }}</td>
                <td class="muted">{{ $u->created_at?->format('d M Y') }}</td>
                <td class="right">
                    @if ((int) $u->id !== (int) auth()->id())
                        <form method="POST" action="{{ route('admin.users.update', $u) }}" class="inline-form inline-form--tight">
                            @csrf @method('PUT')
                            <select name="action" aria-label="Action for {{ $u->name }}">
                                @if ($u->isAdmin())<option value="make_user">Make listener</option>@else<option value="make_admin">Make admin</option>@endif
                                @if ($u->isSuspended())<option value="reactivate">Reactivate</option>@else<option value="suspend">Suspend</option>@endif
                                @if (! $u->email_verified_at)<option value="verify">Mark email verified</option>@endif
                            </select>
                            <button class="btn btn--ghost btn--sm" type="submit">Apply</button>
                        </form>
                    @else
                        <span class="muted">you</span>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<nav class="pager">
    @if ($users->previousPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $users->previousPageUrl() }}">← Previous</a>@endif
    <span class="muted">Page {{ $users->currentPage() }} of {{ $users->lastPage() }}</span>
    @if ($users->nextPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $users->nextPageUrl() }}">Next →</a>@endif
</nav>
@endsection
