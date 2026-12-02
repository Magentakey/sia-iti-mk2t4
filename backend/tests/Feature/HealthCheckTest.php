<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_check_returns_envelope(): void
    {
        $this->getJson('/api/v1/health-check')
            ->assertOk()
            ->assertJsonStructure(['success', 'code', 'message', 'data', 'meta', 'error'])
            ->assertJson(['success' => true]);
    }
}
