<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    private const GPS = '/api/v1/locations';

    private const SITES = self::GPS.'/geofences';

    private const HISTORY = self::GPS.'/site-stays';

    private const IN = '/api/v1/attendance/check-in';

    private const OUT = '/api/v1/attendance/check-out';

    private const POINT = ['latitude' => 0, 'longitude' => 0];

    private const SITE = self::POINT + ['name' => 'Store', 'site_type' => 'warehouse', 'site_group' => 'West', 'radius_m' => 100];

    private User $admin;

    private User $manager;

    private User $employee;

    private User $other;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-16 18:31:00', 'UTC'));
        foreach (['admin' => 'admin', 'manager' => 'manager', 'employee' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $key => $role) {
            $this->$key = User::create(['name' => $key, 'role' => $role, 'email' => $key.'@example.test', 'password' => 'testpassword', 'is_active' => true]);
        }
        $this->employee->employee()->create(['employee_code' => 'ST', 'manager_id' => $this->manager->id]);
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->external->save();
    }

    private function site(): int
    {
        return $this->actingAs($this->admin)->postJson(self::SITES, self::SITE)->assertCreated()->json('id');
    }

    public function test_admin_filters_updates_and_isolation(): void
    {
        $this->getJson(self::HISTORY)->assertUnauthorized();
        $id = $this->site();
        $path = self::SITES."/$id";
        $this->getJson(self::SITES.'?site_type=warehouse&site_group=West')->assertJsonPath('total', 1);
        $this->patchJson($path, ['site_type' => 'bad', 'radius_m' => 2])->assertJsonValidationErrors(['radius_m', 'site_type']);
        $this->patchJson($path, [])->assertUnprocessable();
        $this->patchJson($path, ['site_type' => 'office', 'site_group' => null])->assertOk()->assertJsonPath('site_type', 'office');
        $this->getJson(self::SITES.'?site_group=West')->assertJsonPath('total', 0);
        $this->actingAs($this->manager)->patchJson($path, ['name' => 'New'])->assertForbidden();
        $this->actingAs($this->external)->patchJson($path, ['name' => 'New'])->assertNotFound();
        $this->deleteJson($path)->assertNotFound();
    }

    public function test_observed_exit_reentry_checkout_and_visibility(): void
    {
        $id = $this->site();
        $this->actingAs($this->employee)->postJson(self::IN)->assertCreated();
        $this->postJson(self::GPS, self::POINT)->assertJsonPath('location.events.0.type', 'entry');
        $this->travel(60)->seconds();
        $this->postJson(self::GPS, self::POINT)->assertJsonCount(0, 'location.events');
        $this->getJson(self::HISTORY)->assertJsonPath('data.0.duration_seconds', 60)->assertJsonPath('data.0.end_reason', null);
        $this->travel(60)->seconds();
        $this->postJson(self::GPS, ['latitude' => 1, 'longitude' => 0])->assertJsonPath('location.events.0.type', 'exit');
        $this->travel(60)->seconds();
        $this->postJson(self::GPS, self::POINT)->assertCreated();
        $this->travel(60)->seconds();
        $this->postJson(self::OUT)->assertOk();
        $path = self::HISTORY."?geofence_id=$id&user_id={$this->employee->id}&site_group=West";
        $this->getJson($path.'&date=2026-12-16')->assertJsonPath('total', 0);
        $this->actingAs($this->manager)->getJson($path.'&date=2026-12-17')->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.end_reason', 'checkout')->assertJsonPath('data.0.duration_seconds', 0)
            ->assertJsonPath('data.1.end_reason', 'exit')->assertJsonPath('data.1.duration_seconds', 120);
        foreach ([$this->other, $this->external] as $actor) {
            $this->actingAs($actor)->getJson($path)->assertJsonPath('total', 0);
        }
        $this->actingAs($this->admin)->deleteJson(self::SITES."/$id")->assertNoContent();
        $this->getJson($path)->assertJsonPath('data.0.end_reason', 'checkout');
    }

    public function test_geometry_changes_and_deletion_preserve_history(): void
    {
        $id = $this->site();
        $path = self::SITES."/$id";
        $this->actingAs($this->employee)->postJson(self::IN)->assertCreated();
        $this->postJson(self::GPS, self::POINT)->assertCreated();
        $this->actingAs($this->admin)->patchJson($path, ['name' => 'Renamed', 'radius_m' => 200])->assertOk();
        $this->travel(60)->seconds();
        $this->actingAs($this->employee)->postJson(self::GPS, self::POINT)->assertJsonPath('location.events.0.type', 'entry');
        $this->actingAs($this->admin)->deleteJson($path)->assertNoContent();
        $this->getJson(self::HISTORY)->assertJsonPath('data.0.name', 'Renamed')->assertJsonPath('data.0.end_reason', 'site_deleted')
            ->assertJsonPath('data.1.name', 'Store')->assertJsonPath('data.1.end_reason', 'boundary_changed')->assertJsonPath('data.1.exited_at', null);
    }

    public function test_shift_keeps_original_site_for_both_punches(): void
    {
        $id = $this->site();
        $this->postJson('/api/v1/attendance/shifts', ['user_id' => $this->employee->id, 'geofence_id' => $id, 'work_date' => '2026-12-17', 'start' => '00:00', 'end' => '10:00'])->assertCreated();
        $this->patchJson(self::SITES."/$id", ['latitude' => 1])->assertOk();
        $outside = ['latitude' => 1, 'longitude' => 0];
        $this->actingAs($this->employee)->postJson(self::IN, $outside)->assertUnprocessable();
        $this->postJson(self::IN, self::POINT)->assertCreated();
        $this->postJson(self::OUT,$outside)->assertUnprocessable();
        $this->postJson(self::OUT,self::POINT)->assertOk();
    }
}
