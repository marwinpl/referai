<?php

namespace App\Jobs;

use App\Models\Analysis;
use App\Services\Gemini\GeminiClient;
use App\Services\Gemini\GeminiInvalidResponseException;
use App\Services\Gemini\GeminiRateLimiter;
use App\Services\Gemini\GeminiUnavailableException;
use App\Services\Gemini\GeminiVerdictResult;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Orchestrates one analysis run: rate limit check -> Gemini call -> persisted
 * verdict/error. Runs on the already-running queue:work process, so a slow
 * Gemini call never blocks the upload HTTP request.
 */
class AnalyzeClip implements ShouldQueue
{
    use Queueable;

    /**
     * Retries on a transient Gemini failure already happen inside
     * GeminiClient (HTTP-level retry/backoff) — a queue-level retry here
     * would mean paying for a second Gemini call.
     */
    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $analysisId) {}

    public function handle(GeminiClient $client, GeminiRateLimiter $rateLimiter): void
    {
        Log::withContext(['analysis_id' => $this->analysisId]);

        $analysis = Analysis::findOrFail($this->analysisId);

        $analysis->status = Analysis::STATUS_PROCESSING;
        $analysis->started_at = now();
        $analysis->save();

        if ($rateLimiter->tooManyForUser($analysis->user_id)) {
            $this->recordFailure($analysis, Analysis::ERROR_RATE_LIMITED);

            return;
        }

        if ($rateLimiter->tooManyGlobally()) {
            $this->recordFailure($analysis, Analysis::ERROR_DAILY_CAP_EXCEEDED);

            return;
        }

        $rateLimiter->hit($analysis->user_id);

        try {
            $result = $client->analyze(
                Storage::disk('clips')->path($analysis->path),
                $analysis->mime,
            );

            $this->applyResult($analysis, $result);
        } catch (GeminiUnavailableException $e) {
            Log::warning('Gemini unavailable while analyzing clip.', ['error' => $e->getMessage()]);
            $this->recordFailure($analysis, Analysis::ERROR_GEMINI_UNAVAILABLE);
        } catch (GeminiInvalidResponseException $e) {
            Log::warning('Gemini returned an invalid response while analyzing clip.', ['error' => $e->getMessage()]);
            $this->recordFailure($analysis, Analysis::ERROR_GEMINI_INVALID_RESPONSE);
        }
    }

    private function applyResult(Analysis $analysis, GeminiVerdictResult $result): void
    {
        $analysis->status = $result->status === GeminiVerdictResult::STATUS_CANNOT_ASSESS
            ? Analysis::STATUS_CANNOT_ASSESS
            : Analysis::STATUS_SUCCEEDED;
        $analysis->verdict = $result->status === GeminiVerdictResult::STATUS_CANNOT_ASSESS ? null : $result->status;
        $analysis->reasoning = $result->reasoning;
        $analysis->law_reference = $result->lawReference;
        $analysis->confidence = $result->confidence;
        $analysis->cannot_assess_reason = $result->cannotAssessReason;
        $analysis->prompt_tokens = $result->promptTokens;
        $analysis->completion_tokens = $result->completionTokens;

        $this->finalize($analysis);
    }

    private function recordFailure(Analysis $analysis, string $errorCode): void
    {
        $analysis->status = Analysis::STATUS_FAILED;
        $analysis->error_code = $errorCode;

        $this->finalize($analysis);
    }

    /**
     * Stamps the columns every terminal outcome (success, cannot-assess, or
     * failure) shares, then persists.
     */
    private function finalize(Analysis $analysis): void
    {
        $finishedAt = now();

        $analysis->finished_at = $finishedAt;
        $analysis->latency_ms = $analysis->started_at !== null
            ? (int) $analysis->started_at->diffInMilliseconds($finishedAt)
            : null;
        $analysis->model = config('services.gemini.model');
        $analysis->prompt_version = GeminiClient::PROMPT_VERSION;

        $analysis->save();
    }
}
