<?php

namespace Tests\Browser;

use App\Models\Analysis;
use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class UploadVerdictFlowTest extends DuskTestCase
{
    /**
     * End-to-end happy path: upload a real clip through the real form,
     * watch the real polling UI reach a terminal verdict via the stubbed
     * Gemini endpoint (routes/dusk.php) and the real database queue worker,
     * then assert the verdict text and that the video element points at
     * the clip belonging to the analysis actually created. No retry
     * coverage, no stale-poll-race coverage — both are explicitly out of
     * scope for this smoke test (plan.md "What We're NOT Doing").
     */
    public function test_upload_reaches_a_verdict_with_the_correct_clip(): void
    {
        $user = User::factory()->create();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                ->visit('/analyses/create')
                ->attach('#clip', base_path('tests/Browser/fixtures/valid-clip.mp4'))
                ->click('[data-testid="clip-upload-submit"]')
                ->waitFor('[data-testid="analysis-video"]', 30);

            // Best-effort only: the analysis row is created with status
            // "pending" before the redirect, so the indicator is almost
            // always present on first paint of the show page — but the
            // queue worker (bin/dusk.sh, --sleep=1) could in principle
            // already have raced ahead of us by the time this line runs.
            // Only assert visibility when it's actually still there, so a
            // fast resolution never fails the test.
            if ($browser->element('[data-testid="analysis-pending"]')) {
                $browser->assertVisible('[data-testid="analysis-pending"]');
            }

            $browser->waitForTextIn('[data-testid="analysis-verdict"]', 'Faul', 30);

            $analysis = Analysis::where('user_id', $user->id)->sole();

            // route() returns an absolute URL; the rendered <video src> is
            // relative (Wayfinder's default) — compare the path only.
            $browser->assertAttribute(
                '[data-testid="analysis-video"]',
                'src',
                route('analyses.clip', $analysis, absolute: false),
            );
        });
    }
}
