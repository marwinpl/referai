<?php

namespace Tests\Feature\Analyses;

use App\Jobs\AnalyzeClip;
use App\Models\Analysis;
use App\Models\User;
use App\Support\ClipDiskUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadClipTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // The `analyses-upload` rate limiter (AppServiceProvider) is keyed
        // by user id on the `array` cache driver, which persists for the
        // whole PHPUnit process, not per test. RefreshDatabase can hand a
        // later test's user the same id an earlier test already used,
        // leaking throttle state under a randomized run order (e.g.
        // Infection's forced executionOrder="defects,random"). Same fix as
        // AnalyzeClipJobTest::tearDown().
        Cache::flush();

        parent::tearDown();
    }

    public function test_successful_upload_creates_the_row_and_writes_the_file_at_its_path(): void
    {
        Bus::fake();
        Storage::fake('clips');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('analyses.store'), ['clip' => $this->fakeVideoFile()])
            ->assertRedirect();

        $analysis = Analysis::sole();

        $this->assertSame(Analysis::STATUS_PENDING, $analysis->status);
        // The row-before-file reordering (plan review F4) only helps if the
        // file actually lands where the row already says it is.
        Storage::disk('clips')->assertExists($analysis->path);
        Bus::assertDispatched(AnalyzeClip::class, fn (AnalyzeClip $job) => $job->analysisId === $analysis->id);
    }

    public function test_upload_is_rejected_when_the_disk_is_almost_full(): void
    {
        $user = User::factory()->create();

        $this->mock(ClipDiskUsage::class, function ($mock) {
            $mock->shouldReceive('percentUsed')->andReturn(95.0);
        });

        $response = $this->actingAs($user)->post(route('analyses.store'), [
            'clip' => $this->fakeVideoFile(),
        ]);

        $response->assertSessionHasErrors('clip');
        $this->assertDatabaseCount('analyses', 0);
    }

    public function test_another_users_analysis_is_not_found_on_show_status_and_clip(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $analysis = Analysis::create([
            'user_id' => $owner->id,
            'status' => Analysis::STATUS_PENDING,
            'path' => $owner->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'clip-contents'),
        ]);

        $showResponse = $this->actingAs($stranger)
            ->get(route('analyses.show', $analysis));
        $showResponse->assertNotFound();
        // The 404 body must not leak the resource it's refusing to confirm
        // exists — a future regression that swaps the status code but keeps
        // rendering the Inertia page would still be caught here. Checking
        // the distinctive path (not the bare numeric id) avoids a false
        // pass against unrelated digits in a debug-mode error trace.
        $showResponse->assertDontSee($analysis->path);

        // getJson (not get): the polling frontend sends Accept:
        // application/json, which is what makes the exception handler
        // return a JSON body to assert against instead of the HTML error
        // page.
        $statusResponse = $this->actingAs($stranger)
            ->getJson(route('analyses.status', $analysis));
        $statusResponse->assertNotFound();
        // Same shape check as serialize(): none of its fields leaked.
        $statusResponse->assertJsonMissing(['id' => $analysis->id]);

        $clipResponse = $this->actingAs($stranger)
            ->get(route('analyses.clip', $analysis));
        $clipResponse->assertNotFound();
        // A successful clip() response would be the video mime, not the
        // abort's error page.
        $this->assertNotSame('video/mp4', $clipResponse->headers->get('Content-Type'));
    }

    public function test_uploads_are_throttled_per_user(): void
    {
        // Bus::fake(): this test is about the `analyses-upload` throttle
        // middleware, not the analysis pipeline. Without it, QUEUE_CONNECTION
        // =sync runs the real AnalyzeClip job (and real GeminiClient retry
        // backoff) inline on every one of the 11 requests, stretching the
        // loop's wall-clock time toward the rate limiter's 60s window and
        // intermittently letting it expire mid-test — see the sibling
        // test_successful_upload_... test above, which already fakes Bus
        // for the same reason.
        Bus::fake();

        $user = User::factory()->create();

        // Distinct content per request (not just per filename) so each
        // request is a genuinely new upload, not a dedup-redirect (plan
        // review F1: the analyses-upload limiter caps request volume
        // regardless of dedup).
        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($user)
                ->post(route('analyses.store'), ['clip' => $this->fakeVideoFile("clip{$i}.mp4", $i)])
                ->assertStatus(302);
        }

        $this->actingAs($user)
            ->post(route('analyses.store'), ['clip' => $this->fakeVideoFile('clip11.mp4', 11)])
            ->assertStatus(429);
    }

    /**
     * A fake with a real MP4 ("ftyp isom") signature, so finfo-based
     * content sniffing in StoreAnalysisRequest accepts it as a video. $seed
     * varies the padding so otherwise-identical uploads don't collide with
     * the sha256 dedup check.
     */
    private function fakeVideoFile(string $name = 'clip.mp4', int $seed = 0): UploadedFile
    {
        $header = hex2bin('000000186674797069736f6d0000020069736f6d69736f326176633163');
        $content = $header.str_repeat((string) $seed, 2048);

        return UploadedFile::fake()->createWithContent($name, $content);
    }
}
