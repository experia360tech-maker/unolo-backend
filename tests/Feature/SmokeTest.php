<?php
namespace Tests\Feature;
use Tests\TestCase;
class SmokeTest extends TestCase { public function test_home_redirects_to_login(): void { $this->get('/')->assertRedirect('/login'); } }
