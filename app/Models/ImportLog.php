<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportLog extends Model
{
    protected $fillable = ['user_id', 'source', 'status', 'added', 'updated', 'skipped', 'duplicates', 'failed', 'messages', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return [
            'messages' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
