<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\LocationPing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BeatTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/beats';

    private const VISIT = '/api/v1/visits';

    private User $manager;

    private User $admin;

    private User $staff;

    private User $other;

    private array $route;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->utc()->setDate(2026, 12, 16)->setTime(18, 31));
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee', 'other' => 'employee'] as $key => $role) {
            $this->$key = User::create(['name' => $key, 'role' => $role, 'email' => $key.'@example.test', 'password' => 'testing1', 'is_active' => true]);
        }
        $this->staff->employee()->create(['employee_code' => 'B1', 'manager_id' => $this->manager->id]);
        $ids = [];
        foreach ([0, 2, 1] as $longitude) {
            $ids[] = Client::create(['name' => 'Shop '.$longitude, 'owner_id' => $this->staff->id, 'created_by' => $this->manager->id, 'latitude' => 0, 'longitude' => $longitude, 'visit_radius_m' => 100])->id;
        }
        $this->route = ['name' => 'Central', 'user_id' => $this->staff->id, 'client_ids' => $ids, 'work_date' => '2026-12-17'];
    }

    private function createBeat(array $extra = []): int
    {
        return $this->actingAs($this->manager)->postJson(self::API, $extra + $this->route)->assertCreated()->json('data.0.id');
    }

    public function test_visibility_and_assignment(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $this->actingAs($this->staff)->postJson(self::API, $this->route)->assertForbidden();
        $this->actingAs($this->manager)->postJson(self::API, ['user_id' => $this->other->id] + $this->route)->assertNotFound();
        $this->actingAs($this->admin)->postJson(self::API, ['user_id' => $this->other->id] + $this->route)->assertJsonValidationErrors('client_ids');
        $id = $this->postJson(self::API, $this->route)->assertCreated()->json('data.0.id');
        $path = self::API."/$id";
        $this->actingAs($this->other)->getJson($path)->assertNotFound();
        $this->getJson(self::API)->assertJsonPath('total', 0);
        $this->actingAs($this->staff)->getJson($path)->assertOk()->assertJsonPath('stops.1.client_id', $this->route['client_ids'][1]);
        $this->postJson("$path/cancel")->assertForbidden();
        $this->admin->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->admin->save();
        $this->actingAs($this->admin)->getJson($path)->assertNotFound();
        $this->postJson("$path/cancel")->assertNotFound();
        $this->postJson(self::API, $this->route)->assertNotFound();
    }

    public function test_repeat_conflict_and_cancellation(): void
    {
        $id = $this->createBeat(['work_date' => '2026-12-18', 'repeat' => 'weekly', 'occurrences' => 2]);
        $this->assertDatabaseHas('beats', ['work_date' => '2026-12-25']);
        $this->postJson(self::API, $this->route + ['repeat' => 'daily', 'occurrences' => 2])->assertConflict();
        $this->assertDatabaseCount('beats', 2);
        $this->actingAs($this->staff)->postJson(self::VISIT, ['beat_id' => $id, 'client_id' => $this->route['client_ids'][0]])->assertConflict();
        $this->actingAs($this->manager)->postJson(self::API."/$id/cancel")->assertOk();
        $this->postJson(self::API."/$id/cancel")->assertConflict();
        $this->createBeat(['repeat' => 'daily', 'occurrences' => 2]);
        $this->getJson(self::API.'?work_date=2026-12-17')->assertJsonPath('total', 1);
        $this->travel(1)->days();
        $this->actingAs($this->staff)->postJson(self::VISIT, ['beat_id' => $id, 'client_id' => $this->route['client_ids'][0]])->assertConflict();
    }

    public function test_validation(): void
    {
        $this->actingAs($this->manager);
        $first = $this->route['client_ids'][0];
        foreach ([['client_ids' => [$first, $first]], ['client_ids' => []], ['occurrences' => 2], ['repeat' => 'weekly'], ['work_date' => '2026-12-16']] as $invalid) {
            $this->postJson(self::API, $invalid + $this->route)->assertUnprocessable();
        }
        Client::whereKey($first)->update(['latitude' => null]);
        $this->postJson(self::API, $this->route)->assertJsonValidationErrors('client_ids');
        $this->staff->update(['is_active' => false]);
        $this->postJson(self::API, $this->route)->assertNotFound();
        $this->assertDatabaseCount('beats', 0);
    }

    public function test_optimized_route_and_actual_progress(): void
    {
        $id = $this->createBeat(['optimize' => true]);
        $path = self::API."/$id";
        [$a,$b,$c] = $this->route['client_ids'];
        $this->getJson($path)->assertJsonPath('stops.1.client_id', $c)->assertJsonPath('planned_m', 222390)->assertJsonPath('day_gps_m', null);
        $visit = ['beat_id' => $id, 'client_id' => $b, 'latitude' => 0, 'longitude' => 2];
        $this->postJson(self::VISIT, $visit)->assertNotFound();
        $this->actingAs($this->staff)->postJson(self::VISIT, ['longitude' => 0] + $visit)->assertUnprocessable();
        $this->postJson(self::VISIT, $visit)->assertCreated();
        $this->postJson(self::VISIT, $visit)->assertConflict();
        $this->postJson(self::VISIT, ['client_id' => $a, 'longitude' => 0] + $visit)->assertCreated();
        $this->postJson(self::VISIT, ['client_id' => $c, 'longitude' => 1] + $visit)->assertCreated();
        foreach ([0, 2] as $minutes) {
            LocationPing::create(['user_id' => $this->staff->id, 'latitude' => 0, 'longitude' => 1, 'recorded_at' => now()->subMinutes($minutes), 'step_m' => 123]);
        }
        $this->actingAs($this->manager)->getJson($path)->assertJsonPath('actual_client_ids', [$b, $a, $c])->assertJsonPath('actual_m', 333585)->assertJsonPath('day_gps_m', 123);
        $this->getJson(self::API)->assertJsonPath('data.0.completed_count', 3);
        $this->postJson("$path/cancel")->assertConflict();
        $this->assertDatabaseCount('visits',3);
    }
}
