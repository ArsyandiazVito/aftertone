<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Listen extends Model
{
    protected $fillable = ['user_id', 'track_id', 'session_key', 'started_at', 'listened_seconds', 'counted', 'completed'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'listened_seconds' => 'float',
            'counted' => 'boolean',
            'completed' => 'boolean',
        ];
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
