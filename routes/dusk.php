<?php

use Illuminate\Support\Facades\Route;

/**
 * Fake Gemini `generateContent` endpoint for the Dusk smoke test
 * (upload-verdict-flow-smoke-test, Phase 2). Registered unconditionally but
 * gated at request time via `fake_endpoint` — route registration itself
 * happens once, at application boot, before a test's own setUp() body runs,
 * so a boot-time conditional `require` can't react to a `config([...])`
 * override set later the way the rest of this repo's Feature tests toggle
 * config (see AnalyzeClipJobTest::setUp()). Only reachable when
 * GEMINI_FAKE_ENDPOINT=true (set in `.env.dusk.local`, unset — so 404 — in
 * every other environment including `.env`/`.env.example` and phpunit's
 * testing env).
 *
 * Returns a fixed, deterministic `foul` verdict shaped exactly like
 * GeminiClient::parseResponse() expects: one candidate, finishReason=STOP,
 * and a JSON-encoded text payload matching the response schema. Not behind
 * auth/verified middleware — GeminiClient calls this server-to-server, not
 * through a logged-in browser session.
 */
Route::post('_dusk-testing/gemini/v1beta/models/{model}:generateContent', function () {
    abort_unless(config('services.gemini.fake_endpoint'), 404);

    return response()->json([
        'candidates' => [
            [
                'finishReason' => 'STOP',
                'content' => [
                    'parts' => [
                        ['text' => json_encode([
                            'status' => 'foul',
                            'reasoning' => 'Deterministic Dusk smoke-test verdict: clear high-risk contact with the opponent.',
                            'law_reference' => 'art. 12 §3',
                            'confidence' => 0.9,
                        ])],
                    ],
                ],
            ],
        ],
    ]);
})->where('model', '[^:/]+')->name('dusk-testing.gemini.generate-content');
