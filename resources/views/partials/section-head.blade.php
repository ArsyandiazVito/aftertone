<header class="section-head">
    @isset($idx)<span class="section-head__idx">{{ $idx }}</span>@endisset
    <div class="section-head__text">
        <h2 class="section-head__title">{{ $title }}</h2>
        @isset($sub)<p class="section-head__sub">{{ $sub }}</p>@endisset
    </div>
    @isset($link)<a href="{{ $link }}" class="section-head__more">{{ $linkLabel ?? 'Show all' }}@icon('right', 'ico--xs')</a>@endisset
</header>
