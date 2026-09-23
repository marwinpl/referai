<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class GeminiPing extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'gemini:ping';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send a minimal text-only request to Gemini to verify the API key, billing, and outbound network (run manually after deploy)';

    /**
     * A minimal, cheap text-only call made directly (not via
     * GeminiClient::analyze(), which is video-specific and expects a real
     * clip file) — this only needs to prove the key/billing/network work.
     */
    public function handle(): int
    {
        $key = config('services.gemini.key');
        $model = config('services.gemini.model');

        if (! is_string($key) || $key === '') {
            $this->error('GEMINI_API_KEY is not set.');

            return self::FAILURE;
        }

        if (! is_string($model) || $model === '') {
            $this->error('GEMINI_MODEL is not set.');

            return self::FAILURE;
        }

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $key])
                ->timeout(15)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => 'Reply with exactly one word: pong']],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0,
                        'maxOutputTokens' => 16,
                    ],
                ]);

            $response->throw();
        } catch (ConnectionException $e) {
            $this->error("Network error reaching Gemini: {$e->getMessage()}");

            return self::FAILURE;
        } catch (RequestException $e) {
            $status = $e->response->status();
            $body = $e->response->json();
            $errorStatus = data_get($body, 'error.status');
            $errorMessage = data_get($body, 'error.message', $e->getMessage());

            if (in_array($status, [401, 403], true) || in_array($errorStatus, ['API_KEY_INVALID', 'PERMISSION_DENIED'], true)) {
                $this->error("Gemini rejected the API key (HTTP {$status}): {$errorMessage}");
            } else {
                $this->error("Gemini request failed (HTTP {$status}): {$errorMessage}");
            }

            return self::FAILURE;
        }

        $text = data_get($response->json(), 'candidates.0.content.parts.0.text', '(empty response)');

        $this->info("Gemini reachable. Model [{$model}] replied: ".trim((string) $text));

        return self::SUCCESS;
    }
}
