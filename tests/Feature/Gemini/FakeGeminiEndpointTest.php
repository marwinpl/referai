<?php

namespace Tests\Feature\Gemini;

use Tests\TestCase;

class FakeGeminiEndpointTest extends TestCase
{
    public function test_returns_404_when_fake_endpoint_is_disabled(): void
    {
        // Unset in the normal test env (config/services.php's default) —
        // asserted explicitly so this test also pins the "off by default"
        // guarantee, not just the "on" shape below.
        $response = $this->postJson('/_dusk-testing/gemini/v1beta/models/gemini-test-model:generateContent');

        $response->assertNotFound();
    }

    public function test_returns_a_deterministic_foul_verdict_shaped_like_gemini_when_enabled(): void
    {
        config(['services.gemini.fake_endpoint' => true]);

        $response = $this->postJson('/_dusk-testing/gemini/v1beta/models/gemini-test-model:generateContent');

        $response->assertOk();
        $response->assertJsonPath('candidates.0.finishReason', 'STOP');

        $text = $response->json('candidates.0.content.parts.0.text');
        $this->assertIsString($text);

        $payload = json_decode($text, associative: true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('foul', $payload['status']);
        $this->assertGreaterThanOrEqual(20, strlen($payload['reasoning']));
        $this->assertArrayHasKey('law_reference', $payload);
        $this->assertArrayHasKey('confidence', $payload);
    }
}
