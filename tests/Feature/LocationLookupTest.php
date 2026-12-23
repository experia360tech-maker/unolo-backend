<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CustomRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_reverse_reports_provider_distance_and_nullable_confidence(): void
    {
        $this->actingAs($this->employee());
        Http::fakeSequence()->push(['results' => [[
            'formatted' => 'Courtyard by Marriott Navi Mumbai', 'lat' => 19.0433555, 'lon' => 73.0269446,
            'distance' => 304.76580332, 'result_type' => 'amenity', 'rank' => ['popularity' => 2.46],
        ]]])->push(['results' => [[
            'formatted' => 'Office', 'lat' => 0, 'lon' => 0.001,
            'result_type' => 'building', 'rank' => ['confidence' => 0.87],
        ]]]);
        $this->getJson(self::BASE.'reverse?latitude=19.045387&longitude=73.028891')->assertOk()
            ->assertJsonStructure(['data' => [['confidence']]])
            ->assertJsonPath('data.0.confidence', null)->assertJsonPath('data.0.distance_m', 304.77)
            ->assertJsonPath('data.0.result_type', 'amenity');
        $this->getJson(self::BASE.'reverse?latitude=0&longitude=0')->assertOk()
            ->assertJsonPath('data.0.confidence', 0.87)->assertJsonPath('data.0.distance_m', 111.19)
            ->assertJsonPath('data.0.result_type', 'building');
    }

    public function test_site_priority_edits_and_client_fallback_without_provider(): void
    {
        Http::fake();
        config(['geoapify.key' => null]);
        $employee = $this->employee();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password', 'role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);
        $url = self::BASE.'reverse?latitude=19.045387&longitude=73.028891';
        $point = ['latitude' => 19.045387, 'longitude' => 73.028891];
        Client::create($point + ['name' => 'Client', 'address' => 'Unit 5', 'visit_radius_m' => 50, 'owner_id' => $employee->id, 'created_by' => $admin->id]);
        $other = $this->postJson(self::BASE.'geofences', ['name' => 'Far', 'latitude' => 19.0457, 'radius_m' => 100] + $point)->assertCreated()->json('id');
        $id = $this->postJson(self::BASE.'geofences', ['name' => 'Plan S', 'address' => 'Opposite stadium', 'latitude' => 19.045487, 'radius_m' => 50] + $point)->assertCreated()->json('id');
        $this->actingAs($employee)->getJson($url)->assertOk()->assertJsonPath('data.0.source', 'geofence')
            ->assertJsonPath('data.0.name', 'Plan S')->assertJsonPath('data.0.address', 'Opposite stadium')
            ->assertJsonPath('data.0.distance_m', 11.12)->assertJsonPath('attribution', null);
        $this->actingAs($admin)->patchJson(self::BASE.'geofences/'.$id, ['address' => null])->assertOk();
        $this->getJson($url)->assertJsonPath('data.0.address', 'Plan S');
        $this->patchJson(self::BASE.'geofences/'.$id, ['radius_m' => 10])->assertOk();
        $this->deleteJson(self::BASE.'geofences/'.$other)->assertNoContent();
        $this->actingAs($employee)->getJson($url)->assertJsonPath('data.0.source', 'client')->assertJsonPath('data.0.address', 'Unit 5');
        Http::assertNothingSent();
    }

    public function test_reverse_is_scoped_and_provider_cache_cannot_hide_new_matches(): void
    {
        Http::fake(['*' => Http::response(['results' => [['formatted' => 'Nearby', 'lat' => 0, 'lon' => 0]]])]);
        $this->actingAs($user = $this->employee());
        $url = self::BASE.'reverse?latitude=0&longitude=0';
        $point = ['latitude' => 0, 'longitude' => 0];
        $foreign = DB::table('companies')->insertGetId(['name' => 'Foreign']);
        DB::table('geofences')->insert($point + ['company_id' => $foreign, 'radius_m' => 50, 'name' => 'Private']);
        $peer = User::create(['name' => 'Peer', 'email' => 'peer@example.test', 'password' => 'password', 'role' => 'employee', 'is_active' => true]);
        $client = Client::create($point + ['name' => 'Office', 'owner_id' => $peer->id, 'created_by' => $peer->id, 'visit_radius_m' => 50]);
        $this->getJson($url)->assertJsonPath('data.0.source', 'geoapify');
        $client->owner_id = $user->id;
        $client->save();
        $this->getJson($url)->assertJsonPath('data.0.source', 'client');
        $role = new CustomRole;
        $role->forceFill(['company_id' => $user->company_id, 'name' => 'Locations', 'permissions' => ['locations.read']])->save();
        $user->custom_role_id = $role->id;
        $this->getJson($url)->assertJsonPath('data.0.source', 'geoapify');
        Http::assertSentCount(1);
    }
}
