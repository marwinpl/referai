<?php

namespace App\Console\Commands;

use App\Models\Analysis;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SweepOrphanClips extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'clips:sweep-orphans';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete clip files with no matching analyses row (upload interrupted before the row was created)';

    public function handle(): int
    {
        $disk = Storage::disk('clips');
        $knownPaths = Analysis::query()->pluck('path')->all();

        foreach ($disk->allFiles() as $file) {
            if (! in_array($file, $knownPaths, true)) {
                $disk->delete($file);
                $this->info("Deleted orphan clip: {$file}");
            }
        }

        return self::SUCCESS;
    }
}
