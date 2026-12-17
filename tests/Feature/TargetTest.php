<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TargetTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/targets';

    private const WEEK = ['period' => 'weekly', 'date' => '2026-12-17'];

    private int $team;

    private int $client;

    private User $admin;

    private User $manager;

    private User $employee;

    private User $other;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-16 18:31:00', 'UTC'));
        foreach (['admin' => 'admin', 'manager' => 'manager', 'employee' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $key => $role) {
            $this->$key = User::create(['name' => $key, 'role' => $role, 'email' => $key.'@example.test', 'password' => 'testpassword', 'is_active' => true]);
        }
        $this->team = DB::table('teams')->insertGetId(['company_id' => $this->employee->company_id, 'name' => 'West']);
        $this->manager->employee()->create(['employee_code' => 'M1', 'team_id' => $this->team]);
        $this->employee->employee()->create(['employee_code' => 'ST', 'team_id' => $this->team, 'manager_id' => $this->manager->id]);
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->external->save();
        $this->client = Client::create(['name' => 'Shop', 'owner_id' => $this->employee->id, 'created_by' => $this->manager->id])->id;
    }

    private function report(array $filters = []): string
    {
        return self::API.'?'.http_build_query($filters + self::WEEK);
    }

    public function test_permissions_and_team_isolation(): void
    {
        $goal = self::WEEK + ['visits' => 5];
        $this->getJson($this->report())->assertUnauthorized();
        $this->actingAs($this->employee)->patchJson(self::API, $goal + ['user_id' => $this->employee->id])->assertForbidden();
        $this->actingAs($this->manager)->patchJson(self::API, $goal + ['user_id' => $this->manager->id])->assertForbidden();
        $this->patchJson(self::API, $goal + ['user_id' => $this->other->id])->assertNotFound();
        $this->patchJson(self::API, $goal + ['team_id' => $this->team])->assertForbidden();
        $this->getJson($this->report(['scope' => 'teams']))->assertForbidden();
        $this->patchJson(self::API, $goal + ['user_id' => $this->employee->id])->assertOk();
        $this->getJson($this->report())->assertJsonPath('results.total', 2);
        $this->actingAs($this->employee)->getJson($this->report())->assertJsonPath('results.total', 1)->assertJsonPath('results.data.0.visits.target', 5);
        foreach ([$this->other, $this->external] as $actor) {
            $this->actingAs($actor)->getJson($this->report(['user_id' => $this->employee->id]))->assertJsonPath('results.total', 0);
        }
        $this->patchJson(self::API, $goal + ['team_id' => $this->team])->assertNotFound();
        $this->patchJson(self::API, $goal + ['user_id' => $this->employee->id])->assertNotFound();
        $this->getJson($this->report(['scope' => 'teams']))->assertJsonPath('results.total', 0);
    }

    public function test_partial_edits_and_closed_period(): void
    {
        $goal = self::WEEK + ['user_id' => $this->employee->id];
        $this->actingAs($this->admin);
        foreach ([$goal, $goal + ['visits' => 0], $goal + ['visits' => 3, 'team_id' => $this->team], self::WEEK + ['visits' => 3], $goal + ['sales_paise' => -1]] as $invalid) {
            $this->patchJson(self::API, $invalid)->assertUnprocessable();
        }
        $this->patchJson(self::API, $goal + ['sales_paise' => 100, 'visits' => 1])->assertOk()->assertJsonPath('starts_on', '2026-12-14');
        $this->patchJson(self::API, ['date' => '2026-12-20', 'visits' => 3] + $goal)->assertOk()->assertJsonPath('sales_paise', 100);
        $this->patchJson(self::API, $goal + ['sales_paise' => null])->assertOk()->assertJsonPath('visits', 3);
        $this->assertDatabaseCount('performance_targets', 1);
        $this->getJson($this->report(['user_id' => $this->employee->id]))->assertJsonPath('ends_on', '2026-12-20')->assertJsonPath('results.data.0.sales_paise.achievement_percent', null);
        $this->travel(4)->days();
        $this->patchJson(self::API, $goal + ['visits' => 4])->assertConflict();
        $this->employee->update(['is_active' => false]);
        $this->patchJson(self::API, ['date' => '2026-12-22', 'visits' => 4] + $goal)->assertNotFound();
    }

    public function test_daily_weekly_monthly_visit_boundaries(): void
    {
        foreach (['2026-12-13 18:29:59', '2026-12-13 18:30:00', '2026-12-16 18:29:59', '2026-12-16 18:30:00', '2026-11-30 18:29:59'] as $time) {
            DB::table('visits')->insert(['user_id' => $this->employee->id, 'client_id' => $this->client, 'check_in_at' => $time]);
        }
        $this->actingAs($this->employee);
        foreach (['daily' => 1, 'weekly' => 3, 'monthly' => 4] as $period => $count) {
            $this->getJson($this->report(['period' => $period]))->assertOk()->assertJsonPath('results.data.0.visits.actual', $count);
        }
    }

    public function test_sales_and_collection_credit_and_team_totals(): void
    {
        $id = DB::table('sales_orders')->insertGetId(['user_id' => $this->employee->id, 'client_id' => $this->client, 'booked_by' => $this->manager->id, 'reference' => 'X', 'items' => '[]', 'subtotal_paise' => 1500, 'discount_paise' => 250, 'total_paise' => 1250, 'paid_paise' => 600, 'created_at' => now()]);
        foreach ([$this->employee, $this->manager] as $actor) {
            DB::table('order_payments')->insert(['order_id' => $id, 'collected_by' => $actor->id, 'reference' => $actor->name, 'amount_paise' => 300, 'method' => 'cash', 'created_at' => now()]);
        }
        $this->actingAs($this->admin)->patchJson(self::API, self::WEEK + ['team_id' => $this->team, 'sales_paise' => 1000, 'collections_paise' => 900])->assertOk();
        $this->getJson($this->report(['scope' => 'teams']))->assertJsonPath('results.data.0.sales_paise.achievement_percent', 125)
            ->assertJsonPath('results.data.0.sales_paise.remaining', 0)->assertJsonPath('results.data.0.collections_paise.achievement_percent', 66.67);
        $this->getJson($this->report(['user_id' => $this->employee->id]))->assertJsonPath('results.data.0.sales_paise.actual', 1250)->assertJsonPath('results.data.0.collections_paise.actual', 300);
        $this->getJson($this->report(['user_id' => $this->manager->id]))->assertJsonPath('results.data.0.sales_paise.actual', 0)->assertJsonPath('results.data.0.collections_paise.actual', 300);
        $this->deleteJson('/api/v1/teams/'.$this->team)->assertNoContent();
        $this->assertDatabaseCount('performance_targets',0);
    }
}
