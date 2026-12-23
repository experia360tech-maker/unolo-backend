<?php

namespace Tests\Feature;

use App\Models\CustomRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocationLookupTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/locations/';

    private const SEARCH = self::BASE.'search?q=Delhi';

    protected function setUp(): void
    {
        parent::setUp();
        config(['geoapify.key' => 'fake-key', 'geoapify.url' => 'https://api.geoapify.com']);
        Http::preventStrayRequests();
    }

    private function employee(): User
    {
        return User::create(['name' => 'Test', 'email' => 'test@example.test', 'password' => 'testpassword', 'role' => 'employee', 'is_active' => true]);
    }

    public function test_access_and_validation_before_lookup(): void
    {
        Http::fake();
        $this->getJson(self::SEARCH)->assertUnauthorized();
        $this->actingAs($user = $this->employee());
        $this->getJson(self::BASE.'search?q=A')->assertUnprocessable();
        $this->getJson(self::BASE.'reverse?latitude=91')->assertJsonValidationErrors(['latitude', 'longitude']);
        $role = new CustomRole;
        $role->forceFill(['company_id' => $user->company_id, 'name' => 'Restricted', 'permissions' => ['crm.read']])->save();
        $user->custom_role_id = $role->id;
        $this->getJson(self::SEARCH)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_three_operations_and_cache(): void
    {
        $place = ['formatted' => 'Delhi, India', 'lat' => 28.6, 'lon' => 77.2, 'private' => 'hidden'];
        Http::fake(['*' => Http::response(['results' => [$place]])]);
        $this->actingAs($this->employee());
        foreach (['search?q=Delhi', 'autocomplete?q=Delhi', 'reverse?latitude=0&longitude=0'] as $path) {
            $this->getJson(self::BASE.$path)->assertOk()->assertJsonPath('data.0.address', 'Delhi, India')
                ->assertJsonPath('data.0.longitude', 77.2)->assertJsonMissingPath('data.0.private');
        }
        $this->getJson(self::SEARCH)->assertOk();
        Http::assertSentCount(3);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/reverse?') && $r['lat'] == 0 && $r['lon'] == 0 && $r['apiKey'] === 'fake-key');
    }

    public function test_failures_are_not_cached_and_empty_results_are_valid(): void
    {
        $this->actingAs($this->employee());
        Http::fakeSequence()->push('secret', 429)->push(['results' => [[]]])->push(['results' => []]);
        $this->getJson(self::SEARCH)->assertStatus(503)->assertDontSee('secret');
        $this->getJson(self::SEARCH)->assertStatus(502);
        $this->getJson(self::SEARCH)->assertOk()->assertJsonCount(0, 'data');
        config(['geoapify.key' => null]);
        $this->getJson(self::SEARCH)->assertStatus(503);
    }

    public function test_shared_throttle(): void
    {
        $this->actingAs($this->employee());
        Http::fake(['*' => Http::response(['results' => []])]);
        for ($i = 0; $i < 30; $i++) {
            $this->getJson(self::SEARCH)->assertOk();
        }
        $this->getJson(self::BASE.'autocomplete?q=Delhi')->assertStatus(429);
    }
}
