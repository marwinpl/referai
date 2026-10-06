<?php

namespace Tests\Feature\Analyses;

use App\Models\Analysis;
use App\Models\MatchFolder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadClipMatchFolderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Bus::fake();
        Storage::fake('clips');
    }

    protected function tearDown(): void
    {
        // Same fix as UploadClipTest::tearDown() — the `analyses-upload`
        // rate limiter is keyed by user id on the `array` cache driver,
        // which persists for the whole PHPUnit process, not per test.
        Cache::flush();

        parent::tearDown();
    }

    public function test_a_match_folder_id_belonging_to_another_user_is_rejected(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $folder = MatchFolder::create(['user_id' => $owner->id, 'name' => 'Not yours']);

        $response = $this->actingAs($stranger)->post(route('analyses.store'), [
            'clip' => $this->fakeVideoFile(),
            'match_folder_id' => $folder->id,
        ]);

        $response->assertSessionHasErrors('match_folder_id');
        $this->assertDatabaseCount('analyses', 0);
    }

    public function test_uploading_with_a_brand_new_folder_name_creates_exactly_one_row_and_attaches_the_analysis(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('analyses.store'), [
                'clip' => $this->fakeVideoFile(),
                'new_match_folder_name' => 'Finals vs Riverside',
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('match_folders', 1);

        $folder = MatchFolder::sole();
        $this->assertSame('Finals vs Riverside', $folder->name);
        $this->assertSame($user->id, $folder->user_id);

        $analysis = Analysis::sole();
        $this->assertSame($folder->id, $analysis->match_folder_id);
    }

    public function test_uploading_with_a_name_matching_an_existing_folder_same_casing_reuses_it(): void
    {
        $user = User::factory()->create();
        $folder = MatchFolder::create(['user_id' => $user->id, 'name' => 'Finals vs Riverside']);

        $this->actingAs($user)
            ->post(route('analyses.store'), [
                'clip' => $this->fakeVideoFile(),
                'new_match_folder_name' => 'Finals vs Riverside',
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('match_folders', 1);

        $analysis = Analysis::sole();
        $this->assertSame($folder->id, $analysis->match_folder_id);
    }

    public function test_uploading_with_a_name_matching_an_existing_folder_different_casing_reuses_it(): void
    {
        $user = User::factory()->create();
        $folder = MatchFolder::create(['user_id' => $user->id, 'name' => 'Finals vs Riverside']);

        $this->actingAs($user)
            ->post(route('analyses.store'), [
                'clip' => $this->fakeVideoFile(),
                'new_match_folder_name' => 'FINALS vs riverside',
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('match_folders', 1);

        $analysis = Analysis::sole();
        $this->assertSame($folder->id, $analysis->match_folder_id);
    }

    public function test_uploading_with_neither_field_leaves_match_folder_id_null(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('analyses.store'), ['clip' => $this->fakeVideoFile()])
            ->assertRedirect();

        $analysis = Analysis::sole();
        $this->assertNull($analysis->match_folder_id);
        $this->assertDatabaseCount('match_folders', 0);
    }

    /**
     * A fake with a real MP4 ("ftyp isom") signature, so finfo-based
     * content sniffing in StoreAnalysisRequest accepts it as a video. $seed
     * varies the padding so otherwise-identical uploads don't collide with
     * the sha256 dedup check. Copied from UploadClipTest — see that file
     * for the rationale.
     */
    private function fakeVideoFile(string $name = 'clip.mp4', int $seed = 0): UploadedFile
    {
        $header = hex2bin('000000186674797069736f6d0000020069736f6d69736f326176633163');
        $content = $header.str_repeat((string) $seed, 2048);

        return UploadedFile::fake()->createWithContent($name, $content);
    }
}
