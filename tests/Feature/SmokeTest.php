<?php

namespace Tests\Feature;

use Tests\TestCase;

class SmokeTest extends TestCase
{
    public function test_startup_pages_show_api_health(): void
    {
        foreach (['/', '/login'] as $path) {
            $this->get($path)->assertOk()->assertExactJson(['app' => config('app.name'), 'status' => 'ok']);
        }
    }
}
