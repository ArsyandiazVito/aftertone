<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MediaAsset extends Model
{
    protected $fillable = ['slot', 'video_path', 'poster_path', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    /**
     * Resolve the background for a slot. Admin uploads win; otherwise the
     * bundled videos in public/videos are used. Returns null when nothing
     * usable exists so the view can fall back to a static gradient.
     */
    public static function background(string $slot): ?array
    {
        try {
            $asset = static::where('slot', $slot)->first();
        } catch (\Throwable) {
            $asset = null;
        }

        if ($asset && ! $asset->enabled) {
            return null;
        }

        $video = null;
        $poster = null;

        if ($asset?->video_path) {
            $video = asset('videos/custom/'.$asset->video_path);
        } elseif (is_file(public_path("videos/{$slot}.mp4"))) {
            $video = asset("videos/{$slot}.mp4");
        }

        if ($asset?->poster_path) {
            $poster = asset('videos/custom/'.$asset->poster_path);
        } elseif (is_file(public_path("videos/{$slot}.jpg"))) {
            $poster = asset("videos/{$slot}.jpg");
        }

        if (! $video && ! $poster) {
            return null;
        }

        return ['slot' => $slot, 'video' => $video, 'poster' => $poster];
    }
}
