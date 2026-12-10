<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlaybackState extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'track_id', 'position', 'queue', 'queue_index', 'shuffle', 'repeat', 'volume', 'muted'];

    protected function casts(): array
    {
        return [
            'queue' => 'array',
            'position' => 'float',
            'shuffle' => 'boolean',
            'muted' => 'boolean',
            'volume' => 'integer',
            'queue_index' => 'integer',
        ];
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }
}
