@extends('layouts.app')
@section('title', 'Backgrounds · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Background videos'])
<p class="muted">Each page loads only its own video, muted and looping, with the poster as a fallback. Listeners can turn videos off in Settings; reduced-motion users always get the still poster.</p>

<div class="media-grid">
    @foreach ($slots as $slot => $info)
        <form method="POST" action="{{ route('admin.media.update', $slot) }}" enctype="multipart/form-data" class="panel media-card">
            @csrf
            <div class="media-card__preview">
                @if ($info['resolved'] && $info['resolved']['video'])
                    <video src="{{ $info['resolved']['video'] }}" @if($info['resolved']['poster']) poster="{{ $info['resolved']['poster'] }}" @endif muted loop playsinline preload="none" data-hover-play></video>
                @elseif ($info['resolved'] && $info['resolved']['poster'])
                    <img src="{{ $info['resolved']['poster'] }}" alt="">
                @else
                    <div class="media-card__none">{{ $info['asset'] && ! $info['asset']->enabled ? 'Disabled — static gradient' : 'No video — static gradient' }}</div>
                @endif
            </div>
            <h2 class="panel__title">{{ $info['label'] }}</h2>
            <p class="muted mono">{{ $info['asset']?->video_path ? 'Custom: public/videos/custom/'.$info['asset']->video_path : 'Bundled: public/videos/'.$slot.'.mp4' }}</p>
            <label class="field"><span class="field__label">Replace video (MP4/WebM, ≤ 50 MB)</span><input type="file" name="video" accept="video/mp4,video/webm"></label>
            <label class="field"><span class="field__label">Poster image</span><input type="file" name="poster" accept="image/jpeg,image/png,image/webp"></label>
            <label class="switch"><input type="checkbox" name="enabled" value="1" @checked(! $info['asset'] || $info['asset']->enabled)><span class="switch__ui"></span><span>Enabled</span></label>
            @if ($info['asset']?->video_path || $info['asset']?->poster_path)
                <label class="check"><input type="checkbox" name="reset" value="1"><span class="check__box">@icon('check')</span><span>Revert to bundled video</span></label>
            @endif
            <div class="form__actions"><button class="btn btn--primary btn--sm" type="submit">Save</button></div>
        </form>
    @endforeach
</div>
@endsection
