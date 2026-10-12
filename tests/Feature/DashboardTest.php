<?php

namespace Tests\Feature;

use App\Models\Analysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Access control plus the summary `stats` panel. The `groups` list itself
 * (ownership, ordering, folder grouping/filtering) is covered by
 * BrowseVerdictHistoryTest — that test used to target the standalone
 * Historia page (`GET /analyses`) before it was folded into this
 * controller.
 */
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

    public function test_stats_total_counts_only_the_requesting_users_own_analyses(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $this->makeAnalysis($owner);
        $this->makeAnalysis($owner);
        $this->makeAnalysis($stranger);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.total', 2),
            );
    }

    public function test_stats_unresolved_counts_failed_and_cannot_assess_but_not_other_statuses(): void
    {
        $user = User::factory()->create();

        $this->makeAnalysis($user, Analysis::STATUS_SUCCEEDED);
        $this->makeAnalysis($user, Analysis::STATUS_FAILED);
        $this->makeAnalysis($user, Analysis::STATUS_CANNOT_ASSESS);
        $this->makeAnalysis($user, Analysis::STATUS_PENDING);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.total', 4)
                ->where('stats.unresolved', 2),
            );
    }

    /**
     * No GEMINI_PRICE_PER_MILLION_*_TOKENS configured (the test env's
     * default) means an honest $0.00, not a fabricated number — see
     * GeminiCostEstimator.
     */
    public function test_stats_estimated_cost_is_zero_when_pricing_is_unconfigured(): void
    {
        $user = User::factory()->create();

        Analysis::forceCreate([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_SUCCEEDED,
            'verdict' => 'foul',
            'reasoning' => 'Kontakt nogą po piłce.',
            'confidence' => 0.8,
            'prompt_tokens' => 1200,
            'completion_tokens' => 300,
            'path' => $user->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'clip'),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                // json_encode() drops the fraction from a whole-number
                // float (0.0 -> 0), so the decoded prop is an int here.
                ->where('stats.estimatedCostUsd', 0),
            );
    }

    public function test_stats_estimated_cost_reflects_configured_pricing(): void
    {
        config()->set('services.gemini.price_per_million_input_tokens', 1.25);
        config()->set('services.gemini.price_per_million_output_tokens', 2.0);

        $user = User::factory()->create();

        Analysis::forceCreate([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_SUCCEEDED,
            'verdict' => 'foul',
            'reasoning' => 'Kontakt nogą po piłce.',
            'confidence' => 0.8,
            'prompt_tokens' => 1_000_000,
            'completion_tokens' => 500_000,
            'path' => $user->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'clip'),
        ]);

        // 1_000_000 input tokens @ $1.25/M + 500_000 output tokens @ $2/M = $2.25.
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.estimatedCostUsd', 2.25),
            );
    }

    private function makeAnalysis(User $user, string $status = Analysis::STATUS_PENDING): Analysis
    {
        return Analysis::create([
            'user_id' => $user->id,
            'status' => $status,
            'path' => $user->id.'/'.Analysis::query()->count().'.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', $user->id.'-'.Analysis::query()->count().'-'.microtime()),
        ]);
    }
}
