<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PlatformPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/super-admin/password';

    private const DATA = ['current_password' => 'previous-example', 'password' => 'replacement-example', 'password_confirmation' => 'replacement-example'];

    private SuperAdmin $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = SuperAdmin::create(['email' => 'operator@example.test', 'name' => 'Operator', 'password' => self::DATA['current_password']]);
    }

    public function test_change_revokes_all_operator_tokens_and_logs_no_passwords(): void
    {
        $token = $this->operator->createToken('session', ['platform'])->plainTextToken;
        $this->operator->createToken('phone', ['platform']);
        $this->withToken($token)->patchJson(self::URL, self::DATA)->assertOk();
        $this->assertSame(0, $this->operator->tokens()->count());
        $this->assertDatabaseHas('platform_audit_logs', ['event' => 'password_change', 'http_status' => 200]);
        $this->assertStringNotContainsString(self::DATA['password'], DB::table('platform_audit_logs')->get()->toJson());
        Auth::forgetGuards();
        $this->getJson('/api/v1/super-admin/me')->assertUnauthorized();
        foreach (['current_password' => 422, 'password' => 200] as $field => $code) {
            $this->postJson('/api/v1/super-admin/login', ['email' => $this->operator->email, 'password' => self::DATA[$field]])->assertStatus($code);
        }
    }

    public function test_wrong_password_reuse_confirmation_and_rate_limit(): void
    {
        $this->withToken($this->operator->createToken('console', ['platform'])->plainTextToken);
        foreach ([['current_password' => 'incorrect'], ['password_confirmation' => 'no'], ['id' => 123], ['password' => 'previous-example', 'password_confirmation' => 'previous-example'], ['current_password' => null]] as $invalid) {
            $this->patchJson(self::URL, $invalid + self::DATA)->assertUnprocessable();
        }
        $this->patchJson(self::URL, self::DATA)->assertStatus(429);
        $this->assertSame(1, $this->operator->tokens()->count());
        $this->assertTrue(Hash::check(self::DATA['current_password'], $this->operator->fresh()->password));
    }

    public function test_tenant_cannot_change_operator_password(): void
    {
        $this->patchJson(self::URL, self::DATA)->assertUnauthorized();
        $owner = User::create(['email' => 'owner@example.test', 'name' => 'Owner', 'role' => 'admin', 'password' => 'owner-example', 'is_active' => true]);
        $this->withToken($owner->createToken('web')->plainTextToken)->patchJson(self::URL, self::DATA)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($this->operator->createToken('console', ['platform'])->plainTextToken)
            ->patchJson('/api/v1/super-admin/companies/'.$owner->company_id.'/admins/'.$owner->id, array_diff_key(self::DATA, ['current_password' => true]))->assertOk();
        $this->assertSame(0, $owner->tokens()->count());
        $this->assertTrue(Hash::check(self::DATA['password'], $owner->fresh()->password));
        $this->assertTrue(Hash::check(self::DATA['current_password'], $this->operator->fresh()->password));
        $this->assertDatabaseHas('platform_audit_logs', ['event' => 'admin_password_reset', 'record_id' => $owner->id]);
    }

    public function test_recovery_requires_matching_confirmation_and_revokes_sessions(): void
    {
        $this->operator->createToken('console', ['platform']);
        $this->artisan('super-admin:reset-password nobody@example.test')->assertFailed();
        $command = 'super-admin:reset-password operator@example.test';
        $this->artisan($command)->expectsQuestion('New password', self::DATA['password'])->expectsQuestion('Confirm password', 'other')->assertFailed();
        $this->assertSame(1, $this->operator->tokens()->count());
        $this->artisan($command)->expectsQuestion('New password', self::DATA['password'])->expectsQuestion('Confirm password', self::DATA['password'])->assertSuccessful();
        $this->assertSame(0, $this->operator->tokens()->count());
        $this->assertTrue(Hash::check(self::DATA['password'],$this->operator->fresh()->password));
    }
}
