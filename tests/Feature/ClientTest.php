<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private User $admin;

    private User $manager;

    private User $staff;

    private User $other;

    private User $external;

    private array $client;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $key => $role) {
            $this->$key = User::create(['name' => $key, 'role' => $role, 'email' => $key.'@example.test', 'password' => 'testpass', 'is_active' => true]);
        }
        $this->staff->employee()->create(['employee_code' => 'E1', 'manager_id' => $this->manager->id]);
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'Other company']);
        $this->external->save();
        $this->client = ['name' => 'Outlet', 'owner_id' => $this->staff->id, 'latitude' => 0, 'longitude' => 0, 'visit_radius_m' => 100, 'custom_fields' => ['category' => 'Retail']];
    }

    private function createClient()
    {
        return $this->actingAs($this->manager)->postJson(self::API.'/clients', $this->client)->assertCreated()->json('id');
    }

    public function test_profiles_map_and_access(): void
    {
        $this->getJson(self::API.'/clients')->assertUnauthorized();
        $id = $this->createClient();
        $path = self::API."/clients/$id";
        $this->actingAs($this->staff)->getJson($path)->assertJsonPath('custom_fields.category', 'Retail');
        $this->patchJson($path, ['latitude' => 1])->assertForbidden();
        $this->patchJson($path, ['visit_radius_m' => null])->assertForbidden();
        $this->putJson($path, ['name' => 'New Store', 'phone' => '123'])->assertOk();
        $this->getJson(self::API.'/clients/map?q=Store')->assertJsonCount(1, 'data');
        $this->getJson(self::API.'/clients?q=Unknown')->assertJsonCount(0, 'data');
        $this->postJson(self::API.'/clients', ['name' => 'Bad', 'latitude' => 10])->assertUnprocessable();
        $this->postJson(self::API.'/clients', ['name' => 'Bad', 'custom_fields' => ['bad.key' => 'x']])->assertUnprocessable();
        $this->actingAs($this->admin)->patchJson($path, ['longitude' => 181])->assertUnprocessable();
        $this->postJson(self::API.'/clients', ['owner_id' => $this->external->id] + $this->client)->assertNotFound();
        $this->getJson($path.'/activity')->assertJsonCount(2, 'data')->assertJsonPath('data.0.event', 'client_updated');
        foreach ([$this->other, $this->external] as $actor) {
            $this->actingAs($actor)->getJson($path)->assertNotFound();
            $this->getJson($path.'/activity')->assertNotFound();
            $this->getJson(self::API.'/clients/map')->assertJsonCount(0, 'data');
            $this->postJson(self::API.'/visits', ['client_id' => $id])->assertNotFound();
        }
    }

    public function test_planned_visit_photo_and_history(): void
    {
        Storage::fake('local');
        $id = $this->createClient();
        $plan = $this->postJson(self::API."/clients/$id/plans", ['type' => 'visit', 'scheduled_at' => now()->addHour()->toISOString()])->assertCreated()->json('id');
        $this->patchJson(self::API."/client-plans/$plan", ['status' => 'completed'])->assertConflict();
        $data = ['client_id' => $id, 'plan_id' => $plan];
        $path = self::API.'/visits';
        $this->actingAs($this->staff)->postJson($path, $data)->assertUnprocessable();
        $this->postJson($path, $data + ['latitude' => 0, 'longitude' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('visits', 0);
        $photo = UploadedFile::fake()->createWithContent('visit.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $data += ['latitude' => 0, 'longitude' => 0.0001, 'notes' => 'Arrived'];
        $visit = $this->postJson($path, $data + ['photo' => $photo])->assertCreated()->assertJsonPath('geo_verified', true)->assertJsonPath('distance_m', 11.12)->assertJsonPath('has_photo', true)->assertJsonMissingPath('photo_path')->json('id');
        $this->postJson($path, $data)->assertConflict();
        $this->getJson(self::API.'/client-plans?status=completed')->assertJsonCount(1, 'data');
        $this->postJson("$path/$visit/check-out", ['outcome' => 'Sold'])->assertJsonPath('outcome', 'Sold');
        $this->postJson("$path/$visit/check-out")->assertConflict();
        $this->actingAs($this->manager)->get("$path/$visit/photo")->assertOk();
        $this->getJson("$path?client_id=$id")->assertJsonCount(1, 'data');
        $this->getJson(self::API."/clients/$id/activity")->assertJsonCount(5, 'data');
        foreach ([$this->other, $this->external] as $actor) {
            $this->actingAs($actor)->getJson("$path/$visit")->assertNotFound();
            $this->getJson("$path/$visit/photo")->assertNotFound();
            $this->getJson(self::API.'/client-plans')->assertJsonCount(0, 'data');
            $this->patchJson(self::API."/client-plans/$plan", ['status' => 'cancelled'])->assertNotFound();
        }
    }

    public function test_follow_ups_meetings_and_unrestricted_visits(): void
    {
        $id = $this->actingAs($this->staff)->postJson(self::API.'/clients', ['name' => 'Unmapped'])->assertCreated()->json('id');
        $this->getJson(self::API.'/clients/map')->assertJsonCount(0, 'data');
        $this->postJson(self::API.'/visits', ['client_id' => $id])->assertCreated()->assertJsonPath('geo_verified', false);
        $path = self::API."/clients/$id/plans";
        $this->postJson($path, ['type' => 'meeting', 'scheduled_at' => now()->subHour()->toISOString()])->assertUnprocessable();
        foreach (['meeting' => 'cancelled', 'follow_up' => 'completed'] as $type => $status) {
            $plan = $this->postJson($path, ['type' => $type, 'scheduled_at' => now()->addHour()->toISOString()])->assertCreated()->json('id');
            $url = self::API."/client-plans/$plan";
            $this->patchJson($url, ['scheduled_at' => now()->addDay()->toISOString()])->assertOk();
            $this->patchJson($url, ['status' => $status])->assertJsonPath('status', $status);
            $this->patchJson($url, ['status' => 'cancelled'])->assertConflict();
        }
        $this->assertDatabaseCount('client_plans', 2);
    }

    public function test_legacy_visit_cannot_expose_another_company(): void
    {
        $id = $this->createClient();
        $visit = Visit::create(['user_id' => $this->external->id, 'client_id' => $id, 'check_in_at' => now()]);
        foreach ([$this->external, $this->admin] as $actor) {
            $this->actingAs($actor)->getJson(self::API.'/visits?scope=team')->assertJsonCount(0,'data');
            $this->getJson(self::API."/visits/$visit->id")->assertNotFound();
        }
    }
}
