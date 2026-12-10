<?php

namespace App\Services;

use App\Models\Track;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Every number here is calculated from real listen records. */
class ListeningStats
{
    public function summary(User $user, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $base = DB::table('listens')->where('user_id', $user->id);
        if ($from) {
            $base->where('started_at', '>=', $from);
        }
        if ($to) {
            $base->where('started_at', '<', $to);
        }

        $seconds = (float) (clone $base)->sum('listened_seconds');
        $plays = (int) (clone $base)->where('counted', true)->count();
        $unique = (int) (clone $base)->where('counted', true)->distinct()->count('track_id');

        return ['seconds' => $seconds, 'minutes' => (int) floor($seconds / 60), 'plays' => $plays, 'unique' => $unique];
    }

    public function topTracks(User $user, int $limit = 10, ?CarbonInterface $from = null, ?CarbonInterface $to = null)
    {
        $rows = DB::table('listens')
            ->where('user_id', $user->id)->where('counted', true)
            ->when($from, fn ($q) => $q->where('started_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('started_at', '<', $to))
            ->select('track_id', DB::raw('COUNT(*) as plays'), DB::raw('SUM(listened_seconds) as seconds'))
            ->groupBy('track_id')->orderByDesc('plays')->orderByDesc('seconds')->limit($limit)->get();

        $tracks = Track::withPlayerData()->whereIn('id', $rows->pluck('track_id'))->get()->keyBy('id');

        return $rows->filter(fn ($r) => isset($tracks[$r->track_id]))
            ->map(fn ($r) => ['track' => $tracks[$r->track_id], 'plays' => (int) $r->plays, 'seconds' => (float) $r->seconds])
            ->values();
    }

    public function topArtists(User $user, int $limit = 8, ?CarbonInterface $from = null, ?CarbonInterface $to = null)
    {
        return DB::table('listens')
            ->join('artist_track', 'artist_track.track_id', '=', 'listens.track_id')
            ->join('artists', 'artists.id', '=', 'artist_track.artist_id')
            ->where('listens.user_id', $user->id)
            ->when($from, fn ($q) => $q->where('listens.started_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('listens.started_at', '<', $to))
            ->select('artists.id', 'artists.name', DB::raw('SUM(listens.listened_seconds) as seconds'), DB::raw('SUM(CASE WHEN listens.counted THEN 1 ELSE 0 END) as plays'))
            ->groupBy('artists.id', 'artists.name')
            ->havingRaw('SUM(listens.listened_seconds) > 0')
            ->orderByDesc('seconds')->limit($limit)->get();
    }

    public function topGenres(User $user, int $limit = 8, ?CarbonInterface $from = null, ?CarbonInterface $to = null)
    {
        return DB::table('listens')
            ->join('genre_track', 'genre_track.track_id', '=', 'listens.track_id')
            ->join('genres', 'genres.id', '=', 'genre_track.genre_id')
            ->where('listens.user_id', $user->id)
            ->when($from, fn ($q) => $q->where('listens.started_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('listens.started_at', '<', $to))
            ->select('genres.id', 'genres.name', 'genres.slug', DB::raw('SUM(listens.listened_seconds) as seconds'))
            ->groupBy('genres.id', 'genres.name', 'genres.slug')
            ->orderByDesc('seconds')->limit($limit)->get();
    }

    /** Minutes by weekday (Mon..Sun) and by hour (0..23), computed in PHP for DB portability. */
    public function activity(User $user, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $days = array_fill(0, 7, 0.0);
        $hours = array_fill(0, 24, 0.0);
        $tz = config('app.timezone');

        DB::table('listens')->where('user_id', $user->id)
            ->where('started_at', '>=', $from ?? now()->subYear())
            ->when($to, fn ($q) => $q->where('started_at', '<', $to))
            ->select(['id', 'started_at', 'listened_seconds'])
            ->orderBy('id')
            ->chunk(2000, function ($rows) use (&$days, &$hours, $tz) {
                foreach ($rows as $row) {
                    $at = \Carbon\Carbon::parse($row->started_at, $tz);
                    $days[$at->dayOfWeekIso - 1] += $row->listened_seconds / 60;
                    $hours[$at->hour] += $row->listened_seconds / 60;
                }
            });

        return [
            'days' => array_map(fn ($v) => round($v, 1), $days),
            'hours' => array_map(fn ($v) => round($v, 1), $hours),
        ];
    }

    public function periods(User $user): array
    {
        $now = now();

        return [
            'week' => $this->summary($user, $now->copy()->subDays(7)),
            'prev_week' => $this->summary($user, $now->copy()->subDays(14), $now->copy()->subDays(7)),
            'month' => $this->summary($user, $now->copy()->subDays(30)),
            'prev_month' => $this->summary($user, $now->copy()->subDays(60), $now->copy()->subDays(30)),
        ];
    }

    public function yearsWithData(User $user): array
    {
        $first = DB::table('listens')->where('user_id', $user->id)->min('started_at');
        if (! $first) {
            return [];
        }
        $start = (int) substr((string) $first, 0, 4);

        return range((int) now()->year, $start);
    }
}
