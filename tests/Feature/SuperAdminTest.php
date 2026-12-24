<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/super-admin/';

    private const LOGIN = ['email' => 'platform@example.test', 'password' => 'disposable-only'];

    public function test_console_renders_without_exposing_account_data(): void
    {
        $this->createAdmin();
        $this->get('/super-admin')->assertOk()->assertViewIs('super-admin')
            ->assertSee('data-page="workforce"', false)->assertSee('Employee Overview')
            ->assertSee('data-page="health"', false)->assertSee('System Health')
            ->assertSee('id="workRows"', false)->assertSee('id="healthCards"', false)
            ->assertSee('aria-controls="registrationPassword"', false)
            ->assertSee('aria-controls="registrationConfirmation"', false)
            ->assertDontSee('<span>ID</span>', false)
            ->assertSee('Sign in')->assertSee('autocomplete="current-password"', false)
            ->assertSee('data-page="support"', false)->assertSee('Support management')
            ->assertSee('id="supportCompose"', false)->assertSee('Resolve ticket')->assertSee('Reopen ticket')
            ->assertDontSee(self::LOGIN['email'])->assertDontSee(self::LOGIN['password']);
    }

    private function createAdmin(): SuperAdmin
    {
        return SuperAdmin::create(self::LOGIN + ['name' => 'Operator'])->refresh();
    }

    public function test_server_provisioning_and_duplicate_rejection(): void
    {
        $command = 'super-admin:create Platform@example.test Operator';
        $this->artisan($command)->expectsQuestion('Password (12 to 72 bytes)', self::LOGIN['password'])
            ->expectsQuestion('Confirm password', self::LOGIN['password'])->assertSuccessful();
        $this->artisan($command)->assertFailed();
        $this->assertDatabaseCount('super_admins', 1);
        $this->assertDatabaseCount('users', 0);
        $this->postJson(self::API.'login', self::LOGIN)->assertOk();
        $this->postJson(self::API.'register', self::LOGIN)->assertNotFound();
    }

    public function test_session_identity_logout_and_expiry(): void
    {
        $admin = $this->createAdmin();
        $token = $this->postJson(self::API.'login', self::LOGIN + ['device_name' => 'browser'])
            ->assertOk()->assertJsonPath('user.role', 'super_admin')->assertJsonMissingPath('user.password')
            ->assertJsonStructure(['expires_at', 'token'])->json('token');
        $second = $this->postJson(self::API.'login', self::LOGIN)->json('token');
        $this->withToken($token)->getJson(self::API.'me')->assertOk()
            ->assertJsonPath('id', $admin->id)->assertJsonMissingPath('password');
        Auth::forgetGuards();
        $this->postJson(self::API.'logout')->assertOk();
        Auth::forgetGuards();
        $this->getJson(self::API.'me')->assertUnauthorized();
        $this->withToken($second)->getJson(self::API.'me')->assertOk();
        Auth::forgetGuards();
        $this->travel(9)->hours();
        $this->getJson(self::API.'me')->assertUnauthorized();
    }

    public function test_company_and_platform_sessions_are_isolated(): void
    {
        $admin = $this->createAdmin();
        $this->postJson('/api/v1/login', self::LOGIN)->assertUnprocessable();
        $this->withToken($admin->createToken('test', ['platform'])->plainTextToken)
            ->getJson('/api/v1/me')->assertForbidden();
        Auth::forgetGuards();
        $company = User::create(['email' => 'tenant@example.test', 'password' => 'tenant-password',
            'role' => 'admin', 'name' => 'Tenant', 'is_active' => true]);
        $this->postJson(self::API.'login', ['email' => $company->email, 'password' => 'tenant-password'])->assertUnprocessable();
        $this->withToken($company->createToken('test')->plainTextToken)->getJson(self::API.'me')->assertForbidden();
        $this->postJson(self::API.'logout')->assertForbidden();
        $this->assertSame(1, $company->tokens()->count());
    }

    public function test_disabled_account_and_missing_authentication(): void
    {
        $this->getJson(self::API.'me')->assertUnauthorized();
        $this->postJson(self::API.'logout')->assertUnauthorized();
        $admin = $this->createAdmin();
        $token = $admin->createToken('test', ['platform'])->plainTextToken;
        $admin->is_active = false;
        $admin->save();
        $this->postJson(self::API.'login', self::LOGIN)->assertUnprocessable();
        $this->withToken($token)->getJson(self::API.'me')->assertForbidden();
    }

    public function test_validation_unknown_email_bad_password_and_rate_limit(): void
    {
        $this->createAdmin();
        $this->postJson(self::API.'login')->assertJsonValidationErrors(['email', 'password']);
        $message = $this->postJson(self::API.'login', ['email' => 'missing@example.test'] + self::LOGIN)
            ->assertUnprocessable()->json('message');
        for ($i = 0; $i < 3; $i++) {
            $this->postJson(self::API.'login', ['password' => 'incorrect'] + self::LOGIN)
                ->assertUnprocessable()->assertJsonPath('message', $message);
        }
        $this->postJson(self::API.'login', self::LOGIN)->assertStatus(429);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
