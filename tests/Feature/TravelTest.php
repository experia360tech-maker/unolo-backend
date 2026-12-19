<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TravelTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/travel';

    private const TRIP = ['origin' => 'Delhi', 'destination' => 'Jaipur', 'purpose' => 'Site visit', 'start_date' => '2026-12-18', 'end_date' => '2026-12-19', 'requested_advance_paise' => 12000];

    private User $admin;

    private User $manager;

    private User $staff;

    private User $other;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 19)->setTime(10, 0));
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $name => $role) {
            $this->$name = User::create(['name' => $name, 'email' => $name.'@example.test', 'password' => 'testpassword', 'role' => $role, 'is_active' => true]);
        }
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->external->save();
        $this->staff->employee()->create(['employee_code' => 'T1', 'manager_id' => $this->manager->id]);
        $this->other->employee()->create(['employee_code' => 'T2']);
    }

    private function trip(array $fields = []): string
    {
        $id = $this->actingAs($this->staff)->postJson(self::API, $fields + self::TRIP)->assertCreated()->assertJsonPath('status', 'pending')->json('id');

        return self::API.'/'.$id;
    }

    private function approved(array $fields = []): string
    {
        $url = $this->trip($fields);
        $this->actingAs($this->manager)->patchJson("$url/review", ['status' => 'approved'])->assertOk();
        $this->actingAs($this->admin);

        return $url;
    }

    private function claim(array $fields = []): int
    {
        return Expense::create($fields + ['user_id' => $this->staff->id, 'category' => 'Food', 'amount' => '100.17', 'expense_date' => '2026-12-19', 'status' => 'approved'])->id;
    }

    public function test_advance_reimbursement_and_finality(): void
    {
        $url = $this->approved();
        $this->postJson("$url/advance", ['advance_paise' => 12001])->assertUnprocessable();
        $this->postJson("$url/advance", ['advance_paise' => 8000])->assertOk();
        $this->postJson("$url/advance", ['advance_paise' => 1])->assertConflict();
        $this->actingAs($this->staff)->postJson("$url/cancel")->assertConflict();
        $ids = [$this->claim(), $this->claim(['amount' => '0.09'])];
        $this->actingAs($this->admin)->postJson("$url/settle", ['expense_ids' => $ids])->assertOk()
            ->assertJson(['status' => 'settled', 'total_paise' => 10026, 'balance_paise' => 2026]);
        $this->getJson($url)->assertJsonCount(2, 'expenses');
        $this->postJson("$url/settle", ['expense_ids' => []])->assertConflict();
        $this->actingAs($this->staff)->getJson($url)->assertJsonMissingPath('expenses')->assertJsonPath('balance_paise', 2026);
        $this->getJson(self::API.'?status=settled')->assertJsonPath('total', 1);
    }

    public function test_claim_eligibility_atomic_reuse_and_refunds(): void
    {
        $url = $this->approved();
        $valid = $this->claim();
        foreach ([$this->claim(['status' => 'pending']), $this->claim(['user_id' => $this->other->id]), $this->claim(['expense_date' => '2026-12-17']), $valid, 99999] as $bad) {
            $this->postJson("$url/settle", ['expense_ids' => [$valid, $bad]])->assertUnprocessable();
        }
        $this->assertDatabaseCount('travel_expenses', 0);
        $this->postJson("$url/settle", ['expense_ids' => [$valid]])->assertOk();
        $second = $this->approved();
        $this->postJson("$second/advance", ['advance_paise' => 12000])->assertOk();
        $this->postJson("$second/settle", ['expense_ids' => [$this->claim(), $valid]])->assertConflict();
        $this->assertDatabaseCount('travel_expenses', 1);
        $this->postJson("$second/settle", ['expense_ids' => []])->assertOk()->assertJsonPath('balance_paise', -12000);
    }

    public function test_roles_company_visibility_and_custom_permissions(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $url = $this->trip();
        $this->patchJson("$url/review", ['status' => 'approved'])->assertForbidden();
        foreach ([$this->other, $this->external] as $actor) {
            $this->actingAs($actor)->getJson($url)->assertNotFound();
            $this->getJson(self::API)->assertJsonPath('total', 0);
            $this->patchJson("$url/review", ['status' => 'approved'])->assertNotFound();
        }
        $this->actingAs($this->manager)->postJson("$url/advance", ['advance_paise' => 1])->assertForbidden();
        $this->postJson("$url/settle", ['expense_ids' => []])->assertForbidden();
        $this->postJson("$url/cancel")->assertForbidden();
        $role = $this->actingAs($this->admin)->postJson('/api/v1/roles', ['name' => 'Travel viewer', 'permissions' => ['travel.read']])->assertCreated()->json('id');
        $this->putJson('/api/v1/employees/'.$this->staff->id.'/custom-role', ['custom_role_id' => $role])->assertOk();
        $this->actingAs($this->staff->refresh())->getJson($url)->assertOk();
        $this->postJson("$url/cancel")->assertForbidden();
        $id = $this->actingAs($this->admin)->postJson(self::API, self::TRIP)->assertCreated()->json('id');
        $this->patchJson(self::API."/$id/review", ['status' => 'approved'])->assertForbidden();
        $this->postJson(self::API."/$id/advance", ['advance_paise' => 1])->assertForbidden();
        $this->postJson(self::API."/$id/settle", ['expense_ids' => []])->assertForbidden();
    }

    public function test_dates_rejection_and_cancellation(): void
    {
        $this->actingAs($this->staff)->postJson(self::API, ['end_date' => '2026-12-17'] + self::TRIP)->assertUnprocessable();
        $url = $this->trip();
        $this->postJson("$url/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
        $this->actingAs($this->admin)->patchJson("$url/review", ['status' => 'approved'])->assertConflict();
        $url = $this->trip();
        $this->actingAs($this->admin)->patchJson("$url/review", ['status' => 'rejected'])->assertUnprocessable();
        $this->patchJson("$url/review", ['status' => 'rejected', 'review_note' => 'Budget'])->assertOk();
        $this->postJson("$url/advance", ['advance_paise' => 1])->assertConflict();
        $url = $this->approved(['end_date' => '2026-12-20']);
        $this->postJson("$url/settle",['expense_ids' => []])->assertConflict();
    }
}
