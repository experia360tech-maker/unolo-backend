<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/change-password';

    private const DATA = ['current_password' => 'original-test-only', 'password' => 'updated-test-only', 'password_confirmation' => 'updated-test-only'];

    private function account(string $role): User
    {
        return User::create(['name' => $role, 'role' => $role, 'email' => "$role@example.test",
            'password' => self::DATA['current_password'], 'is_active' => true]);
    }

    public static function roles(): array
    {
        return [['admin'], ['manager'], ['employee']];
    }

    #[DataProvider('roles')]
    public function test_own_password_and_token_revocation(string $role): void
    {
        $user = $this->account($role);
        if ($role === 'employee') {
            $user->custom_role_id = DB::table('custom_roles')->insertGetId([
                'company_id' => $user->company_id, 'name' => 'Restricted', 'permissions' => '["tasks.read"]',
            ]);
            $user->save();
        }
        $other = $this->account($role === 'admin' ? 'manager' : 'admin');
        $other->createToken('other');
        $token = $user->createToken('phone')->plainTextToken;
        $user->createToken('desktop');
        $this->withToken($token)->patchJson(self::URL, self::DATA)->assertOk()
            ->assertExactJson(['message' => 'Password changed successfully. Please sign in again.']);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, $other->tokens()->count());
        $this->assertTrue(Hash::check(self::DATA['current_password'], $other->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $user->id, 'resource' => 'change-password', 'http_status' => 200]);
        $logs = DB::table('audit_logs')->get()->toJson();
        foreach (self::DATA as $secret) {
            $this->assertStringNotContainsString($secret, $logs);
        }
        Auth::forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        foreach (['current_password' => 422, 'password' => 200] as $field => $status) {
            $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => self::DATA[$field]])->assertStatus($status);
        }
    }

    public function test_invalid_requests_do_not_change_credentials_or_tokens(): void
    {
        $user = $this->account('manager');
        $this->withToken($user->createToken('mobile')->plainTextToken);
        $this->patchJson(self::URL, [])->assertJsonValidationErrors(['current_password', 'password', 'password_confirmation']);
        $this->patchJson(self::URL, ['current_password' => 'wrong'] + self::DATA)->assertJsonValidationErrors('current_password');
        $this->patchJson(self::URL, ['password_confirmation' => 'different'] + self::DATA)->assertJsonValidationErrors('password');
        $this->patchJson(self::URL, ['current_password' => self::DATA['password']] + self::DATA)->assertJsonValidationErrors('password');
        $this->patchJson(self::URL, ['user_id' => 123] + self::DATA)->assertJsonValidationErrors('user_id');
        $this->patchJson(self::URL, self::DATA)->assertStatus(429);
        $this->assertTrue(Hash::check(self::DATA['current_password'], $user->fresh()->password));
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_password_limits(): void
    {
        $this->withToken($this->account('employee')->createToken('test')->plainTextToken);
        foreach (['short', str_repeat('é', 37), "new\0password", self::DATA['current_password']] as $value) {
            $this->patchJson(self::URL, ['password' => $value, 'password_confirmation' => $value] + self::DATA)
                ->assertJsonValidationErrors('password');
        }
    }

    public function test_requires_an_active_company_account(): void
    {
        $this->patchJson(self::URL, self::DATA)->assertUnauthorized();
        $operator = SuperAdmin::create(['name' => 'Operator', 'email' => 'operator@example.test', 'password' => self::DATA['current_password']]);
        $this->withToken($operator->createToken('platform', ['platform'])->plainTextToken)->patchJson(self::URL, self::DATA)->assertForbidden();
        Auth::forgetGuards();
        $user = $this->account('admin');
        $user->update(['is_active' => false]);
        $this->withToken($user->createToken('test')->plainTextToken)->patchJson(self::URL, self::DATA)->assertForbidden();
        Auth::forgetGuards();
        $user->update(['is_active' => true]);
        DB::table('companies')->where('id', $user->company_id)->update(['status' => 'suspended']);
        $this->patchJson(self::URL, self::DATA)->assertForbidden();
    }
}
