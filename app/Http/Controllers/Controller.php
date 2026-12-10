<?php

namespace App\Http\Controllers;

use App\Support\Boot;
use Illuminate\Support\Collection;

abstract class Controller
{
    /** Convert tracks into the array shape the player understands. */
    protected function playerTracks(iterable $tracks): array
    {
        $liked = auth()->check() ? Boot::likedIds(auth()->user()) : [];

        return collect($tracks)->map(fn ($t) => $t->toPlayer($liked))->values()->all();
    }

    protected function liked(): array
    {
        return auth()->check() ? Boot::likedIds(auth()->user()) : [];
    }

    protected function flash(string $message): void
    {
        session()->flash('status', $message);
    }

    protected function collect(mixed $items): Collection
    {
        return collect($items);
    }
}
