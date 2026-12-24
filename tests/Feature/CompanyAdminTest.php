<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CompanyAdminTest extends TestCase
{
    use RefreshDatabase;

    private const ROOT = '/api/v1/super-admin/';

    private const DATA = ['name' => 'New Admin', 'email' => 'new@example.test', 'password' => 'example-only-123', 'password_confirmation' => 'example-only-123'];

    private User $owner;

    private string $url;

    private int $other;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::create(['name' => 'Primary', 'role' => 'admin', 'email' => 'owner@example.test', 'password' => 'example-only', 'is_active' => true]);
        $this->other = DB::table('companies')->insertGetId(['name' => 'Other', 'status' => 'suspended']);
        $this->url = self::ROOT.'companies/'.$this->owner->company_id.'/admins';
        $this->token = SuperAdmin::create(['name' => 'Operator', 'email' => 'operator@example.test', 'password' => 'example-only'])->createToken('test', ['platform'])->plainTextToken;
    }

    public function test_platform_access_required(): void
    {
        foreach ([null, $this->owner->createToken('test')->plainTextToken] as $token) {
            if ($token) {
                $this->withToken($token);
            }
            $status = $token ? 403 : 401;
            $this->getJson(self::ROOT.'dashboard')->assertStatus($status);
            $this->getJson(self::ROOT.'company-admins')->assertStatus($status);
            $this->postJson($this->url, self::DATA)->assertStatus($status);
            $this->patchJson($this->url.'/'.$this->owner->id, ['name' => 'Changed'])->assertStatus($status);
        }
    }

    public function test_create_list_and_dashboard(): void
    {
        $this->withToken($this->token);
        $this->postJson($this->url, self::DATA)->assertCreated()->assertJsonMissingPath('password')->assertJsonPath('is_active', true);
        $this->getJson(self::ROOT.'dashboard')->assertOk()->assertJsonPath('admins', 2)->assertJsonPath('companies', 2)->assertJsonPath('suspended', 1);
        $this->getJson(self::ROOT.'company-admins?search=new&status=enabled')->assertJsonPath('total', 1)->assertJsonPath('data.0.email', self::DATA['email'])->assertJsonMissingPath('data.0.password');
        $this->getJson(self::ROOT.'company-admins?company_id='.$this->other)->assertJsonPath('total', 0);
        $this->postJson($this->url, self::DATA)->assertJsonValidationErrors('email');
        $this->postJson($this->url, ['role' => 'super_admin', 'company_id' => $this->other] + self::DATA)->assertJsonValidationErrors(['role', 'company_id']);
        $this->postJson(self::ROOT.'companies/999/admins', self::DATA)->assertNotFound();
    }

    public function test_only_matching_admin_can_be_updated_and_last_admin_is_protected(): void
    {
        $this->withToken($this->token);
        $this->patchJson(self::ROOT.'companies/'.$this->other.'/admins/'.$this->owner->id, ['name' => 'Wrong'])->assertNotFound();
        $this->patchJson($this->url.'/'.$this->owner->id, ['is_active' => false])->assertConflict();
        $this->patchJson($this->url.'/'.$this->owner->id, ['password' => 'example-only-123'])->assertJsonValidationErrors('password');
        $staff = User::create(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'example-only', 'role' => 'employee', 'is_active' => true]);
        $this->patchJson($this->url.'/'.$staff->id, ['name' => 'Wrong'])->assertNotFound();
        $this->assertTrue($this->owner->fresh()->is_active);
        $this->assertSame('Staff', $staff->fresh()->name);
    }

    public function test_edit_password_and_access_revoke_tokens_and_sync_profile(): void
    {
        $this->withToken($this->token);
        $this->postJson($this->url, self::DATA)->assertCreated();
        $path = $this->url.'/'.$this->owner->id;
        $this->owner->createToken('test');
        $this->patchJson($path, ['name' => 'Edited', 'email' => 'edited@example.test', 'password' => 'changed-example', 'password_confirmation' => 'changed-example'])->assertOk()->assertJsonPath('name', 'Edited');
        $this->assertTrue(Hash::check('changed-example', $this->owner->fresh()->password));
        $this->assertSame(0, $this->owner->tokens()->count());
        $this->owner->createToken('test');
        $profile = Employee::create(['user_id' => $this->owner->id, 'employee_code' => 'AA', 'status' => 'active']);
        $report = Employee::create(['user_id' => User::whereEmail(self::DATA['email'])->first()->id, 'employee_code' => 'BB', 'manager_id' => $this->owner->id]);
        $this->patchJson($path, ['is_active' => false])->assertConflict();
        $report->update(['manager_id' => null]);
        $this->patchJson($path, ['is_active' => false])->assertOk();
        $this->assertSame(0, $this->owner->tokens()->count());
        $this->assertSame('inactive', $profile->fresh()->status);
        $this->getJson(self::ROOT.'dashboard')->assertJsonPath('disabled', 1);
        $this->patchJson($path, ['is_active' => true])->assertOk();
        $this->assertSame('active',$profile->fresh()->status);
    }
}
