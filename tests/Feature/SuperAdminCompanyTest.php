<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Models\User;
use App\Services\CompanyProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SuperAdminCompanyTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/super-admin/companies';

    private const SUSPEND = ['status' => 'suspended', 'reason' => 'Account review'];

    private const LOGIN = ['email' => 'owner@example.test', 'password' => 'tenant-example'];

    private string $platform;

    private User $owner;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->platform = SuperAdmin::create(['email' => 'platform@example.test', 'name' => 'Operator', 'password' => 'platform-example'])
            ->createToken('test', ['platform'])->plainTextToken;
        $record = app(CompanyProvisioner::class)->create(self::LOGIN + [
            'company_name' => 'North Stars', 'admin_name' => 'Owner', 'password_confirmation' => self::LOGIN['password'],
        ]);
        $this->owner = User::findOrFail($record['admin']['id']);
        $this->path = self::API.'/'.$this->owner->company_id;
    }

    public function test_search_filters_pagination_and_limited_profile(): void
    {
        $this->withToken($this->platform);
        foreach (['Stars', 'owner@example.test'] as $term) {
            $this->getJson(self::API.'?search='.$term.'&status=active')->assertOk()
                ->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'North Stars')
                ->assertJsonPath('data.0.accounts_count', 1)->assertJsonPath('data.0.admins_count', 1);
        }
        $this->getJson($this->path)->assertOk()->assertJsonPath('admins.0.email', self::LOGIN['email'])
            ->assertJsonMissingPath('admins.0.password')->assertJsonMissingPath('admins.0.remember_token');
        $this->getJson(self::API.'?status=suspended')->assertJsonPath('total', 0);
        DB::table('companies')->insert(array_fill(0, 20, ['name' => 'South']));
        $this->getJson(self::API.'?page=2')->assertJsonCount(2, 'data');
    }

    public function test_platform_permission_is_required_for_every_action(): void
    {
        foreach ([null, $this->owner->createToken('tenant')->plainTextToken] as $token) {
            if ($token) {
                $this->withToken($token);
            }
            $expected = $token ? 403 : 401;
            $this->postJson(self::API)->assertStatus($expected);
            $this->deleteJson($this->path)->assertStatus($expected);
            $this->postJson($this->path.'/restore')->assertStatus($expected);
            $this->getJson(self::API)->assertStatus($expected);
            $this->getJson($this->path)->assertStatus($expected);
            $this->patchJson($this->path.'/status', self::SUSPEND)->assertStatus($expected);
        }
        $this->assertDatabaseCount('company_access_changes', 0);
    }

    public function test_invalid_requests_and_unknown_company(): void
    {
        $this->withToken($this->platform);
        $this->getJson(self::API.'?page=0&status=other')->assertJsonValidationErrors(['status', 'page']);
        $this->patchJson($this->path.'/status', ['status' => 'removed'])->assertJsonValidationErrors(['status', 'reason']);
        $this->getJson(self::API.'/98765')->assertNotFound();
        $this->patchJson(self::API.'/98765/status', self::SUSPEND)->assertNotFound();
        $this->assertDatabaseCount('company_access_changes', 0);
    }

    public function test_suspend_and_restore_isolate_company_and_keep_disabled_members_disabled(): void
    {
        $other = User::create(['name' => 'Other', 'email' => 'other@example.test', 'role' => 'admin', 'password' => 'other-example', 'is_active' => true]);
        $external = $other->createToken('other')->plainTextToken;
        $member = $this->owner->replicate();
        $member->email = 'member@example.test';
        $member->role = 'employee';
        $member->is_active = false;
        $member->save();
        $old = $this->owner->createToken('company')->plainTextToken;
        $this->withToken($this->platform)->patchJson($this->path.'/status', self::SUSPEND)
            ->assertOk()->assertJsonPath('changes.0.actor', 'Operator')->assertJsonPath('changes.0.reason', 'Account review');
        $this->patchJson($this->path.'/status', self::SUSPEND)->assertConflict();
        $this->getJson(self::API.'?status=suspended')->assertJsonPath('total', 1);
        Auth::forgetGuards();
        $this->withToken($old)->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/login', self::LOGIN)->assertUnprocessable();
        $this->post('/login', self::LOGIN)->assertSessionHasErrors('email');
        $this->actingAs($this->owner, 'web')->get('/dashboard')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($external)->getJson('/api/v1/me')->assertOk();
        Auth::forgetGuards();
        $this->withToken($this->platform)->patchJson($this->path.'/status', ['status' => 'active', 'reason' => 'Reviewed'])
            ->assertOk()->assertJsonPath('status', 'active')->assertJsonCount(2, 'changes');
        Auth::forgetGuards();
        $this->withToken($old)->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/login', self::LOGIN)->assertOk();
        $this->assertFalse($member->fresh()->is_active);
    }

    public function test_company_registration_and_duplicate_email(): void
    {
        $this->withToken($this->platform);
        $data = ['company_name' => 'New', 'admin_name' => 'Admin', 'email' => 'first@example.test',
            'password' => 'disposable-only', 'password_confirmation' => 'disposable-only', 'status' => 'suspended'];
        $this->postJson(self::API, ['password_confirmation' => 'bad'] + $data)->assertJsonValidationErrors('password');
        $result = $this->postJson(self::API, $data)->assertCreated()->assertJsonPath('company.status', 'suspended')
            ->assertJsonPath('admin.role', 'admin')->assertJsonMissingPath('admin.password');
        $id = $result->json('company.id');
        $this->assertSame($id, $result->json('admin.company_id'));
        $this->assertFalse(User::findOrFail($result->json('admin.id'))->hasCompanyAccess());
        $this->postJson(self::API, $data)->assertJsonValidationErrors('email');
        $this->assertSame(1, DB::table('companies')->where('name', 'New')->count());
        $this->assertDatabaseHas('platform_audit_logs', ['event' => 'company_create', 'company_id' => $id]);
    }

    public function test_recoverable_deletion_and_explicit_reactivation(): void
    {
        $this->withToken($this->platform);
        $this->owner->createToken('original');
        $reason = ['reason' => 'Tenant request'];
        $this->deleteJson($this->path)->assertJsonValidationErrors('reason');
        $this->deleteJson(self::API.'/99999', $reason)->assertNotFound();
        $this->postJson($this->path.'/restore', $reason)->assertConflict();
        $this->deleteJson($this->path, $reason)->assertOk()->assertJsonPath('status', 'deleted');
        $this->assertFalse($this->owner->hasCompanyAccess());
        $this->assertSame(0, $this->owner->tokens()->count());
        $this->getJson(self::API.'?search=Stars')->assertJsonPath('total', 0);
        $this->getJson(self::API.'?status=deleted')->assertJsonPath('total', 1);
        $this->getJson('/api/v1/super-admin/employee-overview?search=Stars')->assertJsonPath('total', 0);
        $this->getJson('/api/v1/super-admin/company-admins')->assertJsonPath('total', 0);
        $this->deleteJson($this->path, $reason)->assertConflict();
        $this->patchJson($this->path.'/status', self::SUSPEND)->assertConflict();
        $this->postJson($this->path.'/restore', $reason)->assertJsonPath('status', 'suspended');
        $this->assertFalse($this->owner->hasCompanyAccess());
        $this->patchJson($this->path.'/status', ['status' => 'active'] + $reason)->assertOk();
        $this->assertTrue($this->owner->hasCompanyAccess());
        foreach (['company_delete', 'company_restore'] as $event) {
            $this->getJson('/api/v1/super-admin/audit-logs?event='.$event)->assertOk()->assertJsonPath('total', 1);
        }
    }
}
