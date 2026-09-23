<?php

namespace Tests\Feature\Analyses;

use App\Models\Analysis;
use App\Models\User;
use App\Support\ClipDiskUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class UploadClipTest extends TestCase
{
    use RefreshDatabase;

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

    /**
     * A fake with a real MP4 ("ftyp isom") signature, so finfo-based
     * content sniffing in StoreAnalysisRequest accepts it as a video.
     */
    private function fakeVideoFile(string $name = 'clip.mp4'): UploadedFile
    {
        $header = hex2bin('000000186674797069736f6d0000020069736f6d69736f326176633163');
        $content = $header.str_repeat("\0", 2048);

        return UploadedFile::fake()->createWithContent($name, $content);
    }
}
