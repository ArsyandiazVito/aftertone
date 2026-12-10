<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') · AFTERTONE</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="auth" style="display:grid;place-items:center;min-height:100dvh">
    <div class="auth__bg" aria-hidden="true"><div class="grain"></div></div>
    <main style="position:relative;z-index:1;text-align:center;padding:24px;max-width:560px">
        <p class="eyebrow" style="justify-content:center">Error @yield('code')</p>
        <h1 class="display">@yield('headline')</h1>
        <p class="muted" style="margin:18px 0 28px;font-size:16px">@yield('message')</p>
        <a href="/" class="btn btn--primary btn--lg">Back to AFTERTONE</a>
    </main>
</body>
</html>
