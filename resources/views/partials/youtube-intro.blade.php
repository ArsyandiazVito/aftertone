<div class="yt-intro">
    <div class="empty__icon">@icon('video')</div>
    <h3 class="empty__title">{{ $canSearch ? 'Search YouTube' : 'Play from YouTube' }}</h3>
    <p class="empty__text">
        @if ($canSearch)
            Type a song or artist and press Enter, or paste a YouTube link. Anything you play, like or add to a playlist is saved to AFTERTONE like any other song.
        @else
            Paste a YouTube link (youtube.com or youtu.be) to play it here.
            @if (auth()->user()->isAdmin())
                To search YouTube by title, add a YouTube API key in <a href="{{ route('admin.settings') }}#youtube">Admin → Site settings</a>.
            @else
                Searching by title becomes available once an admin adds a YouTube API key.
            @endif
        @endif
    </p>
    <p class="fineprint">Videos play in YouTube's own player, which stays visible while a YouTube song is playing. Ads may appear.</p>
</div>
