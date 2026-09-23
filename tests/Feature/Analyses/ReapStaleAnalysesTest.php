<?php

namespace Tests\Feature\Analyses;

use App\Models\Analysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReapStaleAnalysesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_processing_analysis_stale_for_over_three_minutes_is_marked_interrupted(): void
    {
        $user = User::factory()->create();

        $stale = Analysis::create([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_PROCESSING,
            'path' => $user->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'stale-clip'),
        ]);
        $stale->timestamps = false;
        $stale->updated_at = now()->subMinutes(4);
        $stale->save();

        $this->artisan('analyses:reap-stale')->assertExitCode(0);

        $stale->refresh();

        $this->assertSame(Analysis::STATUS_FAILED, $stale->status);
        $this->assertSame(Analysis::ERROR_INTERRUPTED, $stale->error_code);
        $this->assertTrue($stale->isRetryable());
    }

    public function test_a_recently_updated_processing_analysis_is_left_alone(): void
    {
        $user = User::factory()->create();

        $fresh = Analysis::create([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_PROCESSING,
            'path' => $user->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'fresh-clip'),
        ]);

        $this->artisan('analyses:reap-stale')->assertExitCode(0);

        $this->assertSame(Analysis::STATUS_PROCESSING, $fresh->refresh()->status);
    }

    public function test_a_terminal_status_analysis_is_never_touched(): void
    {
        $user = User::factory()->create();

        $done = Analysis::create([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_SUCCEEDED,
            'verdict' => 'no_foul',
            'path' => $user->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'done-clip'),
        ]);
        $done->timestamps = false;
        $done->updated_at = now()->subMinutes(10);
        $done->save();

        $this->artisan('analyses:reap-stale')->assertExitCode(0);

        $done->refresh();

        $this->assertSame(Analysis::STATUS_SUCCEEDED, $done->status);
        $this->assertNull($done->error_code);
    }
}
