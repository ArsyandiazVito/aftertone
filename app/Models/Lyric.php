<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lyric extends Model
{
    protected $fillable = ['track_id', 'type', 'content', 'source'];

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /** Heuristic: content containing [mm:ss] timestamps is LRC. */
    public static function detectType(string $content): string
    {
        return preg_match('/^\s*\[\d{1,3}:\d{1,2}(?:[.:]\d{1,3})?\]/m', $content) ? 'lrc' : 'plain';
    }
}
