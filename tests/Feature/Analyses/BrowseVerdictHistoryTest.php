<?php

namespace Tests\Feature\Analyses;

use App\Models\Analysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Every `component('analyses/index', false)` call below passes `false` for
 * inertia-laravel's on-disk component-file check: `resources/js/pages/
 * analyses/index.tsx` doesn't exist yet (Phase 2 of this change), so this
 * backend-only phase asserts props/ownership/pagination without it.
 */
class BrowseVerdictHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_own_analyses_are_visible_and_another_users_analysis_is_absent(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $ownAnalysis = $this->makeAnalysis($owner, 'own-clip');
        $strangerAnalysis = $this->makeAnalysis($stranger, 'stranger-clip');

        $this->actingAs($owner)
            ->get(route('analyses.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->where('analyses.data.0.id', $ownAnalysis->id)
                ->has('analyses.data', 1),
            );

        $this->assertNotSame($ownAnalysis->id, $strangerAnalysis->id);
    }

    public function test_analyses_are_ordered_newest_first(): void
    {
        $user = User::factory()->create();

        $older = $this->makeAnalysis($user, 'older-clip');
        $older->created_at = now()->subMinutes(10);
        $older->save();

        $newer = $this->makeAnalysis($user, 'newer-clip');
        $newer->created_at = now()->subMinute();
        $newer->save();

        $this->actingAs($user)
            ->get(route('analyses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->where('analyses.data.0.id', $newer->id)
                ->where('analyses.data.1.id', $older->id),
            );
    }

    public function test_results_are_paginated_at_fifteen_per_page(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 16; $i++) {
            $this->makeAnalysis($user, "clip-{$i}");
        }

        $this->actingAs($user)
            ->get(route('analyses.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->has('analyses.data', 15)
                ->where('analyses.total', 16),
            );

        $this->actingAs($user)
            ->get(route('analyses.index', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->has('analyses.data', 1),
            );
    }

    public function test_a_user_with_no_analyses_sees_an_empty_response(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('analyses.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/index', false)
                ->has('analyses.data', 0)
                ->where('analyses.total', 0),
            );
    }

    private function makeAnalysis(User $user, string $seed): Analysis
    {
        return Analysis::create([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_PENDING,
            'path' => $user->id.'/'.$seed.'.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', $seed),
        ]);
    }
}
