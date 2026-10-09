<?php

namespace Tests\Feature\Analyses;

use App\Jobs\AnalyzeClip;
use App\Models\Analysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Controller/props-layer coverage for Risk #1 (context/foundation/test-plan.md
 * §2/§3 Phase 1): a verdict must never render without non-empty `reasoning`.
 * Distinct from AnalyzeClipJobTest, which only asserts job/model state —
 * this asserts the invariant survives serialize() and Inertia's prop
 * encoding, not just persistence.
 */
class AnalysisShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Short-circuits GeminiClient's retry(2, 10000, ...) backoff wait —
        // same pattern as AnalyzeClipJobTest::setUp().
        Sleep::fake();

        config([
            'services.gemini.key' => 'test-api-key',
            'services.gemini.model' => 'gemini-test-model',
            'services.gemini.daily_cap' => 100,
            'services.gemini.hourly_cap_per_user' => 10,
        ]);

        Storage::fake('clips');
    }

    protected function tearDown(): void
    {
        // GeminiRateLimiter::hit() bumps a global 'gemini:daily' key (24h
        // decay) on the `array` cache driver, which persists for the whole
        // PHPUnit process — not per test. Both tests here dispatch a real,
        // successful AnalyzeClip job. Same fix as AnalyzeClipJobTest::tearDown(),
        // for the same reason: an unflushed hit here could otherwise shift
        // a later, unrelated cap-boundary test elsewhere in the suite.
        Cache::flush();

        parent::tearDown();
    }

    public function test_show_and_status_expose_non_empty_reasoning_for_a_succeeded_verdict(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'finishReason' => 'STOP',
                        'content' => [
                            'parts' => [
                                ['text' => json_encode([
                                    'status' => 'foul',
                                    'reasoning' => 'Kontakt nogą po piłce, wysokie ryzyko dla przeciwnika.',
                                    'law_reference' => 'art. 12 §3',
                                    'confidence' => 0.91,
                                ])],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $analysis = $this->pendingAnalysis($user);

        AnalyzeClip::dispatch($analysis->id);
        $analysis->refresh();

        $this->assertSame(Analysis::STATUS_SUCCEEDED, $analysis->status);

        $this->actingAs($user)
            ->get(route('analyses.show', $analysis))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/show')
                ->where('analysis.status', Analysis::STATUS_SUCCEEDED)
                ->where('analysis.reasoning', fn ($reasoning) => is_string($reasoning) && $reasoning !== '')
                ->where('analysis.confidence', fn ($confidence) => $confidence !== null),
            );

        $statusResponse = $this->actingAs($user)
            ->getJson(route('analyses.status', $analysis));

        $statusResponse->assertOk();
        $this->assertIsString($statusResponse->json('reasoning'));
        $this->assertNotSame('', $statusResponse->json('reasoning'));
        $this->assertNotNull($statusResponse->json('confidence'));
    }

    public function test_show_and_status_expose_non_empty_reasoning_for_a_cannot_assess_verdict(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['finishReason' => 'SAFETY', 'content' => ['parts' => []]],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $analysis = $this->pendingAnalysis($user);

        AnalyzeClip::dispatch($analysis->id);
        $analysis->refresh();

        $this->assertSame(Analysis::STATUS_CANNOT_ASSESS, $analysis->status);

        $this->actingAs($user)
            ->get(route('analyses.show', $analysis))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/show')
                ->where('analysis.status', Analysis::STATUS_CANNOT_ASSESS)
                ->where('analysis.reasoning', fn ($reasoning) => is_string($reasoning) && $reasoning !== ''),
            );

        $statusResponse = $this->actingAs($user)
            ->getJson(route('analyses.status', $analysis));

        $statusResponse->assertOk();
        $this->assertIsString($statusResponse->json('reasoning'));
        $this->assertNotSame('', $statusResponse->json('reasoning'));
    }

    /**
     * Documents current behavior, not a guarantee. GeminiClient::buildResult()
     * (app/Services/Gemini/GeminiClient.php) is the single point of truth for
     * Risk #1 — it structurally cannot hand back a `succeeded` verdict with
     * empty reasoning, which is exactly why this state has to be forced here
     * via forceCreate() rather than driven through the real pipeline. Nothing
     * downstream (AnalyzeClip::applyResult(), the Analysis model,
     * AnalysisController::serialize()) re-checks the invariant, and
     * resources/js/pages/analyses/show.tsx:150-152 renders the reasoning
     * paragraph only inside `{analysis.reasoning && (...)}` with no fallback
     * for an empty string — a known, deliberately unfixed gap (see
     * context/changes/testing-guardrail-ownership-lock/plan.md, Phase 2,
     * "What We're NOT Doing"). This test pins today's pass-through so a
     * future change to it — in either direction — shows up as a diff here.
     */
    public function test_show_currently_passes_through_an_empty_reasoning_if_the_invariant_is_bypassed(): void
    {
        $user = User::factory()->create();

        $analysis = Analysis::forceCreate([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_SUCCEEDED,
            'verdict' => 'foul',
            'reasoning' => '',
            'path' => $user->id.'/clip.mp4',
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', 'clip-contents'),
        ]);

        $this->actingAs($user)
            ->get(route('analyses.show', $analysis))
            ->assertInertia(fn (Assert $page) => $page
                ->component('analyses/show')
                ->where('analysis.status', Analysis::STATUS_SUCCEEDED)
                // This IS the documented gap, not a bug in this test — see
                // the class-level doc comment above.
                ->where('analysis.reasoning', ''),
            );
    }

    private function pendingAnalysis(User $user): Analysis
    {
        $path = $user->id.'/'.uniqid('clip_', true).'.mp4';
        Storage::disk('clips')->put($path, str_repeat('x', 1024));

        return Analysis::create([
            'user_id' => $user->id,
            'status' => Analysis::STATUS_PENDING,
            'path' => $path,
            'mime' => 'video/mp4',
            'size' => 1024,
            'sha256' => hash('sha256', $path),
        ]);
    }
}
