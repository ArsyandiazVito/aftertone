@php
    $seed = $seed ?? ($label ?? 'aftertone');
    $mosaic = array_values(array_filter($mosaic ?? []));
@endphp
<div class="cover {{ $class ?? '' }} {{ ! empty($round) ? 'cover--round' : '' }}" style="--h: {{ Html::hue($seed) }}">
    @if (! empty($src))
        <img src="{{ $src }}" alt="" loading="lazy" decoding="async">
    @elseif (count($mosaic) >= 4)
        <div class="cover__mosaic">
            @foreach (array_slice($mosaic, 0, 4) as $m)<img src="{{ $m }}" alt="" loading="lazy" decoding="async">@endforeach
        </div>
    @elseif (count($mosaic) > 0)
        <img src="{{ $mosaic[0] }}" alt="" loading="lazy" decoding="async">
    @else
        <div class="cover__ph"><span>{{ Html::initials($label ?? '') }}</span></div>
    @endif
</div>
