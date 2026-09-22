<?php

namespace Tests\Feature;

use Tests\TestCase;

class RequestIdLoggingTest extends TestCase
{
    public function test_response_carries_a_request_id_header()
    {
        $response = $this->get('/up');

        $response->assertOk();
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
    }

    public function test_railways_own_request_id_is_reused_when_present()
    {
        $response = $this->withHeader('X-Railway-Request-Id', 'abc123')->get('/up');

        $response->assertHeader('X-Request-Id', 'abc123');
    }
}
