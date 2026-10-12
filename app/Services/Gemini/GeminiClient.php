<?php

namespace App\Services\Gemini;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * Self-contained client for Gemini verdicts — no dependency on Analysis or
 * a job. Hides the difference between the two upload paths (inline base64
 * vs. the resumable Files API) behind a single `analyze()` entry point.
 */
class GeminiClient
{
    /**
     * Encodes prompt_version=foul_v2 for Phase 3 to record on every verdict.
     */
    public const PROMPT_VERSION = 'foul_v2';

    private const API_BASE = 'https://generativelanguage.googleapis.com/v1beta';

    private const UPLOAD_URL = 'https://generativelanguage.googleapis.com/upload/v1beta/files';

    /**
     * Files up to this size are sent inline (base64 in the request body);
     * larger files (up to Phase 1's 50MB upload limit) go through the
     * resumable Files API instead.
     */
    private const INLINE_MAX_BYTES = 20 * 1024 * 1024;

    private const FILE_API_POLL_INTERVAL_SECONDS = 1;

    private const FILE_API_POLL_TIMEOUT_SECONDS = 20;

    /**
     * Caps how much of the clip Gemini actually has to watch, to keep the
     * request inside the pipeline's time budget.
     */
    private const VIDEO_END_OFFSET = '30s';

    private const TEMPERATURE = 0.1;

    private ?string $promptText = null;

    /**
     * Analyze a clip and return a validated verdict. Never returns a
     * `foul`/`no_foul` result without reasoning — an invalid or unusable
     * response is always a GeminiInvalidResponseException instead.
     */
    public function analyze(string $absolutePath, string $mimeType): GeminiVerdictResult
    {
        $size = @filesize($absolutePath);

        if ($size === false) {
            throw new GeminiInvalidResponseException("Unable to read clip file at [{$absolutePath}].");
        }

        try {
            if ($size <= self::INLINE_MAX_BYTES) {
                return $this->generate($this->buildInlinePart($absolutePath, $mimeType));
            }

            return $this->analyzeViaFilesApi($absolutePath, $mimeType, $size);
        } catch (ConnectionException $e) {
            throw new GeminiUnavailableException(
                "Gemini request failed: connection error ({$e->getMessage()}).",
                previous: $e,
            );
        } catch (RequestException $e) {
            throw $this->toUnavailableException($e);
        }
    }

    /**
     * @throws GeminiUnavailableException|GeminiInvalidResponseException
     */
    private function analyzeViaFilesApi(string $absolutePath, string $mimeType, int $size): GeminiVerdictResult
    {
        $file = $this->uploadToFilesApi($absolutePath, $mimeType, $size);

        try {
            $this->waitUntilActive($file['name']);

            return $this->generate($this->buildFilePart($file['uri'], $mimeType));
        } finally {
            $this->deleteFile($file['name']);
        }
    }

    /**
     * @param  array<string, mixed>  $mediaPart
     */
    private function generate(array $mediaPart): GeminiVerdictResult
    {
        $response = $this->http()->post(
            $this->apiBase().'/models/'.$this->model().':generateContent',
            [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [
                            ['text' => $this->prompt()],
                            $mediaPart,
                        ],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => self::TEMPERATURE,
                    'responseMimeType' => 'application/json',
                    'responseSchema' => $this->responseSchema(),
                    'mediaResolution' => 'MEDIA_RESOLUTION_LOW',
                ],
            ],
        );

