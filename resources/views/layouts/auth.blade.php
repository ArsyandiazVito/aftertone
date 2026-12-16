<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#09090F">
    <title>@yield('title') · AFTERTONE</title>
    <meta name="description" content="Self-hosted music streaming web app built with Laravel 12: playlists, HTTP Range streaming and an admin panel.">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="AFTERTONE">
    <meta property="og:title" content="AFTERTONE — Music streaming web app">
    <meta property="og:description" content="Self-hosted music streaming web app built with Laravel 12: playlists, HTTP Range streaming and an admin panel.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('assets/og.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@300..700&family=Geist+Mono:wght@400;500&family=Instrument+Serif:ital@0;1&display=swap">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}?v={{ @filemtime(public_path('assets/app.css')) }}">
</head>
<body class="auth auth--@yield('variant', 'login')">
@include('partials.icons')
<div class="auth__bg" aria-hidden="true">
    @if (! empty($bg))
        @if (! empty($bg['poster']))
            <img class="auth__poster" src="{{ $bg['poster'] }}" alt="">
        @endif
        @if (! empty($bg['video']))
            <video class="auth__video" autoplay muted loop playsinline preload="auto" @if(! empty($bg['poster'])) poster="{{ $bg['poster'] }}" @endif data-bg-video>
                <source src="{{ $bg['video'] }}" type="video/mp4">
            </video>
        @endif
    @endif
    <div class="auth__shade"></div>
    <div class="grain"></div>
</div>

<div class="auth__layout">
    <header class="auth__brand">
        <a href="{{ route('login') }}" class="brand brand--lg">@icon('logo', 'brand__mark')<span class="brand__word">AFTERTONE</span></a>
    </header>

    <section class="auth__story">
        <p class="eyebrow">@yield('eyebrow')</p>
        <h1 class="display">@yield('headline')</h1>
        <p class="auth__tagline">Every Sound Leaves Something Behind.</p>
    </section>

    <section class="auth__panel glass">
        @if (session('status'))
            <div class="notice notice--ok" role="status">@icon('check'){{ session('status') }}</div>
        @endif
        @yield('content')
    </section>

    <footer class="auth__foot">
        <span>© {{ date('Y') }} AFTERTONE</span>
        <span class="auth__freq">@yield('frequency', '88.0 MHz') · self-hosted</span>
    </footer>
</div>

<script>
    // Respect reduced-motion and save-data: keep the poster, skip the video.
    (function () {
        var v = document.querySelector('[data-bg-video]');
        if (!v) return;
        var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var save = navigator.connection && navigator.connection.saveData;
        if (reduce || save) { v.removeAttribute('autoplay'); v.pause(); v.remove(); return; }
        v.addEventListener('playing', function () { document.body.classList.add('video-ready'); });
        v.addEventListener('error', function () { v.remove(); }, true);
        var p = v.play(); if (p && p.catch) p.catch(function () {});
    })();
    // Simple submit feedback
    document.querySelectorAll('form[data-loading]').forEach(function (f) {
        f.addEventListener('submit', function () {
            var b = f.querySelector('[type=submit]');
            if (b) { b.classList.add('is-loading'); b.setAttribute('aria-busy', 'true'); }
        });
    });
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = btn.parentElement.querySelector('input');
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            btn.textContent = show ? 'Hide' : 'Show';
        });
    });
</script>
</body>
</html>
