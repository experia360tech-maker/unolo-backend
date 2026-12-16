<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FirebasePush;
use App\Services\PushAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private const DEVICE = '/api/v1/push/device';

    private User $manager;

    private User $staff;

    private User $admin;

    private array $sessions = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['push.credentials' => null]);
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee'] as $name => $role) {
            $user = User::create(['name' => $name, 'role' => $role, 'is_active' => true, 'email' => $name.'@example.test', 'password' => 'testpass']);
            $this->$name = $user;
            $this->sessions[$name] = $user->createToken('test')->plainTextToken;
        }
        $this->staff->employee()->create(['manager_id' => $this->manager->id, 'employee_code' => 'REP']);
    }

    private function loginAs(string $name): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($this->sessions[$name]);
    }

    private function register(string $name, string $token = ''): void
    {
        $this->loginAs($name);
        $this->putJson(self::DEVICE, ['token' => $token ?: str_repeat($name, 8)])->assertNoContent();
    }

    public function test_registration_rotation_switch_and_logout(): void
    {
        $this->putJson(self::DEVICE, [])->assertUnauthorized();
        $this->loginAs('staff');
        $this->putJson(self::DEVICE, ['token' => 'bad'])->assertUnprocessable();
        $this->register('staff');
        PushAlerts::queue($this->staff->id, 'task.assigned', 1);
        $this->register('staff');
        $this->assertDatabaseCount('push_deliveries', 1);
        $token = str_repeat('rotated', 6);
        $this->register('staff', $token);
        $this->assertDatabaseCount('push_deliveries', 0);
        $this->assertDatabaseCount('push_devices', 1);
        $this->assertNotSame($token, DB::table('push_devices')->value('device_token'));
        $this->register('manager', $token);
        $this->assertDatabaseCount('push_devices', 1);
        $this->assertDatabaseHas('push_devices', ['user_id' => $this->manager->id]);
        $this->deleteJson(self::DEVICE)->assertNoContent();
        $this->assertDatabaseCount('push_devices', 0);
        $this->register('staff');
        PushAlerts::queue($this->staff->id, 'task.assigned', 2);
        $this->postJson(self::API.'/logout')->assertOk();
        $this->assertDatabaseCount('push_devices', 0);
        $this->assertDatabaseCount('push_deliveries', 0);
    }

    public function test_task_attendance_and_geofence_recipients(): void
    {
        $this->register('staff');
        $this->register('manager');
        $this->register('admin');
        $this->postJson(self::API.'/locations/geofences', ['name' => 'Office', 'latitude' => 0, 'longitude' => 0, 'radius_m' => 50])->assertCreated();
        $this->postJson(self::API.'/tasks/bulk', ['title' => 'Private title', 'assigned_to' => [$this->staff->id, $this->manager->id]])->assertCreated();
        $this->loginAs('staff');
        $this->postJson(self::API.'/attendance/check-in')->assertCreated();
        $this->postJson(self::API.'/attendance/check-in')->assertConflict();
        $this->postJson(self::API.'/locations', ['latitude' => 0, 'longitude' => 0])->assertCreated();
        $this->travel(61)->seconds();
        $this->postJson(self::API.'/locations', ['latitude' => 0, 'longitude' => 0])->assertCreated();
        $this->travel(61)->seconds();
        $this->postJson(self::API.'/locations', ['latitude' => 0, 'longitude' => 1])->assertCreated();
        $this->postJson(self::API.'/attendance/check-out')->assertOk();
        foreach (['task.assigned', 'attendance.check_in', 'attendance.check_out', 'geofence.entry', 'geofence.exit'] as $event) {
            $this->assertSame(2, DB::table('push_deliveries')->where('event', $event)->count());
        }
        $this->assertDatabaseCount('push_deliveries', 10);
        $this->assertSame(0, DB::table('push_deliveries as p')->join('push_devices as d', 'p.push_device_id', '=', 'd.id')->where('d.user_id', $this->admin->id)->count());
        $this->artisan('push:send')->assertExitCode(0);
        Http::assertNothingSent();
    }

    public function test_review_notifications_and_no_duplicates(): void
    {
        $this->register('staff');
        $this->register('manager');
        $this->register('admin');
        $this->postJson(self::API.'/expenses/policies', ['category' => 'travel', 'two_step' => true])->assertCreated();
        $this->loginAs('staff');
        $expense = $this->postJson(self::API.'/expenses', ['category' => 'travel', 'amount' => 50, 'expense_date' => now()->subDay()->toDateString()])->assertCreated()->json('id');
        $leave = $this->postJson(self::API.'/leaves', ['leave_type' => 'Annual', 'start_date' => '2027-02-01', 'end_date' => '2027-02-02'])->assertCreated()->json('id');
        $this->assertDatabaseCount('push_deliveries', 0);
        $this->loginAs('manager');
        $this->patchJson(self::API."/expenses/$expense/review", ['status' => 'approved'])->assertOk();
        $this->patchJson(self::API."/leaves/$leave/review", ['status' => 'rejected', 'review_note' => 'test'])->assertOk();
        $this->loginAs('admin');
        $this->patchJson(self::API."/expenses/$expense/review", ['status' => 'approved'])->assertOk();
        $this->patchJson(self::API."/expenses/$expense/review", ['status' => 'approved'])->assertConflict();
        $this->assertSame(['expense.manager_approved', 'leave.rejected', 'expense.approved'], DB::table('push_deliveries')->orderBy('id')->pluck('event')->all());
    }

    public function test_failed_delivery_rechecks_manager_and_retries(): void
    {
        $this->register('staff');
        $this->register('manager');
        PushAlerts::queue($this->staff->id, 'attendance.check_in', 5);
        $this->staff->employee()->update(['manager_id' => null]);
        config(['push.credentials' => 'test']);
        $firebase = $this->mock(FirebasePush::class);
        $firebase->shouldReceive('authenticate')->twice()->andReturn([]);
        $firebase->shouldReceive('send')->twice()->andReturn('retry', 'unregistered');
        $this->artisan('push:send')->assertExitCode(1);
        $this->assertDatabaseCount('push_deliveries', 1);
        $this->assertDatabaseHas('push_deliveries', ['attempts' => 1]);
        $this->travel(61)->seconds();
        $this->artisan('push:send')->assertExitCode(0);
        $this->assertDatabaseCount('push_deliveries', 0);
        $this->assertDatabaseMissing('push_devices', ['user_id' => $this->staff->id]);
    }

    public function test_rolled_back_events_and_expired_sessions_are_not_sent(): void
    {
        $this->register('staff');
        DB::beginTransaction();
        PushAlerts::queue($this->staff->id, 'task.assigned', 1);
        DB::rollBack();
        $this->assertDatabaseCount('push_deliveries', 0);
        PushAlerts::queue($this->staff->id, 'expense.rejected', 2);
        DB::table('personal_access_tokens')->where('tokenable_id', $this->staff->id)->update(['expires_at' => now()->subMinute()]);
        config(['push.credentials' => 'test']);
        $mock = $this->mock(FirebasePush::class);
        $mock->shouldReceive('authenticate')->once()->andReturn([]);
        $mock->shouldNotReceive('send');
        $this->artisan('push:send')->assertExitCode(0);
        $this->assertDatabaseCount('push_deliveries', 0);
    }

    public function test_fcm_transport_without_external_calls(): void
    {
        $this->register('staff');
        PushAlerts::queue($this->staff->id, 'geofence.entry', 12, 4);
        $opts = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        if (is_file('C:/xampp/php/extras/ssl/openssl.cnf')) {
            $opts['config'] = 'C:/xampp/php/extras/ssl/openssl.cnf';
        }
        $key = openssl_pkey_new($opts);
        openssl_pkey_export($key, $pem, null, $opts);
        $file = tempnam(sys_get_temp_dir(), 'push');
        try {
            file_put_contents($file, json_encode(['client_email' => 'test@example.test', 'private_key' => $pem, 'project_id' => 'example']));
            config(['push.credentials' => $file]);
            Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake']),
                'https://fcm.googleapis.com/v1/projects/example/messages:send' => Http::response(['name' => 'test-id'])]);
            $this->artisan('push:send')->assertExitCode(0);
            Http::assertSentCount(2);
            Http::assertSent(fn ($req) => $req->hasHeader('Authorization', 'Bearer fake') && $req['message']['token'] === str_repeat('staff',8) && $req['message']['data']['geofence_id'] === '4' && $req['message']['data']['event'] === 'geofence.entry');
            $this->assertDatabaseCount('push_deliveries',0);
        } finally {
            unlink($file);
        }
    }
}
