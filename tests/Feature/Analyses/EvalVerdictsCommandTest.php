<?php

namespace Tests\Feature\Analyses;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class EvalVerdictsCommandTest extends TestCase
{
    private string $manifestPath;

    private string $clip1Path;

    private string $clip2Path;

    private string $resultsPath;

    private ?string $preExistingResultsContent = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Short-circuits GeminiClient's retry(2, 10000, ...) backoff wait —
        // same pattern as GeminiClientTest/AnalyzeClipJobTest.
        Sleep::fake();

        config([
            'services.gemini.key' => 'test-api-key',
            'services.gemini.model' => 'gemini-test-model',
        ]);

        $this->manifestPath = tempnam(sys_get_temp_dir(), 'eval_manifest_').'.json';
        $this->clip1Path = tempnam(sys_get_temp_dir(), 'eval_clip1_').'.mp4';
        $this->clip2Path = tempnam(sys_get_temp_dir(), 'eval_clip2_').'.mp4';
        file_put_contents($this->clip1Path, str_repeat('x', 1024));
        file_put_contents($this->clip2Path, str_repeat('x', 1024));

        $this->resultsPath = storage_path('app/eval-results.md');

        if (is_file($this->resultsPath)) {
            $this->preExistingResultsContent = file_get_contents($this->resultsPath);
        }
    }

    protected function tearDown(): void
    {
        foreach ([$this->manifestPath, $this->clip1Path, $this->clip2Path] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        // Don't let the command's real output artifact linger as an
        // uncommitted repo change after a test run.
        if ($this->preExistingResultsContent !== null) {
            file_put_contents($this->resultsPath, $this->preExistingResultsContent);
        } elseif (is_file($this->resultsPath)) {
            unlink($this->resultsPath);
        }

        parent::tearDown();
    }

    public function test_empty_manifest_exits_non_zero_with_a_clear_message(): void
    {
        file_put_contents($this->manifestPath, '[]');

        $this->artisan('analyses:eval-verdicts', ['--manifest' => $this->manifestPath])
            ->expectsOutputToContain('Populate resources/eval/clips.json')
            ->assertExitCode(1);

        Http::assertNothingSent();
    }

    public function test_missing_manifest_exits_non_zero_with_a_clear_message(): void
    {
        $missingPath = $this->manifestPath.'.does-not-exist';

        $this->artisan('analyses:eval-verdicts', ['--manifest' => $missingPath])
            ->expectsOutputToContain('does not exist')
            ->assertExitCode(1);

        Http::assertNothingSent();
    }

    /**
     * Two clips, 3 runs each (6 Gemini calls total): clip 1 (expected
     * "foul") matches on runs 1-2 and mismatches on run 3, so it is not
     * repeatable; clip 2 (expected "no_foul") matches and agrees on all 3
     * runs. Verifies the hand-computed aggregation: 5 matches, 1 mismatch,
     * accuracy 5/6, 1 repeatable clip, 1 disagreeing clip.
     */
    public function test_aggregates_latency_accuracy_and_repeatability_across_runs(): void
    {
        file_put_contents($this->manifestPath, json_encode([
            ['path' => $this->clip1Path, 'expected_label' => 'foul'],
            ['path' => $this->clip2Path, 'expected_label' => 'no_foul'],
        ]));

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push($this->geminiResponse('foul'))
                ->push($this->geminiResponse('foul'))
                ->push($this->geminiResponse('no_foul'))
                ->push($this->geminiResponse('no_foul'))
                ->push($this->geminiResponse('no_foul'))
                ->push($this->geminiResponse('no_foul')),
        ]);

        $this->artisan('analyses:eval-verdicts', ['--manifest' => $this->manifestPath])
            ->assertExitCode(0);

        Http::assertSentCount(6);

        $this->assertFileExists($this->resultsPath);
        $results = file_get_contents($this->resultsPath);

        $this->assertStringContainsString('| Matches | 5 |', $results);
        $this->assertStringContainsString('| Mismatches | 1 |', $results);
        $this->assertStringContainsString('| Accuracy | 83.3% |', $results);
        $this->assertStringContainsString('| Cannot assess (excluded from accuracy) | 0 |', $results);
        $this->assertStringContainsString('| Errors (excluded from accuracy) | 0 |', $results);
        $this->assertStringContainsString('| Repeatable clips (same status across 3 runs) | 1 |', $results);
        $this->assertStringContainsString('| Disagreed clips | 1 |', $results);
    }

    /**
     * @return array<string, mixed>
     */
    private function geminiResponse(string $status): array
    {
        return [
            'candidates' => [
                [
                    'finishReason' => 'STOP',
                    'content' => [
                        'parts' => [
                            ['text' => json_encode([
                                'status' => $status,
                                'reasoning' => 'Deterministyczna odpowiedź testowa dla oceny kosztowej.',
                                'confidence' => 0.8,
                            ])],
                        ],
                    ],
                ],
            ],
        ];
    }
}