        return $this->parseResponse($response->json() ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildInlinePart(string $absolutePath, string $mimeType): array
    {
        $contents = file_get_contents($absolutePath);

        if ($contents === false) {
            throw new GeminiInvalidResponseException("Unable to read clip file at [{$absolutePath}].");
        }

        return [
            'inlineData' => [
                'mimeType' => $mimeType,
                'data' => base64_encode($contents),
            ],
            'videoMetadata' => [
                'endOffset' => self::VIDEO_END_OFFSET,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFilePart(string $fileUri, string $mimeType): array
    {
        return [
            'fileData' => [
                'mimeType' => $mimeType,
                'fileUri' => $fileUri,
            ],
            'videoMetadata' => [
                'endOffset' => self::VIDEO_END_OFFSET,
            ],
        ];
    }

    /**
     * Resumable upload per the Files API protocol: a "start" request that
     * returns an upload URL, then an "upload, finalize" request with the
     * raw bytes.
     *
     * @return array{name: string, uri: string}
     */
    private function uploadToFilesApi(string $absolutePath, string $mimeType, int $size): array
    {
        $start = $this->http()->withHeaders([
            'X-Goog-Upload-Protocol' => 'resumable',
            'X-Goog-Upload-Command' => 'start',
            'X-Goog-Upload-Header-Content-Length' => (string) $size,
            'X-Goog-Upload-Header-Content-Type' => $mimeType,
        ])->post(self::UPLOAD_URL, [
            'file' => ['display_name' => basename($absolutePath)],
        ]);

        $uploadUrl = $start->header('X-Goog-Upload-URL');

        if (! is_string($uploadUrl) || $uploadUrl === '') {
            throw new GeminiUnavailableException('Gemini Files API did not return an upload URL.');
        }

        $contents = file_get_contents($absolutePath);

        if ($contents === false) {
            throw new GeminiInvalidResponseException("Unable to read clip file at [{$absolutePath}].");
        }

        $finalize = $this->http()
            ->withHeaders([
                'X-Goog-Upload-Command' => 'upload, finalize',
                'X-Goog-Upload-Offset' => '0',
            ])
            ->withBody($contents, $mimeType)
            ->post($uploadUrl);

        $name = $finalize->json('file.name');
        $uri = $finalize->json('file.uri');

        if (! is_string($name) || ! is_string($uri)) {
            throw new GeminiUnavailableException('Gemini Files API upload response was missing the file name/uri.');
        }

        return ['name' => $name, 'uri' => $uri];
    }

    /**
     * Polls files.get every second until the file is ACTIVE, up to ~20s.
     */
    private function waitUntilActive(string $name): void
    {
        $deadline = microtime(true) + self::FILE_API_POLL_TIMEOUT_SECONDS;

        while (true) {
            $state = $this->http()->get(self::API_BASE.'/'.$name)->json('state');

            if ($state === 'ACTIVE') {
                return;
            }

            if ($state === 'FAILED') {
                throw new GeminiUnavailableException("Gemini Files API upload failed for [{$name}].");
            }

            if (microtime(true) >= $deadline) {
                throw new GeminiUnavailableException(
                    "Gemini Files API upload for [{$name}] did not become ACTIVE within ".self::FILE_API_POLL_TIMEOUT_SECONDS.'s.',
                );
            }

            sleep(self::FILE_API_POLL_INTERVAL_SECONDS);
        }
    }

    /**
     * Best-effort cleanup — a failure here must not turn a successful
     * verdict into an exception.
     */
    private function deleteFile(string $name): void
    {
        try {
            $this->http()->delete(self::API_BASE.'/'.$name);
        } catch (ConnectionException|RequestException $e) {
            Log::warning('Failed to delete Gemini file after use.', [
                'name' => $name,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function parseResponse(array $body): GeminiVerdictResult
    {
        // Best-effort only: a GeminiUnavailable/InvalidResponse exception
        // path never reaches here, so a failed analysis never gets a token
        // count — that cost is genuinely unknown, not zero.
        $promptTokens = data_get($body, 'usageMetadata.promptTokenCount');
        $completionTokens = data_get($body, 'usageMetadata.candidatesTokenCount');
        $promptTokens = is_int($promptTokens) ? $promptTokens : null;
        $completionTokens = is_int($completionTokens) ? $completionTokens : null;

        $blockReason = data_get($body, 'promptFeedback.blockReason');

        if (is_string($blockReason) && $blockReason !== '') {
            return $this->cannotAssessResult(
                "Gemini zablokował odpowiedź (blockReason={$blockReason}).",
                $promptTokens,
                $completionTokens,
            );
        }

        $candidate = data_get($body, 'candidates.0');

        if (! is_array($candidate)) {
            throw new GeminiInvalidResponseException('Gemini response contained no candidates.');
        }

        $finishReason = data_get($candidate, 'finishReason');

        if ($finishReason === 'SAFETY') {
            return $this->cannotAssessResult(
                'Gemini oznaczył materiał jako niebezpieczny (finishReason=SAFETY) i nie wydał werdyktu.',
                $promptTokens,
                $completionTokens,
            );
        }

        if ($finishReason === 'MAX_TOKENS') {
            throw new GeminiInvalidResponseException('Gemini response was truncated (finishReason=MAX_TOKENS) before completing the JSON payload.');
        }

        $text = data_get($candidate, 'content.parts.0.text');

        if (! is_string($text) || trim($text) === '') {
            throw new GeminiInvalidResponseException('Gemini response contained no text payload.');
        }

        try {
            $decoded = json_decode($text, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new GeminiInvalidResponseException('Gemini response was not valid JSON.', previous: $e);
        }

        return $this->buildResult($decoded, $promptTokens, $completionTokens);
    }

    private function cannotAssessResult(string $reasoning, ?int $promptTokens = null, ?int $completionTokens = null): GeminiVerdictResult
    {
        return new GeminiVerdictResult(
            status: GeminiVerdictResult::STATUS_CANNOT_ASSESS,
            reasoning: $reasoning,
            lawReference: null,
            confidence: null,
            cannotAssessReason: GeminiVerdictResult::CANNOT_ASSESS_UNCLEAR,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
        );
    }

    private function buildResult(mixed $decoded, ?int $promptTokens = null, ?int $completionTokens = null): GeminiVerdictResult
    {
        if (! is_array($decoded)) {
            throw new GeminiInvalidResponseException('Gemini response JSON was not an object.');
        }

        $status = $decoded['status'] ?? null;

        if (! in_array($status, [
            GeminiVerdictResult::STATUS_FOUL,
            GeminiVerdictResult::STATUS_NO_FOUL,
            GeminiVerdictResult::STATUS_CANNOT_ASSESS,
        ], true)) {
            throw new GeminiInvalidResponseException('Gemini response had an unexpected or missing status.');
        }

        $reasoning = is_string($decoded['reasoning'] ?? null) ? trim($decoded['reasoning']) : '';

        // Guardrail (PRD): never return a foul/no_foul verdict without
        // reasoning — that response becomes an exception, never a verdict.
        if ($reasoning === '' && $status !== GeminiVerdictResult::STATUS_CANNOT_ASSESS) {
            throw new GeminiInvalidResponseException('Gemini returned a verdict without reasoning.');
        }

        $isCommittedVerdict = in_array($status, [
            GeminiVerdictResult::STATUS_FOUL,
            GeminiVerdictResult::STATUS_NO_FOUL,
        ], true);

        // Guardrail: never return a foul/no_foul verdict without a
        // confidence value — same "never show an unreliable verdict"
        // principle as the reasoning check above.
        if ($isCommittedVerdict && ! is_numeric($decoded['confidence'] ?? null)) {
            throw new GeminiInvalidResponseException('Gemini returned a foul/no_foul verdict without a confidence value.');
        }

        $cannotAssessReason = $decoded['cannot_assess_reason'] ?? null;

        if (! in_array($cannotAssessReason, GeminiVerdictResult::CANNOT_ASSESS_REASONS, true)) {
            $cannotAssessReason = GeminiVerdictResult::CANNOT_ASSESS_UNCLEAR;
        }

        $confidence = $decoded['confidence'] ?? null;

        return new GeminiVerdictResult(
            status: $status,
            reasoning: $reasoning !== '' ? $reasoning : 'Model nie podał uzasadnienia.',
            lawReference: is_string($decoded['law_reference'] ?? null) ? $decoded['law_reference'] : null,
            confidence: is_numeric($confidence) ? (float) $confidence : null,
            cannotAssessReason: $status === GeminiVerdictResult::STATUS_CANNOT_ASSESS ? $cannotAssessReason : null,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
        );
    }

    private function toUnavailableException(RequestException $e): GeminiUnavailableException
    {
        $status = $e->response->status();
        $body = $e->response->json();
        $errorStatus = data_get($body, 'error.status');
        $errorMessage = data_get($body, 'error.message');

        if (in_array($status, [401, 403], true) || in_array($errorStatus, ['API_KEY_INVALID', 'PERMISSION_DENIED'], true)) {
            return new GeminiUnavailableException(
                "Gemini rejected the request: invalid API key or billing is not enabled (HTTP {$status}".
                    ($errorMessage ? ": {$errorMessage}" : '').').',
                previous: $e,
            );
        }

        return new GeminiUnavailableException(
            "Gemini request failed after exhausting retries (HTTP {$status}".
                ($errorMessage ? ": {$errorMessage}" : '').').',
            previous: $e,
        );
    }

    private function http(): PendingRequest
    {
        return Http::withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
            ->timeout(45)
            ->retry(2, 10000, when: fn ($exception) => $exception instanceof ConnectionException
                || in_array($exception->response?->status(), [429, 500, 502, 503, 504], true));
    }

    private function model(): string
    {
        return (string) config('services.gemini.model');
    }

    /**
     * Defaults to the real Gemini URL; overridden only in the Dusk
     * environment (`.env.dusk.local`'s GEMINI_BASE_URL), which redirects
     * `generate()` at a local fake endpoint instead of the real API.
     */
    private function apiBase(): string
    {
        return config('services.gemini.base_url') ?: self::API_BASE;
    }

    private function prompt(): string
    {
        return $this->promptText ??= (string) file_get_contents(resource_path('prompts/foul_v2.md'));
    }

    /**
     * Gemini's structured-output response schema (a restricted OpenAPI
     * subset) — forces the shape below on every generateContent call.
     *
     * @return array<string, mixed>
     */
    private function responseSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'status' => [
                    'type' => 'STRING',
                    'enum' => [
                        GeminiVerdictResult::STATUS_FOUL,
                        GeminiVerdictResult::STATUS_NO_FOUL,
                        GeminiVerdictResult::STATUS_CANNOT_ASSESS,
                    ],
                ],
                'reasoning' => [
                    'type' => 'STRING',
                    'minLength' => '20',
                ],
                'law_reference' => [
                    'type' => 'STRING',
                    'nullable' => true,
                ],
                'confidence' => [
                    'type' => 'NUMBER',
                    'nullable' => true,
                    'minimum' => '0',
                    'maximum' => '1',
                ],
                'cannot_assess_reason' => [
                    'type' => 'STRING',
                    'enum' => GeminiVerdictResult::CANNOT_ASSESS_REASONS,
                    'nullable' => true,
                ],
            ],
            'required' => ['status', 'reasoning'],
        ];
    }
}
