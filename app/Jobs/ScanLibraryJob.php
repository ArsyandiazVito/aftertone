<?php

namespace App\Jobs;

use App\Models\ImportLog;
use App\Services\LibraryScanner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Database-queue job for large imports (run `php artisan queue:work`). */
class ScanLibraryJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 0;

    public int $tries = 1;

    public function __construct(public ?string $folder, public int $logId, public bool $refresh = false) {}

    public function handle(LibraryScanner $scanner): void
    {
        $log = ImportLog::find($this->logId);
        $scanner->scan($this->folder, 'queue', $log?->user_id, $log, $this->refresh);
    }
}
