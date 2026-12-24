<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private const OVERVIEW = '/api/v1/super-admin/employee-overview';
    private const HEALTH = '/api/v1/super-admin/system-health';

    private function authenticate(): void
    {
        $operator = SuperAdmin::create(['name' => 'Operator', 'email' => 'operator@example.test', 'password' => 'disposable-only']);
        $this->withToken($operator->createToken('test', ['platform'])->plainTextToken);
    }

    public function test_platform_only(): void
    {
        $this->getJson(self::OVERVIEW)->assertUnauthorized();
        $this->getJson(self::HEALTH)->assertUnauthorized();
        $user = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'disposable-only', 'role' => 'admin']);
        $this->withToken($user->createToken('tenant')->plainTextToken);
        $this->getJson(self::OVERVIEW)->assertForbidden();
        $this->getJson(self::HEALTH)->assertForbidden();
    }

    public function test_counts_are_company_scoped_and_include_disabled_users(): void
    {
        $this->authenticate();
        $id = DB::table('companies')->insertGetId(['name' => 'Sample A']);
        DB::table('companies')->insert(['name' => 'Sample B', 'status' => 'suspended']);
        foreach (['employee', 'employee', 'manager', 'admin'] as $i => $role) {
            DB::table('users')->insert(['company_id' => $id, 'name' => 'Test', 'email' => "$i@example.test",
                'password' => 'unused', 'role' => $role, 'is_active' => $i < 2]);
        }
        $this->getJson(self::OVERVIEW.'?search=Sample')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.employees_count', 2)->assertJsonPath('data.0.managers_count', 1)
            ->assertJsonPath('data.0.inactive_users_count', 2)->assertJsonPath('data.1.employees_count', 0)
            ->assertJsonPath('data.1.managers_count', 0)->assertJsonPath('data.1.inactive_users_count', 0);
        $this->getJson(self::OVERVIEW.'?company_id='.$id)->assertJsonCount(1, 'data');
        $this->getJson(self::OVERVIEW.'?company_id=99999')->assertJsonCount(0, 'data');
        $this->getJson(self::OVERVIEW.'?page=0&company_id=-1')->assertJsonValidationErrors(['page', 'company_id']);
    }

    public function test_health_tracks_requests_and_expires_old_samples(): void
    {
        $this->authenticate();
        $this->freezeTime();
        $this->getJson(self::HEALTH)->assertOk()->assertJsonPath('status', 'ok')->assertJsonPath('api.average_ms', null);
        $this->getJson('/api/v1/health')->assertExactJson(['status' => 'ok']);
        $this->getJson(self::HEALTH)->assertJsonPath('api.requests', 2)->assertJsonPath('database.connected', true);
        $this->travel(15)->minutes();
        $this->getJson(self::HEALTH)->assertJsonPath('api.requests', 0);
        $this->assertDatabaseCount('api_minutes', 1);
    }

    public function test_degraded_health_without_job_contents(): void
    {
        $this->authenticate();
        DB::table('api_minutes')->insert(['minute' => intdiv(now()->timestamp, 60), 'requests' => 2, 'errors' => 1, 'duration_us' => 25000]);
        foreach ([1, 25] as $hours) {
            DB::table('failed_jobs')->insert(['uuid' => (string) $hours, 'connection' => 'test', 'queue' => 'test',
                'payload' => 'private-data', 'exception' => 'private-data', 'failed_at' => now()->subHours($hours)]);
        }
        $this->getJson(self::HEALTH)->assertOk()->assertJsonPath('status', 'degraded')
            ->assertJsonPath('api.server_errors', 1)->assertJsonPath('api.average_ms', 12.5)
            ->assertJsonPath('failed_jobs.total', 2)->assertJsonPath('failed_jobs.last_24h', 1)->assertDontSee('private-data');
        config(['queue.failed.driver' => null]);
        $this->getJson(self::HEALTH)->assertJsonPath('failed_jobs', null)->assertJsonPath('status', 'degraded');
    }
}
