<?php

return [
    // Root folder of the music library. Files are never moved, renamed or modified.
    'music_path' => env('AFTERTONE_MUSIC_PATH') ?: storage_path('app/music'),

    // Generated assets: extracted artwork, avatars, playlist covers, uploaded videos.
    'media_path' => storage_path('app/media'),

    'max_upload_mb' => (int) env('AFTERTONE_MAX_UPLOAD_MB', 200),

    // Largest audio range sent per request (KB). Small parts keep php -S responsive behind a tunnel.
    'stream_chunk_kb' => (int) env('AFTERTONE_STREAM_CHUNK_KB', 2048),

    'allow_registration' => (bool) env('AFTERTONE_ALLOW_REGISTRATION', true),

    'require_email_verification' => (bool) env('AFTERTONE_REQUIRE_EMAIL_VERIFICATION', false),

    // The first registered account becomes admin when no admin exists (for hosts without SSH).
    'first_user_admin' => (bool) env('AFTERTONE_FIRST_USER_ADMIN', true),

    // YouTube Data API v3 key for searching YouTube (can also be set in Admin → Site settings).
    'youtube_key' => env('YOUTUBE_API_KEY'),

    'ffprobe' => env('AFTERTONE_FFPROBE'),
    'ffmpeg' => env('AFTERTONE_FFMPEG'),

    // Extensions the scanner picks up.
    'audio_extensions' => ['mp3', 'mpeg', 'mpga', 'm4a', 'aac', 'mp4', 'ogg', 'oga', 'opus', 'flac', 'wav', 'webm', 'wma', 'aiff', 'aif'],

    // Formats modern browsers can play natively.
    'playable_formats' => ['mp3', 'aac', 'm4a', 'mp4', 'ogg', 'opus', 'flac', 'wav', 'webm'],

    // When the same song exists in several formats, the first in this list stays visible.
    'format_preference' => ['mp3', 'aac', 'm4a', 'mp4', 'ogg', 'opus', 'webm', 'flac', 'wav'],

    // A play counts as a "stream" after this many seconds (or 50% for short tracks).
    'listen_threshold_seconds' => 30,

    // Background video slots.
    'video_slots' => [
        'login' => ['label' => 'Login — The Midnight Frequency'],
        'register' => ['label' => 'Register — A New Frequency'],
        'home' => ['label' => 'Home — The Sound Universe'],
        'search' => ['label' => 'Search — Into the Frequencies'],
    ],
];
