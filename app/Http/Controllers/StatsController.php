<?php

namespace App\Http\Controllers;

use App\Services\ListeningStats;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class StatsController extends Controller
{
    public function index(Request $request, ListeningStats $stats)
    {
        $user = $request->user();

        return view('pages.stats', [
            'total' => $stats->summary($user),
            'periods' => $stats->periods($user),
            'topTracks' => $stats->topTracks($user, 10),
            'topArtists' => $stats->topArtists($user, 8),
            'topGenres' => $stats->topGenres($user, 8),
            'activity' => $stats->activity($user),
            'years' => $stats->yearsWithData($user),
        ]);
    }

    public function rewind(Request $request, ListeningStats $stats)
    {
        $user = $request->user();
        $years = $stats->yearsWithData($user);
        $year = (int) $request->query('year', $years[0] ?? now()->year);
        $from = Carbon::create($year, 1, 1, 0, 0, 0);
        $to = $from->copy()->addYear();

        $summary = $stats->summary($user, $from, $to);
        $enough = $summary['minutes'] >= 30 && $summary['plays'] >= 5;

        return view('pages.rewind', [
            'year' => $year,
            'years' => $years,
            'summary' => $summary,
            'enough' => $enough,
            'topTracks' => $enough ? $stats->topTracks($user, 5, $from, $to) : collect(),
            'topArtists' => $enough ? $stats->topArtists($user, 5, $from, $to) : collect(),
            'topGenres' => $enough ? $stats->topGenres($user, 3, $from, $to) : collect(),
            'activity' => $enough ? $stats->activity($user, $from, $to) : null,
        ]);
    }
}
