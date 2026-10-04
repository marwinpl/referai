<?php

namespace App\Console\Commands;

use App\Models\Analysis;
use Illuminate\Console\Command;

class ReapStaleAnalyses extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'analyses:reap-stale';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fail analyses stuck in pending/processing (e.g. a redeploy killed the job mid-flight, E1)';

    public function handle(): int
    {
        $stale = Analysis::query()
            ->whereIn('status', [Analysis::STATUS_PENDING, Analysis::STATUS_PROCESSING])
            ->where('updated_at', '<', now()->subMinutes(3))
            ->get();

        foreach ($stale as $analysis) {
            $analysis->status = Analysis::STATUS_FAILED;
            $analysis->error_code = Analysis::ERROR_INTERRUPTED;
            $analysis->save();

            $this->info("Reaped stale analysis #{$analysis->id}.");
        }

        return self::SUCCESS;
    }
}
