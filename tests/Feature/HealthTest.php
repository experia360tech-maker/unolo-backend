<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_readiness_is_public_and_uncached(): void
    {
        $response = $this->getJson('/api/v1/health')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_failure_hides_connection_details(): void
    {
        DB::shouldReceive('select')->once()->with('SELECT 1')->andThrow(new RuntimeException('private details'));
        $this->getJson('/api/v1/health')->assertStatus(503)->assertExactJson(['status' => 'unavailable']);
    }
}
