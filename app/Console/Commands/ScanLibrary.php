<?php

namespace App\Console\Commands;

use App\Services\LibraryScanner;
use Illuminate\Console\Command;

class ScanLibrary extends Command
{
    protected $signature = 'aftertone:scan
        {folder? : Sub-folder inside the music library (default: everything)}
        {--refresh : Re-read tags of already-imported songs (likes, playlists and history are kept; tracks edited in Admin are skipped)}';

    protected $description = 'Scan the music folder and import new tracks (safe to run repeatedly)';

    public function handle(LibraryScanner $scanner): int
    {
        $root = LibraryScanner::root();
        $this->info("Music library: {$root}");

        $log = $scanner->scan($this->argument('folder'), 'cli', null, null, (bool) $this->option('refresh'));

        foreach ($log->messages ?? [] as $m) {
            $line = "[{$m['level']}] {$m['message']}";
            match ($m['level']) {
                'error' => $this->error($line),
                'warning' => $this->warn($line),
                default => $this->line($line),
            };
        }

        $this->newLine();
        $this->table(
            ['Added', 'Alternate versions', 'Updated', 'Unchanged', 'Failed', 'Status'],
            [[$log->added, $log->duplicates, $log->updated, $log->skipped, $log->failed, $log->status]]
        );

        return $log->status === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
