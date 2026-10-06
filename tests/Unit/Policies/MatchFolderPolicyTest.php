<?php

namespace Tests\Unit\Policies;

use App\Models\MatchFolder;
use App\Models\User;
use App\Policies\MatchFolderPolicy;
use Tests\TestCase;

class MatchFolderPolicyTest extends TestCase
{
    public function test_owner_can_update_their_own_folder(): void
    {
        $user = new User;
        $user->id = 1;

        $matchFolder = new MatchFolder;
        $matchFolder->user_id = 1;

        $this->assertTrue((new MatchFolderPolicy)->update($user, $matchFolder));
    }

    public function test_non_owner_cannot_update_another_users_folder(): void
    {
        $user = new User;
        $user->id = 1;

        $matchFolder = new MatchFolder;
        $matchFolder->user_id = 2;

        $this->assertFalse((new MatchFolderPolicy)->update($user, $matchFolder));
    }

    public function test_owner_can_delete_their_own_folder(): void
    {
        $user = new User;
        $user->id = 1;

        $matchFolder = new MatchFolder;
        $matchFolder->user_id = 1;

        $this->assertTrue((new MatchFolderPolicy)->delete($user, $matchFolder));
    }

    public function test_non_owner_cannot_delete_another_users_folder(): void
    {
        $user = new User;
        $user->id = 1;

        $matchFolder = new MatchFolder;
        $matchFolder->user_id = 2;

        $this->assertFalse((new MatchFolderPolicy)->delete($user, $matchFolder));
    }
}
