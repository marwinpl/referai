<?php

namespace Tests\Unit\Services\Gemini;

use App\Services\Gemini\GeminiClient;
use App\Services\Gemini\GeminiInvalidResponseException;
use App\Services\Gemini\GeminiUnavailableException;
use App\Services\Gemini\GeminiVerdictResult;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    private string $clipPath;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.key' => 'test-api-key',
            'services.gemini.model' => 'gemini-test-model',
        ]);

        // Sleep::fake() short-circuits the retry backoff's usleep() calls so
        // the retry-exhaustion test doesn't actually wait 10s.
        Sleep::fake();

        $this->clipPath = tempnam(sys_get_temp_dir(), 'gemini_test_clip_');
        file_put_contents($this->clipPath, str_repeat('x', 1024));
    }

    protected function tearDown(): void
    {
        if (file_exists($this->clipPath)) {
            unlink($this->clipPath);
        }

        parent::tearDown();
    }

    /**
     * E9: two 503s in a row exhaust the retry budget (retry(2, ...)) and
     * become a GeminiUnavailableException. Asserts on the number of HTTP
     * calls made, not on real elapsed time.
     */
    public function test_exhausted_retries_on_repeated_503_throw_unavailable_exception(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Service unavailable']], 503)
                ->push(['error' => ['message' => 'Service unavailable']], 503),
        ]);

        $client = new GeminiClient;

        try {
            $client->analyze($this->clipPath, 'video/mp4');
            $this->fail('Expected a GeminiUnavailableException to be thrown.');
        } catch (GeminiUnavailableException $e) {
            // expected
        }

        Http::assertSentCount(2);
    }

    /**
     * E10a: a candidate with finishReason=SAFETY maps to cannot_assess
     * rather than raising an exception.
     */
    public function test_safety_finish_reason_maps_to_cannot_assess(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['finishReason' => 'SAFETY', 'content' => ['parts' => []]],
                ],
            ], 200),
        ]);

        $client = new GeminiClient;
        $result = $client->analyze($this->clipPath, 'video/mp4');

        $this->assertSame(GeminiVerdictResult::STATUS_CANNOT_ASSESS, $result->status);
        $this->assertNotSame('', $result->reasoning);
    }

    /**
     * E10b: a blocked prompt (promptFeedback.blockReason, no candidates at
     * all) also maps to cannot_assess rather than raising an exception.
     */
    public function test_prompt_block_reason_maps_to_cannot_assess(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'promptFeedback' => ['blockReason' => 'SAFETY'],
            ], 200),
        ]);

        $client = new GeminiClient;
        $result = $client->analyze($this->clipPath, 'video/mp4');

        $this->assertSame(GeminiVerdictResult::STATUS_CANNOT_ASSESS, $result->status);
        $this->assertNotSame('', $result->reasoning);
    }

    /**
     * E11a: a syntactically valid response missing `reasoning` never
     * becomes a verdict — it throws instead.
     */
    public function test_response_missing_reasoning_throws_invalid_response_exception(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'finishReason' => 'STOP',
                        'content' => [
                            'parts' => [
                                ['text' => json_encode(['status' => 'foul', 'law_reference' => 'art. 1'])],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = new GeminiClient;

        $this->expectException(GeminiInvalidResponseException::class);
        $client->analyze($this->clipPath, 'video/mp4');
    }

    /**
     * E11b: finishReason=MAX_TOKENS signals a truncated/incomplete JSON
     * payload — never parsed into a verdict.
     */
    public function test_max_tokens_finish_reason_throws_invalid_response_exception(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'finishReason' => 'MAX_TOKENS',
                        'content' => [
                            'parts' => [
                                ['text' => '{"status":"foul","reasoni'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = new GeminiClient;

        $this->expectException(GeminiInvalidResponseException::class);
        $client->analyze($this->clipPath, 'video/mp4');
    }

    /**
     * A foul/no_foul response missing `confidence` never becomes a
     * verdict — mirrors test_response_missing_reasoning_throws_invalid_response_exception.
     */
    public function test_response_missing_confidence_throws_invalid_response_exception(): void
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
                                ])],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = new GeminiClient;

        $this->expectException(GeminiInvalidResponseException::class);
        $client->analyze($this->clipPath, 'video/mp4');
    }

    /**
     * A low-confidence foul/no_foul response still parses into a normal
     * verdict, not cannot_assess — confidence expresses uncertainty, it
     * doesn't trigger a cannot_assess fallback.
     */
    public function test_low_confidence_response_still_parses_into_a_verdict(): void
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
                                    'reasoning' => 'Kontakt nogą po piłce, niska pewność co do zamiaru.',
                                    'law_reference' => 'art. 12 §1',
                                    'confidence' => 0.3,
                                ])],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = new GeminiClient;
        $result = $client->analyze($this->clipPath, 'video/mp4');

        $this->assertSame(GeminiVerdictResult::STATUS_FOUL, $result->status);
        $this->assertSame(0.3, $result->confidence);
        $this->assertNull($result->cannotAssessReason);
    }

    /**
     * An unrecognized `cannot_assess_reason` string (now that the model
     * can't choose `unclear` directly via the schema enum) still falls
     * back to the internal CANNOT_ASSESS_UNCLEAR value.
     */
    public function test_unrecognized_cannot_assess_reason_falls_back_to_unclear(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'finishReason' => 'STOP',
                        'content' => [
                            'parts' => [
                                ['text' => json_encode([
                                    'status' => 'cannot_assess',
                                    'reasoning' => 'Sytuacja niejasna.',
                                    'cannot_assess_reason' => 'unclear',
                                ])],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = new GeminiClient;
        $result = $client->analyze($this->clipPath, 'video/mp4');

        $this->assertSame(GeminiVerdictResult::STATUS_CANNOT_ASSESS, $result->status);
        $this->assertSame(GeminiVerdictResult::CANNOT_ASSESS_UNCLEAR, $result->cannotAssessReason);
    }

    /**
     * A well-formed no_foul verdict with reasoning parses cleanly, as a
     * sanity check alongside the failure-path scenarios above.
     */
    public function test_well_formed_response_parses_into_a_verdict(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'finishReason' => 'STOP',
                        'content' => [
                            'parts' => [
                                ['text' => json_encode([
                                    'status' => 'no_foul',
                                    'reasoning' => 'Kontakt był przypadkowy i nie miał wpływu na grę.',
                                    'law_reference' => 'art. 12 §3',
                                    'confidence' => 0.82,
                                ])],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = new GeminiClient;
        $result = $client->analyze($this->clipPath, 'video/mp4');

        $this->assertSame(GeminiVerdictResult::STATUS_NO_FOUL, $result->status);
        $this->assertSame('Kontakt był przypadkowy i nie miał wpływu na grę.', $result->reasoning);
        $this->assertSame('art. 12 §3', $result->lawReference);
        $this->assertSame(0.82, $result->confidence);
        $this->assertNull($result->cannotAssessReason);
    }
}
