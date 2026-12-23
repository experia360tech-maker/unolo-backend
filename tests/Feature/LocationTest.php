<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LocationTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/locations';

    private const POINT = ['latitude' => 0, 'longitude' => 0];

    private function account(string $name, string $role = 'employee'): User
    {
        return User::create(['name' => $name, 'email' => $name.'@example.test', 'password' => 'testpassword', 'role' => $role, 'is_active' => true]);
    }

    public function test_tracking_without_tidb_unsupported_shared_locks(): void
    {
        // SQLite normally discards both lock types, masking TiDB failures.
        $connection = DB::connection();
        if ($connection->getDriverName() === 'sqlite') {
            $connection->setQueryGrammar(new class($connection) extends SQLiteGrammar {
                protected function compileLock(Builder $query, $value)
                {
                    if ($value === false) {
                        throw new \LogicException('TiDB rejects LOCK IN SHARE MODE.');
                    }

                    return parent::compileLock($query, $value);
                }
            });
        }

        $this->actingAs($this->account('tracker'));
        $this->postJson('/api/v1/attendance/check-in')->assertCreated();
        $point = ['latitude' => 19.045387, 'longitude' => 73.028891];
        $id = $this->postJson(self::BASE, $point)->assertCreated()->json('location.id');
        $this->assertNotNull($id);
        $this->getJson(self::BASE.'/latest')->assertOk()->assertJsonPath('id', $id);
        $this->getJson(self::BASE.'/live')->assertOk()->assertJsonPath('data.0.location.id', $id);
        $this->assertDatabaseHas('location_pings', ['id' => $id] + $point);
    }

    public function test_intervals_shift_boundaries_and_geofence_events(): void
    {
        $this->getJson(self::BASE.'/live')->assertUnauthorized();
        $this->travelTo(now()->startOfDay()->addHours(10));
        $this->actingAs($this->account('admin', 'admin'));
        $this->postJson(self::BASE, self::POINT)->assertConflict();
        $this->postJson('/api/v1/attendance/check-in')->assertCreated();
        $this->patchJson(self::BASE.'/settings', ['location_interval_seconds' => 5])->assertUnprocessable();
        $this->patchJson(self::BASE.'/settings', ['location_interval_seconds' => 30])->assertOk()->assertJsonPath('checked_in', true);
        $zone = $this->postJson(self::BASE.'/geofences', self::POINT + ['name' => 'Office', 'radius_m' => 50])->assertCreated()->json('id');
        $this->postJson(self::BASE, ['latitude' => 100, 'longitude' => 0])->assertUnprocessable();
        $this->postJson(self::BASE, self::POINT + ['recorded_at' => now()->subMinute()->toISOString()])->assertUnprocessable();
        $this->postJson(self::BASE, self::POINT + ['recorded_at' => now()->addMinute()->toISOString()])->assertUnprocessable();
        $this->postJson(self::BASE, self::POINT)->assertCreated()->assertJsonPath('location.events.0.type', 'entry');
        $this->postJson(self::BASE, self::POINT)->assertConflict();
        $this->travel(30)->seconds();
        $this->postJson(self::BASE, ['latitude' => 0, 'longitude' => 0.001])->assertCreated()->assertJsonPath('location.events.0.type', 'exit');
        $this->getJson(self::BASE.'/live')->assertOk()->assertJsonPath('data.0.location.events.0.type', 'exit');
        $this->getJson(self::BASE.'/history?date='.today()->toDateString())->assertOk()->assertJsonCount(2, 'timeline.data')->assertJsonPath('distance_m', 111.19);
        $this->travel(61)->seconds();
        $this->getJson(self::BASE.'/live')->assertJsonPath('data.0.location', null);
        $this->postJson(self::BASE, self::POINT)->assertCreated()->assertJsonPath('location.events.0.type', 'entry');
        $this->postJson('/api/v1/attendance/check-out')->assertOk();
        $this->getJson(self::BASE.'/live')->assertJsonPath('data.0.location', null);
        $this->postJson(self::BASE, self::POINT)->assertConflict();
        $this->deleteJson(self::BASE."/geofences/$zone")->assertNoContent();
        $this->postJson('/api/v1/attendance/check-in')->assertCreated();
        $this->postJson(self::BASE, ['latitude' => 1, 'longitude' => 1])->assertCreated()->assertJsonPath('location.step_m', 0);
    }

    public function test_scoped_tracking_and_local_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 20:00:00', 'UTC'));
        $user = $this->account('staff');
        $manager = $this->account('manager', 'manager');
        $user->employee()->create(['employee_code' => 'ST', 'manager_id' => $manager->id]);
        $other = $this->account('other');
        $external = $this->account('external', 'admin');
        $external->company_id = DB::table('companies')->insertGetId(['name' => 'South']);
        $external->save();
        $this->actingAs($user)->patchJson(self::BASE.'/settings', [])->assertForbidden();
        $this->getJson(self::BASE.'/geofences')->assertForbidden();
        $this->postJson('/api/v1/attendance/check-in')->assertCreated();
        $this->postJson(self::BASE, self::POINT + ['user_id' => $other->id, 'recorded_at' => now()->toISOString()])->assertCreated()->assertJsonPath('location.user_id', $user->id);
        $this->actingAs($manager)->getJson(self::BASE.'/live')->assertJsonCount(2, 'data');
        $this->getJson(self::BASE."/latest?user_id=$user->id")->assertJsonPath('user_id', $user->id);
        $path = self::BASE."/history?user_id=$user->id&date=2026-12-16";
        $this->getJson($path)->assertJsonCount(0, 'timeline.data');
        $this->getJson($path.'&timezone=Asia/Kolkata')->assertJsonCount(1, 'timeline.data');
        foreach ([$other, $external] as $actor) {
            $this->actingAs($actor)->getJson($path)->assertNotFound();
            $this->getJson(self::BASE."/latest?user_id=$user->id")->assertNotFound();
            $this->getJson(self::BASE.'/live')->assertJsonCount(1,'data');
        }
    }
}
