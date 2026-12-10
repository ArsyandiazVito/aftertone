@php($partial = request()->hasHeader('X-Aftertone-Partial'))
@if ($partial)
<title>@yield('title', 'AFTERTONE') · AFTERTONE</title>
@include('layouts.page')
@else
@php($me = auth()->user())
@php($prefs = $me->prefs())
@php($accents = \App\Models\UserSetting::ACCENTS)
<!DOCTYPE html>
<html lang="en" class="theme-{{ $prefs['theme'] }} {{ $prefs['motion'] === 'reduced' ? 'reduce-motion' : '' }}" style="--accent: {{ $accents[$prefs['accent']] ?? '#9B5CFF' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#09090F">
    <title>@yield('title', 'AFTERTONE') · AFTERTONE</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@300..700&family=Geist+Mono:wght@400;500&family=Instrument+Serif:ital@0;1&display=swap">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}?v={{ @filemtime(public_path('assets/app.css')) }}">
</head>
<body class="{{ $prefs['sidebar_collapsed'] ? 'sidebar-collapsed' : '' }}">
@include('partials.icons')
<a class="skip-link" href="#main">Skip to content</a>

<div class="app" id="app">
    {{-- ───────── Sidebar ───────── --}}
    <aside class="sidebar" id="sidebar" aria-label="Main navigation">
        <div class="sidebar__brand">
            <a href="{{ route('home') }}" class="brand" aria-label="AFTERTONE home">
                @icon('logo', 'brand__mark')
                <span class="brand__word">AFTERTONE</span>
            </a>
            <button class="icon-btn sidebar__toggle" data-action="toggle-sidebar" aria-label="Collapse sidebar" title="Collapse sidebar">@icon('panel')</button>
        </div>

        <nav class="nav">
            <a href="{{ route('home') }}" class="nav__link" data-nav="home">@icon('home')<span>Home</span></a>
            <a href="{{ route('search') }}" class="nav__link" data-nav="search">@icon('search')<span>Search</span></a>
            <a href="{{ route('discover') }}" class="nav__link" data-nav="discover">@icon('compass')<span>Discover</span></a>
        </nav>

        <div class="nav__label"><span>Your collection</span></div>
        <nav class="nav">
            <a href="{{ route('library') }}" class="nav__link" data-nav="library">@icon('library')<span>Your Library</span></a>
            <a href="{{ route('liked') }}" class="nav__link" data-nav="liked">@icon('heart')<span>Liked Songs</span></a>
            <a href="{{ route('recent') }}" class="nav__link" data-nav="recent">@icon('clock')<span>Recently Played</span></a>
            <a href="{{ route('playlists.index') }}" class="nav__link" data-nav="playlists">@icon('list-music')<span>Playlists</span></a>
            <a href="{{ route('stats') }}" class="nav__link" data-nav="stats">@icon('chart')<span>Listening Stats</span></a>
            <a href="{{ route('settings') }}" class="nav__link" data-nav="settings">@icon('sliders')<span>Settings</span></a>
            @if ($me->isAdmin())
                <a href="{{ route('admin.dashboard') }}" class="nav__link" data-nav="admin">@icon('shield')<span>Admin</span></a>
            @endif
        </nav>

        <div class="sidebar__playlists">
            <div class="nav__label">
                <span>Playlists</span>
                <button class="icon-btn icon-btn--sm" data-action="new-playlist" aria-label="New playlist" title="New playlist">@icon('plus')</button>
            </div>
            <ul class="pl-list" id="sidebar-playlists">
                @foreach ($me->playlists()->orderBy('name')->get(['id', 'name', 'is_public']) as $pl)
                    <li><a href="{{ route('playlists.show', $pl) }}" class="pl-list__link" data-playlist-link="{{ $pl->id }}">@icon($pl->is_public ? 'globe' : 'lock', 'ico--xs')<span>{{ $pl->name }}</span></a></li>
                @endforeach
            </ul>
        </div>
    </aside>

    {{-- ───────── Main ───────── --}}
    <main class="main" id="main" tabindex="-1">
        <div class="bg-stage" id="bg-stage" aria-hidden="true"></div>
        <header class="topbar" id="topbar">
            <div class="topbar__nav">
                <button class="icon-btn icon-btn--ghost" data-action="history-back" aria-label="Go back">@icon('left')</button>
                <button class="icon-btn icon-btn--ghost" data-action="history-forward" aria-label="Go forward">@icon('right')</button>
            </div>
            <div class="topbar__slot" id="topbar-slot"></div>
            <div class="topbar__user">
                <button class="avatar-btn" data-action="user-menu" aria-haspopup="menu" aria-expanded="false" aria-label="Account menu">
                    @if ($me->avatarUrl())
                        <img src="{{ $me->avatarUrl() }}" alt="" class="avatar">
                    @else
                        <span class="avatar avatar--initials">{{ $me->initials() }}</span>
                    @endif
                </button>
                <div class="menu menu--user" id="user-menu" role="menu" hidden>
                    <div class="menu__head"><strong>{{ $me->name }}</strong><span>{{ $me->email }}</span></div>
                    <a href="{{ route('settings') }}#profile" role="menuitem" class="menu__item">@icon('user')Profile</a>
                    <a href="{{ route('settings') }}" role="menuitem" class="menu__item">@icon('sliders')Settings</a>
                    <a href="{{ route('stats') }}" role="menuitem" class="menu__item">@icon('chart')Listening stats</a>
                    <a href="{{ route('rewind') }}" role="menuitem" class="menu__item">@icon('rewind')AFTERTONE Rewind</a>
                    @if ($me->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" role="menuitem" class="menu__item">@icon('shield')Admin dashboard</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}" data-full>
                        @csrf
                        <button type="submit" role="menuitem" class="menu__item menu__item--danger">@icon('logout')Sign out</button>
                    </form>
                </div>
            </div>
        </header>
        @include('layouts.page')
    </main>

    {{-- ───────── Queue drawer ───────── --}}
    <aside class="queue-panel" id="queue-panel" aria-label="Play queue" hidden>
        <header class="queue-panel__head">
            <h2>Queue</h2>
            <div class="queue-panel__actions">
                <button class="btn btn--ghost btn--sm" data-action="clear-queue">Clear</button>
                <button class="icon-btn" data-action="toggle-queue" aria-label="Close queue">@icon('x')</button>
            </div>
        </header>
        <div class="queue-panel__body" data-queue-view></div>
    </aside>
</div>

{{-- ───────── Player ───────── --}}
<footer class="player is-empty" id="player" aria-label="Music player">
    <div class="player__mobile-progress"><span data-progress-fill></span></div>
    <div class="player__now">
        <button class="player__art" data-action="np-open" aria-label="Open Now Playing">
            <img alt="" data-cover hidden>
            <span class="player__art-ph">@icon('music')</span>
        </button>
        <div class="player__meta" data-action="np-open-mobile">
            <a class="player__title" data-title href="#">Nothing playing</a>
            <div class="player__artists" data-artists>Pick a song to start listening</div>
        </div>
        <button class="icon-btn like-btn" data-action="like-current" aria-label="Like" aria-pressed="false">@icon('heart', 'ico-off')@icon('heart-fill', 'ico-on')</button>
    </div>

    <div class="player__center">
        <div class="player__controls">
            <button class="icon-btn ctl ctl--side" data-action="shuffle" aria-label="Shuffle" aria-pressed="false" title="Shuffle (S)">@icon('shuffle')</button>
            <button class="icon-btn ctl" data-action="prev" aria-label="Previous" title="Previous (Shift+←)">@icon('prev')</button>
            <button class="play-btn" data-action="toggle" aria-label="Play" title="Play / Pause (Space)">
                <span class="play-btn__icon play-btn__icon--play">@icon('play')</span>
                <span class="play-btn__icon play-btn__icon--pause">@icon('pause')</span>
                <span class="play-btn__spinner" aria-hidden="true"></span>
            </button>
            <button class="icon-btn ctl" data-action="next" aria-label="Next" title="Next (Shift+→)">@icon('next')</button>
            <button class="icon-btn ctl ctl--side" data-action="repeat" aria-label="Repeat: off" data-repeat="off" title="Repeat (R)">
                <span class="rep rep--all">@icon('repeat')</span><span class="rep rep--one">@icon('repeat-1')</span>
            </button>
        </div>
        <div class="timeline">
            <span class="timeline__time" data-current>0:00</span>
            <div class="slider slider--seek" data-slider="seek" role="slider" tabindex="0" aria-label="Seek" aria-valuemin="0" aria-valuemax="0" aria-valuenow="0">
                <div class="slider__track"><div class="slider__buffer" data-buffer></div><div class="slider__fill"></div></div>
                <div class="slider__thumb"></div>
                <div class="slider__tip" data-tip>0:00</div>
            </div>
            <span class="timeline__time" data-duration>0:00</span>
        </div>
    </div>

    <div class="player__right">
        <button class="icon-btn" data-action="lyrics" aria-label="Lyrics" title="Lyrics">@icon('mic')</button>
        <button class="icon-btn" data-action="toggle-queue" aria-label="Queue" aria-pressed="false" title="Queue (Q)">@icon('queue')</button>
        <div class="volume">
            <button class="icon-btn" data-action="mute" aria-label="Mute" title="Mute (M)">
                <span class="vol vol--high">@icon('volume')</span><span class="vol vol--low">@icon('volume-low')</span><span class="vol vol--mute">@icon('volume-x')</span>
            </button>
            <div class="slider slider--volume" data-slider="volume" role="slider" tabindex="0" aria-label="Volume" aria-valuemin="0" aria-valuemax="100" aria-valuenow="80">
                <div class="slider__track"><div class="slider__fill"></div></div>
                <div class="slider__thumb"></div>
            </div>
        </div>
        <button class="icon-btn" data-action="np-open" aria-label="Full screen player" title="Now Playing (F)">@icon('expand')</button>
    </div>
    <button class="icon-btn player__mobile-play" data-action="toggle" aria-label="Play">
        <span class="play-btn__icon play-btn__icon--play">@icon('play')</span>
        <span class="play-btn__icon play-btn__icon--pause">@icon('pause')</span>
    </button>
</footer>

{{-- ───────── Mobile navigation ───────── --}}
<nav class="mobile-nav" aria-label="Mobile navigation">
    <a href="{{ route('home') }}" data-nav="home">@icon('home')<span>Home</span></a>
    <a href="{{ route('search') }}" data-nav="search">@icon('search')<span>Search</span></a>
    <a href="{{ route('discover') }}" data-nav="discover">@icon('compass')<span>Discover</span></a>
    <a href="{{ route('library') }}" data-nav="library">@icon('library')<span>Library</span></a>
    <a href="{{ route('settings') }}" data-nav="settings">@icon('sliders')<span>Settings</span></a>
</nav>

{{-- ───────── Now Playing ───────── --}}
<section class="np" id="np" aria-label="Now playing" aria-modal="true" role="dialog" hidden>
    <div class="np__backdrop" aria-hidden="true">
        <img class="np__blur" data-np-blur alt="">
        <canvas class="np__viz" id="np-viz"></canvas>
        <div class="np__grain"></div>
    </div>
    <header class="np__top">
        <button class="icon-btn" data-action="np-close" aria-label="Close Now Playing">@icon('down')</button>
        <div class="np__context"><span class="eyebrow">Now playing</span><strong data-np-context>—</strong></div>
        <button class="icon-btn" data-action="track-menu-current" aria-label="More options">@icon('more')</button>
    </header>
    <div class="np__body">
        <div class="np__stage">
            <div class="np__art">
                <img data-np-art alt="">
                <div class="np__art-ph">@icon('disc')</div>
            </div>
        </div>
        <div class="np__side">
            <div class="tabs" role="tablist">
                <button class="tab" role="tab" data-np-tab="lyrics" aria-selected="true">Lyrics</button>
                <button class="tab" role="tab" data-np-tab="queue" aria-selected="false">Up next</button>
                <button class="tab" role="tab" data-np-tab="info" aria-selected="false">Track info</button>
            </div>
            <div class="np__panel" data-np-panel="lyrics"><div class="lyrics" id="lyrics"></div></div>
            <div class="np__panel" data-np-panel="queue" hidden><div data-queue-view></div></div>
            <div class="np__panel" data-np-panel="info" hidden><dl class="info-list" id="np-info"></dl></div>
        </div>
    </div>
    <footer class="np__controls">
        <div class="np__meta">
            <div>
                <h2 class="np__title" data-np-title>—</h2>
                <div class="np__artists" data-np-artists></div>
            </div>
            <button class="icon-btn icon-btn--lg like-btn" data-action="like-current" aria-label="Like" aria-pressed="false">@icon('heart', 'ico-off')@icon('heart-fill', 'ico-on')</button>
        </div>
        <div class="timeline timeline--np">
            <span class="timeline__time" data-current>0:00</span>
            <div class="slider slider--seek" data-slider="seek" role="slider" tabindex="0" aria-label="Seek" aria-valuemin="0" aria-valuemax="0" aria-valuenow="0">
                <div class="slider__track"><div class="slider__buffer" data-buffer></div><div class="slider__fill"></div></div>
                <div class="slider__thumb"></div>
                <div class="slider__tip" data-tip>0:00</div>
            </div>
            <span class="timeline__time" data-duration>0:00</span>
        </div>
        <div class="np__buttons">
            <button class="icon-btn ctl" data-action="shuffle" aria-label="Shuffle" aria-pressed="false">@icon('shuffle')</button>
            <button class="icon-btn icon-btn--lg ctl" data-action="prev" aria-label="Previous">@icon('prev')</button>
            <button class="play-btn play-btn--xl" data-action="toggle" aria-label="Play">
                <span class="play-btn__icon play-btn__icon--play">@icon('play')</span>
                <span class="play-btn__icon play-btn__icon--pause">@icon('pause')</span>
                <span class="play-btn__spinner" aria-hidden="true"></span>
            </button>
            <button class="icon-btn icon-btn--lg ctl" data-action="next" aria-label="Next">@icon('next')</button>
            <button class="icon-btn ctl" data-action="repeat" aria-label="Repeat: off" data-repeat="off">
                <span class="rep rep--all">@icon('repeat')</span><span class="rep rep--one">@icon('repeat-1')</span>
            </button>
        </div>
        <div class="np__volume volume">
            <button class="icon-btn" data-action="mute" aria-label="Mute">
                <span class="vol vol--high">@icon('volume')</span><span class="vol vol--low">@icon('volume-low')</span><span class="vol vol--mute">@icon('volume-x')</span>
            </button>
            <div class="slider slider--volume" data-slider="volume" role="slider" tabindex="0" aria-label="Volume" aria-valuemin="0" aria-valuemax="100" aria-valuenow="80">
                <div class="slider__track"><div class="slider__fill"></div></div>
                <div class="slider__thumb"></div>
            </div>
            <button class="icon-btn" data-action="toggle-visualizer" aria-label="Toggle visualizer" aria-pressed="false" title="Visualizer">@icon('wave')</button>
        </div>
        <div class="np__extra">
            <button class="icon-btn" data-action="lyrics">@icon('mic') Lyrics</button>
            <button class="icon-btn" data-action="toggle-queue">@icon('queue') Up next</button>
        </div>
    </footer>
</section>

{{-- ───────── YouTube player (official embed, stays visible while a YouTube song plays) ───────── --}}
<div class="yt-dock" id="yt-dock" hidden>
    <div class="yt-dock__bar">
        @icon('video', 'ico--xs')<span>YouTube</span>
        <button class="icon-btn icon-btn--sm" data-action="np-open" aria-label="Open Now Playing" title="Now Playing">@icon('expand')</button>
        <button class="icon-btn icon-btn--sm" data-action="yt-close" aria-label="Pause and hide the video" title="Pause and hide">@icon('x')</button>
    </div>
    <div class="yt-dock__frame"><div id="yt-player"></div></div>
</div>

{{-- ───────── Floating UI ───────── --}}
<div class="menu menu--context" id="ctx-menu" role="menu" hidden></div>

<dialog class="dialog" id="dlg-playlist">
    <form method="dialog" class="dialog__card" data-new-playlist-form>
        <header class="dialog__head">
            <h2>New playlist</h2>
            <button class="icon-btn" value="cancel" aria-label="Close">@icon('x')</button>
        </header>
        <label class="field">
            <span class="field__label">Name</span>
            <input type="text" name="name" maxlength="120" placeholder="Late night frequencies" required autocomplete="off">
        </label>
        <label class="field">
            <span class="field__label">Description <em>(optional)</em></span>
            <textarea name="description" rows="2" maxlength="500"></textarea>
        </label>
        <label class="switch"><input type="checkbox" name="is_public" value="1"><span class="switch__ui"></span><span>Public — anyone signed in can find and play it</span></label>
        <p class="field__error" data-error hidden></p>
        <footer class="dialog__foot">
            <button class="btn btn--ghost" value="cancel" formnovalidate>Cancel</button>
            <button class="btn btn--primary" value="create" type="submit">Create</button>
        </footer>
    </form>
</dialog>

<div class="toasts" id="toasts" role="status" aria-live="polite"></div>
<audio id="audio" preload="metadata"></audio>

<script type="application/json" id="boot">{!! Html::json(\App\Support\Boot::payload($me)) !!}</script>
<script src="{{ asset('assets/app.js') }}?v={{ @filemtime(public_path('assets/app.js')) }}" defer></script>
</body>
</html>
@endif
