<?php

namespace Tests\Feature\MatchFolders;

use App\Models\MatchFolder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RenameMatchFolderTest extends TestCase
{
    use RefreshDatabase;

    public function test_renaming_another_users_folder_is_rejected_and_name_is_unchanged(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $folder = MatchFolder::create(['user_id' => $owner->id, 'name' => 'Not yours']);

        $this->actingAs($stranger)
            ->patch(route('match-folders.update', $folder), ['name' => 'Hijacked'])
            ->assertNotFound();

        $this->assertSame('Not yours', $folder->refresh()->name);
    }

    public function test_renaming_to_match_another_of_the_same_users_folders_case_insensitively_is_rejected(): void
    {
        $user = User::factory()->create();

        $existing = MatchFolder::create(['user_id' => $user->id, 'name' => 'Finals vs Riverside']);
        $toRename = MatchFolder::create(['user_id' => $user->id, 'name' => 'Semis vs Oakwood']);

        $this->actingAs($user)
            ->patch(route('match-folders.update', $toRename), ['name' => 'FINALS vs riverside'])
            ->assertSessionHasErrors('name');

        $this->assertSame('Finals vs Riverside', $existing->refresh()->name);
        $this->assertSame('Semis vs Oakwood', $toRename->refresh()->name);
    }

    public function test_a_successful_rename_persists_the_new_name(): void
    {
        $user = User::factory()->create();

        $folder = MatchFolder::create(['user_id' => $user->id, 'name' => 'Old Name']);

        $this->actingAs($user)
            ->patch(route('match-folders.update', $folder), ['name' => 'New Name'])
            ->assertRedirect(route('analyses.index'));

        $this->assertSame('New Name', $folder->refresh()->name);
    }
}
