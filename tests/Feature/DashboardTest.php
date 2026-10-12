<?php

namespace Tests\Feature;

use App\Models\Analysis;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_recent_analyses_only_contains_the_requesting_users_own_analyses(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $ownAnalysis = $this->makeAnalysis($owner, 'own-clip');
        $this->makeAnalysis($stranger, 'stranger-clip');

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('recentAnalyses', 1)
                ->where('recentAnalyses.0.id', $ownAnalysis->id),
            );
    }

    public function test_recent_analyses_are_ordered_newest_first_and_capped_at_five(): void
    {
        $user = User::factory()->create();

        $analyses = [];

        for ($i = 0; $i < 6; $i++) {
            $analyses[] = $this->makeAnalysis($user, "clip-{$i}", createdAt: now()->subMinutes(6 - $i));
        }

        // $analyses[5] is the newest (created most recently), $analyses[0] the oldest.
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('recentAnalyses', 5)
                ->where('recentAnalyses.0.id', $analyses[5]->id)
                ->where('recentAnalyses.1.id', $analyses[4]->id)
                ->where('recentAnalyses.2.id', $analyses[3]->id)
                ->where('recentAnalyses.3.id', $analyses[2]->id)
                ->where('recentAnalyses.4.id', $analyses[1]->id),
            );
    }

    public function test_a_player_with_zero_analyses_gets_an_empty_recent_analyses_array(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('recentAnalyses', 0),
            );
    }

    private function makeAnalysis(
        User $user,
        string $seed,
        ?CarbonInterface $createdAt = null,
    ): Analysis {
        $analysis = Analysis::create([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_PENDING,
            'path' => $user->id.'/'.$seed.'.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', $seed),
        ]);

        if ($createdAt !== null) {
            $analysis->created_at = $createdAt;
            $analysis->save();
        }

        return $analysis;
    }
}
