<div class="empty {{ $class ?? '' }}">
    <div class="empty__icon">@icon($icon ?? 'disc')</div>
    <h3 class="empty__title">{{ $title }}</h3>
    @isset($text)<p class="empty__text">{{ $text }}</p>@endisset
    @isset($action)
        <a href="{{ $action['url'] }}" class="btn btn--primary">{{ $action['label'] }}</a>
    @endisset
</div>
