<?php

namespace Tests\Feature\MatchFolders;

use App\Models\Analysis;
use App\Models\MatchFolder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteMatchFolderTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_another_users_folder_is_rejected_and_folder_still_exists(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $folder = MatchFolder::create(['user_id' => $owner->id, 'name' => 'Not yours']);

        $this->actingAs($stranger)
            ->delete(route('match-folders.destroy', $folder))
            ->assertNotFound();

        $this->assertModelExists($folder);
    }

    public function test_deleting_a_folder_removes_the_row_but_leaves_its_analyses_match_folder_id_null(): void
    {
        $user = User::factory()->create();

        $folder = MatchFolder::create(['user_id' => $user->id, 'name' => 'Finals vs Riverside']);

        $analysis = Analysis::create([
            'user_id' => $user->id,
            'match_folder_id' => $folder->id,
            'status' => Analysis::STATUS_PENDING,
            'path' => $user->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'clip'),
        ]);

        $this->actingAs($user)
            ->delete(route('match-folders.destroy', $folder))
            ->assertRedirect(route('analyses.index'));

        $this->assertModelMissing($folder);
        $this->assertDatabaseHas('analyses', ['id' => $analysis->id]);
        $this->assertNull($analysis->refresh()->match_folder_id);
    }
}
