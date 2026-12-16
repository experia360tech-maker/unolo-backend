<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/tasks';

    private User $admin;

    private User $manager;

    private User $staff;

    private User $other;

    private User $external;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfDay()->addHours(9));
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $key => $role) {
            $this->$key = User::create(['name' => $key, 'role' => $role, 'email' => $key.'@example.test', 'password' => 'testpass', 'is_active' => true]);
        }
        $this->staff->employee()->create(['employee_code' => 'E1', 'manager_id' => $this->manager->id]);
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'Other company']);
        $this->external->save();
        $this->payload = ['assigned_to' => $this->staff->id, 'title' => 'Inspect outlet', 'priority' => 'high', 'due_at' => now()->addHour()->toISOString()];
    }

    public function test_assignment_scope_and_atomic_bulk(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $this->actingAs($this->staff)->postJson(self::API, $this->payload)->assertForbidden();
        $this->actingAs($this->manager)->postJson(self::API.'/bulk', ['assigned_to' => [$this->staff->id, $this->other->id]] + $this->payload)->assertNotFound();
        $this->actingAs($this->admin)->postJson(self::API.'/bulk', ['assigned_to' => [$this->staff->id, $this->external->id]] + $this->payload)->assertNotFound();
        $this->assertDatabaseCount('tasks', 0);
        $this->postJson(self::API.'/bulk', ['assigned_to' => [$this->staff->id, $this->staff->id]] + $this->payload)->assertUnprocessable();
        $id = $this->postJson(self::API.'/bulk', ['assigned_to' => [$this->staff->id, $this->other->id]] + $this->payload)->assertCreated()->assertJsonCount(2, 'tasks')->json('tasks.0.id');
        $this->getJson(self::API.'?scope=team')->assertJsonCount(2, 'data');
        $this->actingAs($this->manager)->getJson(self::API.'?scope=team')->assertJsonCount(1, 'data');
        foreach ([$this->other, $this->external] as $actor) {
            $this->actingAs($actor)->getJson(self::API."/$id")->assertNotFound();
            $this->patchJson(self::API."/$id", ['status' => 'cancelled'])->assertNotFound();
            $this->getJson(self::API."/$id/proof")->assertNotFound();
        }
    }

    public function test_schedule_overdue_report_and_status(): void
    {
        $this->actingAs($this->manager)->postJson(self::API, ['scheduled_at' => now()->addHours(2)->toISOString()] + $this->payload)->assertUnprocessable();
        $id = $this->postJson(self::API, ['scheduled_at' => now()->addMinutes(15)->toISOString()] + $this->payload)->assertCreated()->json('id');
        $path = self::API."/$id";
        $this->actingAs($this->staff)->postJson($path.'/complete')->assertConflict();
        $this->travel(15)->minutes();
        $this->putJson($path, ['status' => 'in_progress'])->assertOk();
        $this->travel(46)->minutes();
        $this->getJson(self::API.'/alerts')->assertJsonCount(1, 'data')->assertJsonPath('data.0.overdue', true);
        $this->getJson(self::API.'/report')->assertJsonPath('data.0.overdue_count', 1);
        $this->patchJson($path, ['status' => 'completed'])->assertOk()->assertJsonPath('status', 'completed');
        $this->patchJson($path, ['status' => 'pending'])->assertConflict();
        $this->getJson(self::API.'/alerts')->assertJsonCount(0, 'data');
        $this->getJson(self::API.'/report')->assertJsonPath('data.0.completed_late', 1);
    }

    private function proof()
    {
        return UploadedFile::fake()->createWithContent('proof.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    }

    public function test_form_fence_proof_and_code(): void
    {
        Storage::fake('local');
        $zone = $this->actingAs($this->admin)->postJson('/api/v1/locations/geofences', ['name' => 'Office', 'latitude' => 0, 'longitude' => 0, 'radius_m' => 50])->json('id');
        $id = $this->actingAs($this->manager)->postJson(self::API, $this->payload + ['geofence_id' => $zone, 'require_otp' => true, 'require_proof' => true, 'fields' => [['key' => 'count', 'type' => 'number', 'label' => 'Stock', 'required' => true]]])->assertCreated()->json('id');
        $path = self::API."/$id";
        $otp = $this->postJson($path.'/otp')->assertOk()->json('otp');
        $this->postJson($path.'/otp')->assertStatus(429);
        $this->actingAs($this->admin)->postJson($path.'/complete')->assertForbidden();
        $this->actingAs($this->staff)->getJson($path)->assertJsonMissingPath('otp_hash');
        $this->postJson($path.'/otp')->assertForbidden();
        $this->patchJson($path, ['status' => 'completed'])->assertJsonValidationErrors(['otp', 'proof', 'latitude', 'answers.count']);
        $d = ['answers' => ['count' => 3], 'otp' => $otp, 'latitude' => 0, 'longitude' => 0];
        $this->postJson($path.'/complete', ['proof' => $this->proof(), 'longitude' => 1] + $d)->assertJsonValidationErrors('latitude');
        $this->postJson($path.'/complete', ['proof' => $this->proof(), 'answers' => ['count' => 2, 'bad' => 1]] + $d)->assertJsonValidationErrors('answers');
        $this->postJson($path.'/complete', ['proof' => $this->proof()] + $d)->assertOk()->assertJsonPath('has_proof', true)->assertJsonMissingPath('proof_path')->assertJsonPath('answers.count', 3);
        $this->postJson($path.'/complete')->assertConflict();
        $this->actingAs($this->other)->getJson($path.'/proof')->assertNotFound();
        $this->actingAs($this->manager)->get($path.'/proof')->assertOk();
        $this->assertDatabaseHas('tasks', ['id' => $id, 'otp_hash' => null]);
    }

    public function test_code_attempt_limit_and_expiry(): void
    {
        $id = $this->actingAs($this->manager)->postJson(self::API, $this->payload + ['require_otp' => true])->assertCreated()->json('id');
        $path = self::API."/$id";
        $otp = $this->postJson($path.'/otp')->json('otp');
        $this->actingAs($this->staff);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($path.'/complete', ['otp' => '000000'])->assertUnprocessable();
        }
        $this->postJson($path.'/complete', ['otp' => $otp])->assertStatus(429);
        $this->travel(1)->minute();
        $otp = $this->actingAs($this->manager)->postJson($path.'/otp')->assertOk()->json('otp');
        $this->travel(11)->minutes();
        $this->actingAs($this->staff)->postJson($path.'/complete',['otp' => $otp])->assertConflict();
    }
}
