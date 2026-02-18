<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * API ping endpoint is available.
     */
    public function test_api_ping_endpoint_returns_ok_response(): void
    {
        $response = $this->getJson('/api/ping');

        $response
            ->assertOk()
            ->assertJsonStructure([
                'status',
                'message',
                'timestamp',
            ])
            ->assertJson([
                'status' => 'ok',
            ]);
    }
}
