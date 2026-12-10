@extends('layouts.app')
@section('title', 'Import · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Import & upload'])

<div class="split split--wide">
    <section class="panel">
        <h2 class="panel__title">@icon('upload') Upload files</h2>
        <p class="muted">MP3, M4A, OGG, OPUS, FLAC or WAV · up to {{ $maxMb }} MB each (server limit: {{ $phpMax }}). Files are stored in <code>uploads/</code> inside the library and imported immediately.</p>
        <div class="dropzone" data-uploader="{{ route('admin.import.upload') }}" tabindex="0" role="button" aria-label="Choose audio files to upload">
            <input type="file" multiple accept=".mp3,.mpeg,.m4a,.aac,.ogg,.oga,.opus,.flac,.wav,.webm,audio/*" hidden data-uploader-input>
            @icon('music', 'dropzone__icon')
            <strong>Drop audio files here</strong>
            <span>or click to browse</span>
        </div>
        <ul class="upload-list" data-upload-list></ul>
    </section>

    <section class="panel">
        <h2 class="panel__title">@icon('folder') Scan the library folder</h2>
        <p class="muted">Copy music into <code class="break">{{ $root }}</code> (FTP, file manager or USB), then scan. Already-imported files are recognised by their SHA-1 hash, so scanning again never creates duplicates. Original files are only read — never moved, renamed or modified.</p>
        <form method="POST" action="{{ route('admin.import.scan') }}" class="form" data-scan-form>
            @csrf
            <label class="field @error('folder') has-error @enderror">
                <span class="field__label">Folder</span>
                <select name="folder">
                    @foreach ($folders as $f)
                        <option value="{{ $f }}">{{ $f === '' ? 'Entire library' : $f }}</option>
                    @endforeach
                </select>
                @error('folder')<span class="field__error">{{ $message }}</span>@enderror
            </label>
            <label class="switch"><input type="checkbox" name="refresh" value="1"><span class="switch__ui"></span><span>Re-read tags of already-imported songs <em class="muted">— updates titles/artists/albums after you fix tags; likes, playlists and history stay. Tracks you edited by hand (locked) are skipped.</em></span></label>
            <label class="switch"><input type="checkbox" name="background" value="1"><span class="switch__ui"></span><span>Run in the background <em class="muted">— needs <code>php artisan queue:work</code> running</em></span></label>
            <div class="form__actions">
                <button class="btn btn--primary" type="submit">@icon('refresh') Scan now</button>
            </div>
        </form>
        <details class="details">
            <summary>Large library or slow hosting?</summary>
            <p>Run the scan from a terminal instead — no time limits:</p>
            <pre class="code">php artisan aftertone:scan
php artisan aftertone:scan "Some Folder"
php artisan aftertone:scan --refresh</pre>
            <p>Formats browsers can't play (WMA, ALAC, AIFF) are flagged. With ffmpeg installed you can create playable MP3 copies (originals untouched):</p>
            <pre class="code">php artisan aftertone:transcode
php artisan aftertone:transcode --lossless   # also FLAC/WAV → MP3 320k</pre>
        </details>
    </section>
</div>

<section class="panel">
    <h2 class="panel__title">Recent imports</h2>
    @include('admin._logs-table', ['logs' => $logs])
</section>
@endsection
