<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_up_endpoint_is_healthy_when_the_database_is_reachable()
    {
        $response = $this->get('/up');

        $response->assertOk();
    }
}
