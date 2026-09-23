<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Reports how full the `clips` disk's underlying volume is. Referenced by
 * name in context/changes/deployment/runbook.md — keep the class name in
 * sync with that doc.
 */
class ClipDiskUsage
{
    /**
     * Percentage (0-100) of the clips disk's volume currently used, or
     * null when the root directory doesn't exist yet (local dev before
     * the first upload) rather than throwing.
     */
    public function percentUsed(): ?float
    {
        $root = Storage::disk('clips')->path('');

        if (! is_dir($root)) {
            return null;
        }

        $free = disk_free_space($root);
        $total = disk_total_space($root);

        if ($free === false || $total === false || $total <= 0) {
            return null;
        }

        return (1 - ($free / $total)) * 100;
    }
}
