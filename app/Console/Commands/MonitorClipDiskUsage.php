<?php

namespace App\Console\Commands;

use App\Support\ClipDiskUsage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class MonitorClipDiskUsage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'clips:monitor-disk';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Log a warning when the clips disk volume is more than 80% full';

    public function handle(ClipDiskUsage $diskUsage): int
    {
        $percentUsed = $diskUsage->percentUsed();

        if ($percentUsed !== null && $percentUsed > 80) {
            Log::warning('Clips disk usage is above 80%.', ['percent_used' => $percentUsed]);
        }

        return self::SUCCESS;
    }
}
