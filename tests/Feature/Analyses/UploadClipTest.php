<?php

namespace Tests\Feature\Analyses;

use App\Jobs\AnalyzeClip;
use App\Models\Analysis;
use App\Models\User;
use App\Support\ClipDiskUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadClipTest extends TestCase
{
    use RefreshDatabase;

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

        $this->actingAs($stranger)
            ->get(route('analyses.show', $analysis))
            ->assertNotFound();

        $this->actingAs($stranger)
            ->get(route('analyses.status', $analysis))
            ->assertNotFound();

        $this->actingAs($stranger)
            ->get(route('analyses.clip', $analysis))
            ->assertNotFound();
    }

    public function test_uploads_are_throttled_per_user(): void
    {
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
