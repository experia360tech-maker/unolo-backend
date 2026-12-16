<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/attendance';

    private User $admin;

    private User $manager;

    private User $staff;

    private array $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-16 03:00:00', 'UTC'));
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee'] as $name => $role) {
            $this->$name = User::create(['name' => $name, 'role' => $role, 'password' => 'testpass', 'email' => $name.'@example.com', 'is_active' => true]);
        }
        $this->staff->employee()->create(['employee_code' => 'S', 'manager_id' => $this->manager->id]);
        $this->shift = ['user_id' => $this->staff->id, 'work_date' => '2026-12-16', 'start' => '09:00', 'end' => '17:00', 'grace_minutes' => 5];
    }

    private function photo()
    {
        return UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    }

    public function test_restricted_shift_report_and_private_photo(): void
    {
        Storage::fake('local');
        $this->getJson(self::API)->assertUnauthorized();
        $this->actingAs($this->staff)->postJson(self::API.'/shifts', $this->shift)->assertForbidden();
        $zone = $this->actingAs($this->admin)->postJson('/api/v1/locations/geofences', ['name' => 'HQ', 'latitude' => 0, 'longitude' => 0, 'radius_m' => 50])->json('id');
        $this->shift += ['geofence_id' => $zone, 'require_photo' => true];
        $shift = $this->postJson(self::API.'/shifts', $this->shift)->assertCreated()->json('id');
        $this->getJson(self::API.'/shifts?from=2026-12-16&to=2026-12-16')->assertJsonCount(1, 'data');
        $this->travel(40)->minutes();
        $this->actingAs($this->staff)->postJson(self::API.'/check-in')->assertJsonValidationErrors('photo');
        $this->postJson(self::API.'/check-in', ['photo' => $this->photo(), 'latitude' => 1, 'longitude' => 0])->assertUnprocessable();
        $id = $this->postJson(self::API.'/check-in', ['photo' => $this->photo(), 'latitude' => 0, 'longitude' => 0])->assertCreated()->assertJsonPath('attendance.has_check_in_photo', true)->json('attendance.id');
        $this->postJson(self::API.'/check-in')->assertConflict();
        $this->travel(4)->hours();
        $this->postJson(self::API.'/check-out')->assertUnprocessable();
        $this->postJson(self::API.'/check-out', ['photo' => $this->photo(), 'latitude' => 0, 'longitude' => 0])->assertOk();
        $this->actingAs($this->manager)->getJson(self::API."/report?date=2026-12-16&user_id={$this->staff->id}")->assertJsonPath('data.0.status', 'half_day')->assertJsonPath('data.0.late_minutes', 5)->assertJsonPath('data.0.early_minutes', 230);
        $this->get(self::API."/$id/photos/check_in")->assertOk();
        $this->actingAs($this->admin)->deleteJson(self::API."/shifts/$shift")->assertConflict();
    }

    public function test_corrections_and_visibility(): void
    {
        $id = $this->actingAs($this->staff)->postJson(self::API.'/check-in')->json('attendance.id');
        $this->travel(1)->hour();
        $this->postJson('/api/v1/locations', ['latitude' => 0, 'longitude' => 0])->assertCreated();
        $this->travel(7)->hours();
        $this->postJson(self::API.'/check-out')->assertOk();
        $path = self::API."/$id/corrections";
        $request = ['check_in_at' => '2026-12-16 02:50:00', 'check_out_at' => '2026-12-16 11:00:00', 'reason' => 'Clock issue'];
        $this->postJson($path, ['check_in_at' => '2026-12-16 04:01:00'] + $request)->assertConflict();
        $key = $this->postJson($path, $request)->assertCreated()->json('id');
        $this->postJson($path, $request)->assertConflict();
        $review = self::API."/corrections/$key";
        $this->patchJson($review, ['status' => 'approved'])->assertForbidden();
        $this->actingAs($this->manager)->getJson(self::API.'/corrections?status=pending')->assertJsonCount(1, 'data');
        $this->patchJson($review, ['status' => 'approved'])->assertOk();
        $this->patchJson($review, ['status' => 'approved'])->assertConflict();
        $this->getJson(self::API.'?user_id='.$this->staff->id)->assertJsonPath('data.0.worked_minutes', 490);
        $key = $this->actingAs($this->staff)->postJson($path, $request)->assertCreated()->json('id');
        $this->actingAs($this->manager)->patchJson(self::API."/corrections/$key", ['status' => 'rejected', 'review_note' => 'Duplicate'])->assertOk();
        $this->actingAs($this->staff)->getJson(self::API.'?user_id='.$this->manager->id)->assertNotFound();
    }

    public function test_overnight_shift_and_split_sessions(): void
    {
        $this->actingAs($this->admin);
        $shift = ['start' => '22:00', 'end' => '06:00'] + $this->shift;
        $this->postJson(self::API.'/shifts', $shift)->assertCreated();
        $this->postJson(self::API.'/shifts', ['full_minutes' => 420] + $shift)->assertOk();
        $this->postJson(self::API.'/shifts', ['work_date' => '2026-12-17', 'start' => '05:00'] + $this->shift)->assertConflict();
        $this->travelTo(Carbon::parse('2026-12-16 16:30:00', 'UTC'));
        $this->actingAs($this->staff)->postJson(self::API.'/check-in')->assertCreated();
        $this->travel(3)->hours();
        $this->postJson(self::API.'/check-out')->assertOk();
        $this->travel(1)->hour();
        $this->postJson(self::API.'/check-in')->assertCreated();
        $this->travel(4)->hours();
        $this->postJson(self::API.'/check-out')->assertOk();
        $this->getJson(self::API.'/report?date=2026-12-16')->assertJsonPath('data.0.worked_minutes', 420)->assertJsonPath('data.0.status', 'full_day');
    }

    public function test_company_boundaries_absence_and_open_correction(): void
    {
        $external = User::create(['name' => 'Other', 'email' => 'other@example.test', 'role' => 'admin', 'password' => 'testpass', 'is_active' => true]);
        $external->company_id = DB::table('companies')->insertGetId(['name' => 'Other company']);
        $external->save();
        $this->actingAs($external)->postJson(self::API.'/shifts', $this->shift)->assertNotFound();
        $this->actingAs($this->admin)->postJson(self::API.'/shifts', $this->shift)->assertCreated();
        $this->travel(10)->hours();
        $this->getJson(self::API.'/report?date=2026-12-16&user_id='.$this->staff->id)->assertJsonPath('data.0.status', 'absent');
        $this->actingAs($external)->getJson(self::API.'/report?date=2026-12-16')->assertJsonCount(1, 'data');
        $this->travel(1)->day();
        $id = $this->actingAs($this->staff)->postJson(self::API.'/check-in')->json('attendance.id');
        $this->travel(1)->hour();
        $key = $this->postJson(self::API."/$id/corrections", ['check_in_at' => '2026-12-17 13:00:00', 'check_out_at' => '2026-12-17 13:50:00', 'reason' => 'Missed checkout'])->assertCreated()->json('id');
        $this->actingAs($external)->patchJson(self::API."/corrections/$key", ['status' => 'approved'])->assertNotFound();
        $this->actingAs($this->manager)->patchJson(self::API."/corrections/$key", ['status' => 'approved'])->assertOk();
        $this->actingAs($this->staff)->getJson('/api/v1/locations/settings')->assertJsonPath('checked_in', false);
    }
}
