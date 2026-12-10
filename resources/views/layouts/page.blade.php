@php($__u = auth()->user())
<div id="page" class="page @yield('page_class')"
     data-title="@yield('title', 'AFTERTONE') · AFTERTONE"
     data-nav="@yield('nav')"
     data-bg="{{ isset($bg) && $bg ? Html::json($bg) : '' }}"
     @if ($__u)
     data-prefs="{{ Html::json($__u->prefs()) }}"
     data-playlists="{{ Html::json($__u->playlists()->orderBy('name')->get(['id', 'name', 'is_public'])->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'is_public' => (bool) $p->is_public])) }}"
     @endif
     @if (session('status')) data-flash="{{ session('status') }}" @endif>
    @yield('content')
</div>
