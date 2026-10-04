<?php

namespace App\Console\Commands;

use App\Services\Gemini\GeminiClient;
use App\Services\Gemini\GeminiInvalidResponseException;
use App\Services\Gemini\GeminiUnavailableException;
use App\Services\Gemini\GeminiVerdictResult;
use Illuminate\Console\Command;
use JsonException;

/**
 * Runs GeminiClient::analyze() directly (not via the AnalyzeClip job/queue)
 * against a small labeled set of real clips, 3 times each, to measure
 * latency, accuracy against expected labels, and repeatability across runs —
 * needed to know whether the pipeline holds the <30s NFR and how accurate
 * verdicts are before the feature is considered production-ready.
 */
class EvalVerdicts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'analyses:eval-verdicts {--manifest=resources/eval/clips.json : Path to the JSON manifest of {path, expected_label} clips}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Measure Gemini verdict latency (p50/p95), accuracy against labeled clips, and repeatability across 3 runs per clip';

    /**
     * Any status the model can return outside foul/no_foul/cannot_assess, or
     * an exception raised while calling Gemini, is recorded under this
     * sentinel run status.
     */
    private const RUN_STATUS_ERROR = 'error';

    private const RUNS_PER_CLIP = 3;

    public function handle(GeminiClient $client): int
    {
        $manifestPath = $this->resolvePath((string) $this->option('manifest'));

        $clips = $this->loadManifest($manifestPath);

        if ($clips === null) {
            return self::FAILURE;
        }

        if ($clips === []) {
            $this->error("Manifest [{$manifestPath}] is empty. Populate resources/eval/clips.json with 10-15 labeled clips before running this command — see resources/eval/README.md.");

            return self::FAILURE;
        }

        $perClipResults = [];
        $allLatenciesMs = [];
        $matches = 0;
        $mismatches = 0;
        $cannotAssessCount = 0;
        $errorCount = 0;
        $repeatableClips = 0;
        $disagreedClips = 0;

        foreach ($clips as $clip) {
            $absolutePath = $this->resolvePath($clip['path']);
            $mimeType = $this->detectMimeType($absolutePath);

            $runs = [];

            for ($i = 1; $i <= self::RUNS_PER_CLIP; $i++) {
                $startedAt = hrtime(true);
                $status = self::RUN_STATUS_ERROR;
                $errorMessage = null;

                try {
                    $result = $client->analyze($absolutePath, $mimeType);
                    $status = $result->status;
                } catch (GeminiUnavailableException|GeminiInvalidResponseException $e) {
                    $errorMessage = $e->getMessage();
                }

                $latencyMs = (hrtime(true) - $startedAt) / 1_000_000;
                $allLatenciesMs[] = $latencyMs;

                $runs[] = [
                    'run' => $i,
                    'status' => $status,
                    'latency_ms' => $latencyMs,
                    'error' => $errorMessage,
                ];

                if (in_array($status, [GeminiVerdictResult::STATUS_FOUL, GeminiVerdictResult::STATUS_NO_FOUL], true)) {
                    if ($status === $clip['expected_label']) {
                        $matches++;
                    } else {
                        $mismatches++;
                    }
                } elseif ($status === GeminiVerdictResult::STATUS_CANNOT_ASSESS) {
                    $cannotAssessCount++;
                } else {
                    $errorCount++;
                }
            }

            $statusesSeen = array_unique(array_column($runs, 'status'));
            $repeatable = count($statusesSeen) === 1;

            if ($repeatable) {
                $repeatableClips++;
            } else {
                $disagreedClips++;
            }

            $perClipResults[] = [
                'path' => $clip['path'],
                'expected_label' => $clip['expected_label'],
                'runs' => $runs,
                'repeatable' => $repeatable,
            ];
        }

        $accuracyDenominator = $matches + $mismatches;
        $accuracy = $accuracyDenominator > 0 ? $matches / $accuracyDenominator : null;

        $summary = [
            'clip_count' => count($clips),
            'total_runs' => count($allLatenciesMs),
            'p50_latency_ms' => $this->percentile($allLatenciesMs, 50),
            'p95_latency_ms' => $this->percentile($allLatenciesMs, 95),
            'matches' => $matches,
            'mismatches' => $mismatches,
            'accuracy' => $accuracy,
            'cannot_assess_count' => $cannotAssessCount,
            'error_count' => $errorCount,
            'repeatable_clips' => $repeatableClips,
            'disagreed_clips' => $disagreedClips,
        ];

        $this->renderSummary($summary);
        $this->writeResultsFile($manifestPath, $summary, $perClipResults);

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{path: string, expected_label: string}>|null Null means the command should exit
     *                                                                      non-zero; the error was already printed.
     */
    private function loadManifest(string $manifestPath): ?array
    {
        if (! is_file($manifestPath)) {
            $this->error("Manifest [{$manifestPath}] does not exist. Create resources/eval/clips.json (or pass --manifest=) — see resources/eval/README.md for the schema.");

            return null;
        }

        $contents = file_get_contents($manifestPath);

        if ($contents === false) {
            $this->error("Unable to read manifest [{$manifestPath}].");

            return null;
        }

        try {
            $decoded = json_decode($contents, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->error("Manifest [{$manifestPath}] is not valid JSON: {$e->getMessage()}");

            return null;
        }

        if (! is_array($decoded)) {
            $this->error("Manifest [{$manifestPath}] must be a JSON array.");

            return null;
        }

        if ($decoded === []) {
            return [];
        }

        $clips = [];

        foreach ($decoded as $index => $entry) {
            if (! is_array($entry) || ! isset($entry['path'], $entry['expected_label'])) {
                $this->error("Manifest entry #{$index} is missing required keys [path, expected_label].");

                return null;
            }

            if (! in_array($entry['expected_label'], [GeminiVerdictResult::STATUS_FOUL, GeminiVerdictResult::STATUS_NO_FOUL], true)) {
                $this->error("Manifest entry #{$index} has an invalid expected_label [{$entry['expected_label']}]; must be \"foul\" or \"no_foul\".");

                return null;
            }

            $absolutePath = $this->resolvePath((string) $entry['path']);

            if (! is_file($absolutePath)) {
                $this->error("Manifest entry #{$index} points at a missing file [{$absolutePath}].");

                return null;
            }

            $clips[] = [
                'path' => (string) $entry['path'],
                'expected_label' => $entry['expected_label'],
            ];
        }

        return $clips;
    }

    /**
     * @param  array<int, float>  $values
     */
    private function percentile(array $values, int $percentile): ?float
    {
        if ($values === []) {
            return null;
        }

        $sorted = $values;
        sort($sorted);

        $index = (int) ceil(($percentile / 100) * count($sorted)) - 1;
        $index = max(0, min($index, count($sorted) - 1));

        return $sorted[$index];
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function renderSummary(array $summary): void
    {
        $this->info("Evaluated {$summary['clip_count']} clip(s), {$summary['total_runs']} total run(s).");

        $this->table(
            ['Metric', 'Value'],
            [
                ['p50 latency (ms)', $this->formatMs($summary['p50_latency_ms'])],
                ['p95 latency (ms)', $this->formatMs($summary['p95_latency_ms'])],
                ['Matches', $summary['matches']],
                ['Mismatches', $summary['mismatches']],
                ['Accuracy', $summary['accuracy'] !== null ? round($summary['accuracy'] * 100, 1).'%' : 'n/a (no foul/no_foul outcomes)'],
                ['Cannot assess', $summary['cannot_assess_count']],
                ['Errors', $summary['error_count']],
                ['Repeatable clips (same status x3)', $summary['repeatable_clips']],
                ['Disagreed clips', $summary['disagreed_clips']],
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<int, array<string, mixed>>  $perClipResults
     */
    private function writeResultsFile(string $manifestPath, array $summary, array $perClipResults): void
    {
        // Not under context/changes/ — that folder is workflow-ephemeral (archived
        // once the change is done, read-only by convention afterward). storage/app/
        // matches this repo's existing pattern for generated/runtime files (see the
        // 'clips' disk in config/filesystems.php) and storage/app/.gitignore already
        // excludes loose files here, so the report never gets committed by accident.
        $outputPath = storage_path('app/eval-results.md');

        $lines = [];
        $lines[] = '# Eval results: analyses:eval-verdicts';
        $lines[] = '';
        $lines[] = 'Generated: '.now()->toIso8601String();
        $lines[] = 'Manifest: `'.$manifestPath.'`';
        $lines[] = '';
        $lines[] = '## Summary';
        $lines[] = '';
        $lines[] = '| Metric | Value |';
        $lines[] = '| --- | --- |';
        $lines[] = '| Clips | '.$summary['clip_count'].' |';
        $lines[] = '| Total runs | '.$summary['total_runs'].' |';
        $lines[] = '| p50 latency (ms) | '.$this->formatMs($summary['p50_latency_ms']).' |';
        $lines[] = '| p95 latency (ms) | '.$this->formatMs($summary['p95_latency_ms']).' |';
        $lines[] = '| Matches | '.$summary['matches'].' |';
        $lines[] = '| Mismatches | '.$summary['mismatches'].' |';
        $lines[] = '| Accuracy | '.($summary['accuracy'] !== null ? round($summary['accuracy'] * 100, 1).'%' : 'n/a (no foul/no_foul outcomes)').' |';
        $lines[] = '| Cannot assess (excluded from accuracy) | '.$summary['cannot_assess_count'].' |';
        $lines[] = '| Errors (excluded from accuracy) | '.$summary['error_count'].' |';
        $lines[] = '| Repeatable clips (same status across 3 runs) | '.$summary['repeatable_clips'].' |';
        $lines[] = '| Disagreed clips | '.$summary['disagreed_clips'].' |';
        $lines[] = '';
        $lines[] = '## Per-clip detail';
        $lines[] = '';
        $lines[] = '| Path | Expected | Run 1 | Run 2 | Run 3 | Repeatable |';
        $lines[] = '| --- | --- | --- | --- | --- | --- |';

        foreach ($perClipResults as $clipResult) {
            $runStatuses = array_map(
                fn (array $run) => $run['status'].' ('.$this->formatMs($run['latency_ms']).'ms)',
                $clipResult['runs'],
            );

            $lines[] = '| '.$clipResult['path'].' | '.$clipResult['expected_label'].' | '.
                implode(' | ', $runStatuses).' | '.($clipResult['repeatable'] ? 'yes' : 'no').' |';
        }

        $lines[] = '';

        file_put_contents($outputPath, implode("\n", $lines));

        $this->info("Results written to [{$outputPath}].");
    }

    private function formatMs(?float $ms): string
    {
        return $ms !== null ? (string) round($ms, 1) : 'n/a';
    }

    private function detectMimeType(string $absolutePath): string
    {
        $mime = @mime_content_type($absolutePath);

        return is_string($mime) && $mime !== '' ? $mime : 'video/mp4';
    }

    private function resolvePath(string $path): string
    {
        return str_starts_with($path, '/') ? $path : base_path($path);
    }
}
