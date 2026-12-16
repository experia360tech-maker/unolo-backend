<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LeaveTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/leaves';

    private const REQUEST = ['leave_type' => 'Annual', 'start_date' => '2027-12-31', 'end_date' => '2028-01-02', 'reason' => 'Personal'];

    private User $admin;

    private User $staff;

    private User $manager;

    private User $other;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 16));
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $key => $role) {
            $this->$key = User::create(['name' => $key, 'role' => $role, 'email' => $key.'@example.test', 'password' => 'testpass', 'is_active' => true]);
        }
        $this->staff->employee()->create(['employee_code' => 'E1', 'manager_id' => $this->manager->id]);
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'Other company']);
        $this->external->save();
    }

    private function policy(bool $two = false)
    {
        return $this->actingAs($this->admin)->postJson(self::API.'/policies', ['leave_type' => 'Annual', 'annual_days' => 2, 'two_step' => $two])->assertCreated()->json('id');
    }

    public function test_balances_and_two_stage_approval(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $this->policy(true);
        $id = $this->actingAs($this->staff)->postJson(self::API, self::REQUEST)->assertCreated()->assertJsonPath('stage', 'manager')->assertJsonPath('days', 3)->json('id');
        $this->getJson(self::API.'/balances?year=2027')->assertJsonPath('balances.0.available_days', 1);
        $this->getJson(self::API.'/balances?year=2028')->assertJsonPath('balances.0.pending_days', 2);
        $this->postJson(self::API, ['start_date' => '2028-01-03', 'end_date' => '2028-01-03'] + self::REQUEST)->assertConflict();
        $this->postJson(self::API, ['end_date' => '2027-12-31'] + self::REQUEST)->assertConflict();
        $review = self::API."/$id/review";
        $approve = ['status' => 'approved'];
        $this->patchJson($review, $approve)->assertForbidden();
        $this->actingAs($this->admin)->patchJson($review, $approve)->assertForbidden();
        $this->actingAs($this->manager)->getJson(self::API.'?scope=team&status=pending')->assertJsonCount(1, 'data');
        $this->patchJson($review, $approve)->assertOk()->assertJsonPath('stage', 'admin')->assertJsonPath('status', 'pending');
        $this->patchJson($review, $approve)->assertForbidden();
        $calendar = self::API.'/calendar?from=2027-12-31&to=2027-12-31';
        $this->getJson($calendar)->assertJsonCount(0, 'data');
        $this->actingAs($this->admin)->patchJson($review, $approve)->assertOk()->assertJsonPath('status', 'approved')->assertJsonCount(3, 'actions');
        $this->patchJson($review, $approve)->assertConflict();
        $this->getJson($calendar)->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.reason');
        $this->actingAs($this->staff)->getJson('/api/v1/attendance/report?date=2028-01-02')->assertJsonPath('data.0.status', 'on_leave');
        $this->getJson(self::API.'/balances?year=2028')->assertJsonPath('balances.0.approved_days', 2);
        $this->postJson(self::API."/$id/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
        $this->getJson(self::API.'/balances?year=2028')->assertJsonPath('balances.0.available_days', 2);
    }

    public function test_policy_limits_and_rejection(): void
    {
        $id = $this->policy();
        $path = self::API.'/policies/'.$id;
        $this->actingAs($this->external)->patchJson($path, ['active' => false])->assertNotFound();
        $this->actingAs($this->staff)->postJson(self::API.'/policies', [])->assertForbidden();
        $this->postJson(self::API, ['leave_type' => 'unknown'] + self::REQUEST)->assertJsonValidationErrors('leave_type');
        $this->postJson(self::API, ['end_date' => '2027-01-01'] + self::REQUEST)->assertJsonValidationErrors('end_date');
        $leave = $this->postJson(self::API, self::REQUEST)->assertCreated()->json('id');
        $review = self::API."/$leave/review";
        $this->actingAs($this->manager)->patchJson($review, ['status' => 'rejected'])->assertUnprocessable();
        $this->patchJson($review, ['status' => 'rejected', 'review_note' => 'Reschedule'])->assertOk();
        $this->actingAs($this->staff)->getJson(self::API.'/balances?year=2028')->assertJsonPath('balances.0.available_days', 2);
        $this->actingAs($this->admin)->patchJson($path, ['active' => false])->assertOk();
        $this->actingAs($this->staff)->postJson(self::API, self::REQUEST)->assertUnprocessable();
    }

    public function test_legacy_flow_and_company_isolation(): void
    {
        $id = $this->actingAs($this->staff)->postJson(self::API, self::REQUEST)->assertCreated()->json('id');
        $path = self::API."/$id";
        $this->getJson($path)->assertOk();
        foreach ([$this->other, $this->external] as $user) {
            $this->actingAs($user)->getJson($path)->assertNotFound();
            $this->getJson(self::API.'?scope=team')->assertJsonCount(0, 'data');
            $this->getJson(self::API.'/balances?user_id='.$this->staff->id)->assertNotFound();
            $this->patchJson($path.'/review', ['status' => 'approved'])->assertNotFound();
            $this->postJson($path.'/cancel')->assertNotFound();
        }
        $this->actingAs($this->manager)->postJson($path.'/cancel')->assertForbidden();
        $this->patchJson($path.'/review', ['status' => 'approved'])->assertOk()->assertJsonPath('status', 'approved');
        $this->travelTo(now()->setDate(2027, 12, 31));
        $this->actingAs($this->staff)->postJson($path.'/cancel')->assertConflict();
        $this->actingAs($this->admin)->postJson($path.'/cancel')->assertOk();
    }
}
