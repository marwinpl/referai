<?php

namespace Tests\Feature\Analyses;

use App\Jobs\AnalyzeClip;
use App\Models\Analysis;
use App\Models\User;
use App\Services\Gemini\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class AnalyzeClipJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Short-circuits GeminiClient's retry(2, 10000, ...) backoff wait —
        // see the same pattern in GeminiClientTest (Phase 2).
        Sleep::fake();

        config([
            'services.gemini.key' => 'test-api-key',
            'services.gemini.model' => 'gemini-test-model',
            'services.gemini.daily_cap' => 100,
            'services.gemini.hourly_cap_per_user' => 10,
        ]);

        Storage::fake('clips');
    }

    public function test_job_records_a_succeeded_verdict_from_gemini(): void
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

        $analysis = $this->pendingAnalysis();

        AnalyzeClip::dispatch($analysis->id);

        $analysis->refresh();

        $this->assertSame(Analysis::STATUS_SUCCEEDED, $analysis->status);
        $this->assertSame('foul', $analysis->verdict);
        $this->assertSame('Kontakt nogą po piłce, wysokie ryzyko dla przeciwnika.', $analysis->reasoning);
        $this->assertSame('art. 12 §3', $analysis->law_reference);
        $this->assertEquals(0.91, $analysis->confidence);
        $this->assertNull($analysis->cannot_assess_reason);
        $this->assertNull($analysis->error_code);
        $this->assertSame('gemini-test-model', $analysis->model);
        $this->assertSame(GeminiClient::PROMPT_VERSION, $analysis->prompt_version);
        $this->assertNotNull($analysis->started_at);
        $this->assertNotNull($analysis->finished_at);
        $this->assertNotNull($analysis->latency_ms);
    }

    public function test_job_records_cannot_assess_when_gemini_cannot_assess(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['finishReason' => 'SAFETY', 'content' => ['parts' => []]],
                ],
            ], 200),
        ]);

        $analysis = $this->pendingAnalysis();

        AnalyzeClip::dispatch($analysis->id);

        $analysis->refresh();

        $this->assertSame(Analysis::STATUS_CANNOT_ASSESS, $analysis->status);
        $this->assertNull($analysis->verdict);
        $this->assertNotNull($analysis->cannot_assess_reason);
        $this->assertNull($analysis->error_code);
    }

    public function test_job_records_failed_with_gemini_unavailable_error_code_on_repeated_503(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Service unavailable']], 503)
                ->push(['error' => ['message' => 'Service unavailable']], 503),
        ]);

        $analysis = $this->pendingAnalysis();

        AnalyzeClip::dispatch($analysis->id);

        $analysis->refresh();

        $this->assertSame(Analysis::STATUS_FAILED, $analysis->status);
        $this->assertSame(Analysis::ERROR_GEMINI_UNAVAILABLE, $analysis->error_code);
        $this->assertFalse($analysis->isRetryable());
    }

    public function test_per_user_hourly_cap_blocks_the_call_without_hitting_gemini(): void
    {
        config(['services.gemini.hourly_cap_per_user' => 1]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'finishReason' => 'STOP',
                        'content' => ['parts' => [['text' => json_encode([
                            'status' => 'no_foul',
                            'reasoning' => 'Brak kontaktu, gra ciągła.',
                            'confidence' => 0.7,
                        ])]]],
                    ],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();

        // First job consumes the one allowed hourly slot.
        $first = $this->pendingAnalysis($user);
        AnalyzeClip::dispatch($first->id);
        $this->assertSame(Analysis::STATUS_SUCCEEDED, $first->refresh()->status);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([], 200),
        ]);

        $second = $this->pendingAnalysis($user);
        AnalyzeClip::dispatch($second->id);
        $second->refresh();

        $this->assertSame(Analysis::STATUS_FAILED, $second->status);
        $this->assertSame(Analysis::ERROR_RATE_LIMITED, $second->error_code);
        $this->assertTrue($second->isRetryable());
        Http::assertNothingSent();
    }

    public function test_global_daily_cap_blocks_the_call_without_hitting_gemini(): void
    {
        config(['services.gemini.daily_cap' => 1]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'finishReason' => 'STOP',
                        'content' => ['parts' => [['text' => json_encode([
                            'status' => 'no_foul',
                            'reasoning' => 'Brak kontaktu, gra ciągła.',
                            'confidence' => 0.7,
                        ])]]],
                    ],
                ],
            ], 200),
        ]);

        $first = $this->pendingAnalysis();
        AnalyzeClip::dispatch($first->id);
        $this->assertSame(Analysis::STATUS_SUCCEEDED, $first->refresh()->status);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([], 200),
        ]);

        // A different user, so the per-user cap can't be the one blocking it.
        $second = $this->pendingAnalysis(User::factory()->create());
        AnalyzeClip::dispatch($second->id);
        $second->refresh();

        $this->assertSame(Analysis::STATUS_FAILED, $second->status);
        $this->assertSame(Analysis::ERROR_DAILY_CAP_EXCEEDED, $second->error_code);
        Http::assertNothingSent();
    }

    private function pendingAnalysis(?User $user = null): Analysis
    {
        $user ??= User::factory()->create();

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

    protected function tearDown(): void
    {
        Cache::flush();

        parent::tearDown();
    }
}
