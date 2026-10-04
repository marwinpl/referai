<?php

namespace Tests\Unit\Policies;

use App\Models\Analysis;
use App\Models\User;
use App\Policies\AnalysisPolicy;
use Tests\TestCase;

class AnalysisPolicyTest extends TestCase
{
    public function test_owner_can_view_their_own_analysis(): void
    {
        $user = new User;
        $user->id = 1;

        $analysis = new Analysis;
        $analysis->user_id = 1;

        $this->assertTrue((new AnalysisPolicy)->view($user, $analysis));
    }

    public function test_non_owner_cannot_view_another_users_analysis(): void
    {
        $user = new User;
        $user->id = 1;

        $analysis = new Analysis;
        $analysis->user_id = 2;

        $this->assertFalse((new AnalysisPolicy)->view($user, $analysis));
    }
}
