<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/';

    private const LOGS = '/api/v1/audit-logs';

    private User $admin;

    private User $staff;

    private User $manager;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee', 'external' => 'admin'] as $name => $role) {
            $this->$name = User::create(['name' => $name, 'role' => $role, 'email' => $name.'@example.test', 'password' => 'secret-example', 'is_active' => true]);
        }
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->external->save();
    }

    public function test_login_failure_logout_and_redaction(): void
    {
        $login = self::API.'login';
        $this->postJson($login, ['email' => 'missing@example.test', 'password' => 'guess'])->assertUnprocessable();
        $this->assertDatabaseCount('audit_logs', 0);
        $this->postJson($login, ['email' => $this->staff->email, 'password' => 'guess'])->assertUnprocessable();
        $token = $this->postJson($login, ['email' => $this->staff->email, 'password' => 'secret-example', 'device_name' => 'private-device'])->assertOk()->json('token');
        $this->withToken($token)->postJson(self::API.'logout')->assertOk();
        $this->assertDatabaseCount('audit_logs', 3);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $this->staff->id, 'event' => 'login_failed', 'http_status' => 422]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'login']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'logout']);
        $log = DB::table('audit_logs')->get()->toJson();
        foreach ([$token, 'secret-example', 'guess', 'private-device', $this->staff->email] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }

    public function test_writes_filters_record_ids_and_no_read_events(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 19)->startOfDay());
        $this->actingAs($this->staff);
        $id = $this->postJson(self::API.'leads?private=hidden', ['name' => 'PrivateName', 'phone' => 'PrivatePhone'])->assertCreated()->json('id');
        $this->patchJson(self::API."leads/$id", ['stage' => 'lost', 'lost_reason' => 'SensitiveNote'])->assertOk();
        $this->postJson(self::API.'employees', [])->assertForbidden();
        $this->actingAs($this->admin);
        $this->getJson(self::LOGS.'?event=write_failed&http_status=403')->assertJsonPath('total', 1);
        $response = $this->getJson(self::LOGS."?actor_id={$this->staff->id}&resource=leads&record_id=$id&from=2026-12-19&to=2026-12-19")
            ->assertOk()->assertJsonPath('total', 2)->assertJsonPath('data.0.result_status', 'lost')
            ->assertJsonPath('data.0.route', 'api/v1/leads/{id}')->assertJsonPath('data.1.result_ids.0', $id);
        $this->getJson(self::LOGS.'/'.$response->json('data.0.id'))->assertOk()->assertJsonPath('method', 'PATCH');
        $this->getJson(self::LOGS.'?from=2026-12-18&to=2026-12-18')->assertJsonPath('total', 0);
        $this->getJson(self::LOGS.'?from=2026-12-19')->assertUnprocessable();
        $this->getJson(self::LOGS.'?event=bogus')->assertUnprocessable();
        $this->assertDatabaseCount('audit_logs', 3);
        foreach (['hidden', 'PrivateName', 'PrivatePhone', 'SensitiveNote'] as $secret) {
            $this->assertStringNotContainsString($secret, DB::table('audit_logs')->get()->toJson());
        }
    }

    public function test_admin_only_company_isolation_and_read_only_routes(): void
    {
        $this->getJson(self::LOGS)->assertUnauthorized();
        $this->actingAs($this->admin)->postJson(self::API.'teams', ['name' => 'Demo'])->assertCreated();
        $id = DB::table('audit_logs')->value('id');
        foreach ([$this->manager, $this->staff] as $user) {
            $this->actingAs($user)->getJson(self::LOGS)->assertForbidden();
            $this->getJson(self::LOGS."/$id")->assertForbidden();
        }
        $this->actingAs($this->external)->getJson(self::LOGS)->assertJsonPath('total', 0);
        $this->getJson(self::LOGS."/$id")->assertNotFound();
        $this->actingAs($this->admin)->deleteJson(self::LOGS."/$id")->assertStatus(405);
        $this->getJson(self::LOGS.'/999999')->assertNotFound();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_registration_is_scoped_to_new_company(): void
    {
        $result = $this->postJson(self::API.'companies/register', [
            'company_name' => 'New', 'admin_name' => 'First', 'email' => 'new@example.test',
            'password' => 'secret-example', 'password_confirmation' => 'secret-example',
        ])->assertCreated();
        $this->assertDatabaseHas('audit_logs', ['event' => 'registration', 'actor_id' => $result->json('admin.id'), 'company_id' => $result->json('company.id')]);
        $this->actingAs($this->admin)->getJson(self::LOGS)->assertJsonPath('total',0);
    }
}
