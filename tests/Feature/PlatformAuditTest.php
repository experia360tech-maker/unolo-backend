<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformAuditTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/super-admin/';

    private const URL = self::BASE.'audit-logs';

    private const LOGIN = ['email' => 'operator@example.test', 'password' => 'disposable-only'];

    private SuperAdmin $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = SuperAdmin::create(self::LOGIN + ['name' => 'Operator']);
    }

    public function test_read_only_platform_access(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $owner = User::create(['name' => 'Tenant', 'email' => 'owner@example.test', 'role' => 'admin', 'password' => 'tenant-example', 'is_active' => true]);
        $this->withToken($owner->createToken('tenant')->plainTextToken)->getJson(self::URL)->assertForbidden();
        $this->getJson(self::URL.'/company/1')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($this->operator->createToken('console', ['platform'])->plainTextToken);
        $this->getJson(self::URL.'/platform/999')->assertNotFound();
        $this->deleteJson(self::URL.'/platform/1')->assertStatus(405);
        $this->getJson(self::URL.'?from=2026-12-15&to=2026-12-01')->assertUnprocessable();
        $this->getJson(self::URL.'?page=0&source=unknown')->assertJsonValidationErrors(['source', 'page']);
    }

    public function test_session_events_exclude_credentials_and_reads(): void
    {
        $this->postJson(self::BASE.'login', ['password' => 'bad-secret'] + self::LOGIN)->assertUnprocessable();
        $token = $this->postJson(self::BASE.'login', self::LOGIN)->assertOk()->json('token');
        $this->withToken($token)->getJson(self::URL.'?outcome=failure')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.event', 'login_failed')->assertJsonPath('data.0.actor', 'Operator');
        $this->getJson(self::URL.'/platform/2')->assertOk()->assertJsonPath('event', 'login');
        $this->postJson(self::BASE.'logout')->assertOk();
        $this->assertDatabaseCount('platform_audit_logs', 3);
        $logs = DB::table('platform_audit_logs')->get()->toJson();
        foreach (['bad-secret', self::LOGIN['password'], self::LOGIN['email'], $token] as $secret) {
            $this->assertStringNotContainsString($secret, $logs);
        }
    }

    public function test_combined_feed_filters_and_details(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 24)->setTime(10, 0));
        $id = $this->postJson('/api/v1/companies/register', ['company_name' => 'West Branch', 'admin_name' => 'Owner', 'email' => 'west@example.test',
            'password' => 'company-only', 'password_confirmation' => 'company-only'])->assertCreated()->json('company.id');
        $this->withToken($this->operator->createToken('console', ['platform'])->plainTextToken);
        $path = self::BASE."companies/$id";
        $admin = $this->postJson($path.'/admins', ['name' => 'Extra', 'email' => 'extra@example.test', 'password' => 'company-only', 'password_confirmation' => 'company-only'])->assertCreated()->json('id');
        $this->patchJson($path.'/admins/'.$admin, ['name' => 'Updated'])->assertOk();
        $this->patchJson($path.'/status', ['status' => 'suspended', 'reason' => 'Check access'])->assertOk();
        $this->patchJson($path.'/status', ['status' => 'suspended', 'reason' => 'Duplicate'])->assertConflict();
        $this->getJson(self::URL.'?search=West&from=2026-12-24&to=2026-12-24')->assertOk()->assertJsonPath('total', 5);
        $this->getJson(self::URL.'?source=company')->assertJsonPath('total', 1);
        $this->getJson(self::URL.'?outcome=success&company_id='.$id)->assertJsonPath('total', 4);
        $this->getJson(self::URL.'?event=admin_update')->assertJsonPath('data.0.record_id', $admin);
        $this->getJson(self::URL.'?from=2026-12-25')->assertJsonPath('total', 0);
        $this->getJson(self::URL.'/company/1')->assertJsonPath('event', 'registration')->assertJsonPath('actor', 'Owner');
        $this->getJson(self::URL.'/access/1')->assertJsonPath('reason', 'Check access')->assertJsonPath('event', 'suspend');
        $this->getJson(self::URL.'/platform/1')->assertJsonPath('event','admin_create')->assertJsonMissingPath('reason');
    }
}
