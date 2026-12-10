<header class="page-head page-head--admin">
    <p class="eyebrow">@icon('shield', 'ico--xs') Administration</p>
    <h1 class="display display--sm">{{ $heading }}</h1>
</header>
<nav class="admin-nav" aria-label="Admin sections">
    @foreach ([
        'admin.dashboard' => ['Overview', 'activity'],
        'admin.tracks.index' => ['Tracks', 'music'],
        'admin.import' => ['Import & upload', 'upload'],
        'admin.albums' => ['Albums', 'disc'],
        'admin.artists' => ['Artists', 'user'],
        'admin.genres' => ['Genres', 'tag'],
        'admin.users' => ['Users', 'users'],
        'admin.media' => ['Backgrounds', 'video'],
        'admin.settings' => ['Site settings', 'sliders'],
        'admin.logs' => ['Logs', 'list-music'],
    ] as $route => [$label, $icon])
        <a href="{{ route($route) }}" class="admin-nav__link" @if(request()->routeIs($route) || request()->routeIs(str_replace('.index', '.*', $route))) aria-current="page" @endif>@icon($icon){{ $label }}</a>
    @endforeach
</nav>
