<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/super-admin/analytics';

    private function authenticate(): void
    {
        $operator = SuperAdmin::create(['name' => 'Operator', 'email' => 'operator@example.test', 'password' => 'disposable-only']);
        $this->withToken($operator->createToken('test', ['platform'])->plainTextToken);
    }

    public function test_platform_only(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $user = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'disposable-only', 'role' => 'admin', 'is_active' => true]);
        $this->withToken($user->createToken('tenant')->plainTextToken)->getJson(self::URL)->assertForbidden();
    }

    public function test_empty_periods_and_invalid_ranges(): void
    {
        $this->authenticate();
        $this->getJson(self::URL)->assertOk()->assertJsonCount(30, 'daily')->assertJsonPath('totals.registrations', 0)
            ->assertJsonPath('totals.logins', 0)->assertJsonCount(0, 'top_companies');
        $this->getJson(self::URL.'?days=90')->assertJsonCount(90, 'daily');
        $this->getJson(self::URL.'?days=8')->assertJsonValidationErrors('days');
    }

    public function test_daily_window_distinct_companies_and_ranking(): void
    {
        $this->authenticate();
        $this->travelTo(now('UTC')->setDate(2026, 12, 24)->setTime(12, 0));
        $a = DB::table('companies')->insertGetId(['name' => 'A', 'created_at' => '2026-12-18 00:00:00']);
        $b = DB::table('companies')->insertGetId(['name' => 'B', 'created_at' => '2026-12-17 23:59:59']);
        foreach ([[$a, 1, 'login', 6], [$a, 1, 'login', 0], [$b, 2, 'login', 1], [$b, 2, 'login_failed', 0], [$b, 2, 'login', 7], [$b, 2, 'logout', 0]] as [$id,$actor,$event,$ago]) {
            DB::table('audit_logs')->insert(['company_id' => $id, 'actor_id' => $actor, 'event' => $event, 'method' => 'POST',
                'route' => 'api/v1/login', 'resource' => 'login', 'result_ids' => '[]', 'http_status' => 200, 'created_at' => now('UTC')->subDays($ago)->startOfDay()]);
        }
        $this->getJson(self::URL.'?days=7')->assertOk()->assertJsonCount(7, 'daily')
            ->assertJsonPath('from', '2026-12-18')->assertJsonPath('to', '2026-12-24')
            ->assertJsonPath('totals.registrations', 1)->assertJsonPath('totals.companies_with_logins', 2)
            ->assertJsonPath('totals.logins', 3)->assertJsonPath('totals.failed', 1)
            ->assertJsonPath('daily.0.logins', 1)->assertJsonPath('daily.1.logins', 0)->assertJsonPath('daily.6.failed', 1)
            ->assertJsonPath('top_companies.0.name', 'A')->assertJsonPath('top_companies.0.users', 1)
            ->assertJsonPath('top_companies.0.logins',2)->assertJsonMissingPath('top_companies.0.actor_id');
    }
}
