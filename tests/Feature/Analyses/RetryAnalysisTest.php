<?php

namespace Tests\Feature\Analyses;

use App\Jobs\AnalyzeClip;
use App\Models\Analysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RetryAnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // Every POST to analyses.retry passes through the `analyses-upload`
        // throttle middleware (routes/web.php) before the controller even
        // runs — including the 3 tests below that then get rejected by
        // abort_unless. The array cache driver persists for the whole
        // PHPUnit process, so those hits leak into later tests unless
        // flushed. Same fix as UploadClipTest::tearDown() /
        // AnalysisShowTest::tearDown() (impl-review F1).
        Cache::flush();

        parent::tearDown();
    }

    public function test_retry_resets_the_analysis_and_redispatches_the_job(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        // forceCreate: this fixture needs to seed error_code/reasoning/etc.,
        // which are deliberately outside Analysis's #[Fillable] list (only
        // AnalysisController::store()'s 6 initial columns are — everything
        // else in production code is set via direct property assignment).
        $analysis = Analysis::forceCreate([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_FAILED,
            'error_code' => Analysis::ERROR_INTERRUPTED,
            'path' => $user->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'clip-contents'),
            'verdict' => null,
            'reasoning' => 'stale reasoning',
            'started_at' => now()->subMinutes(5),
            'finished_at' => now()->subMinutes(4),
        ]);

        $response = $this->actingAs($user)->post(route('analyses.retry', $analysis));

        $response->assertRedirect(route('analyses.show', $analysis));

        $analysis->refresh();

        $this->assertSame(Analysis::STATUS_PENDING, $analysis->status);
        $this->assertNull($analysis->verdict);
        $this->assertNull($analysis->reasoning);
        $this->assertNull($analysis->law_reference);
        $this->assertNull($analysis->confidence);
        $this->assertNull($analysis->cannot_assess_reason);
        $this->assertNull($analysis->error_code);
        $this->assertNull($analysis->started_at);
        $this->assertNull($analysis->finished_at);
        // Untouched.
        $this->assertSame($user->id.'/clip.mp4', $analysis->path);
        $this->assertSame('video/mp4', $analysis->mime);

        Bus::assertDispatched(AnalyzeClip::class, fn (AnalyzeClip $job) => $job->analysisId === $analysis->id);
    }

    public function test_retry_is_forbidden_for_a_non_retryable_failure(): void
    {
        $user = User::factory()->create();
        $analysis = Analysis::forceCreate([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_FAILED,
            'error_code' => Analysis::ERROR_GEMINI_INVALID_RESPONSE,
            'path' => $user->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'clip-contents'),
        ]);

        $this->actingAs($user)
            ->post(route('analyses.retry', $analysis))
            ->assertForbidden();

        $this->assertSame(Analysis::STATUS_FAILED, $analysis->refresh()->status);
    }

    public function test_retry_is_forbidden_for_a_succeeded_analysis(): void
    {
        $user = User::factory()->create();
        $analysis = Analysis::forceCreate([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_SUCCEEDED,
            'verdict' => 'no_foul',
            'path' => $user->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'clip-contents'),
        ]);

        $this->actingAs($user)
            ->post(route('analyses.retry', $analysis))
            ->assertForbidden();
    }

    public function test_another_users_analysis_cannot_be_retried(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $analysis = Analysis::forceCreate([
            'user_id' => $owner->id,
            'status' => Analysis::STATUS_FAILED,
            'error_code' => Analysis::ERROR_INTERRUPTED,
            'path' => $owner->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'clip-contents'),
        ]);

        $this->actingAs($stranger)
            ->post(route('analyses.retry', $analysis))
            ->assertNotFound();

        // Untouched — the rejected request never reached the reset logic.
        $analysis->refresh();
        $this->assertSame(Analysis::STATUS_FAILED, $analysis->status);
        $this->assertSame(Analysis::ERROR_INTERRUPTED, $analysis->error_code);
    }
}
