<?php

namespace Tests\Feature;

use App\Models\LocationPing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/expenses';

    private const CLAIM = ['category' => 'Food', 'amount' => '100.10', 'expense_date' => '2026-12-16'];

    private User $admin;

    private User $manager;

    private User $staff;

    private User $other;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 16)->setTime(9, 0));
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $key => $role) {
            $this->$key = User::create(['name' => $key, 'role' => $role, 'email' => $key.'@example.test', 'password' => 'testpass', 'is_active' => true]);
        }
        $this->staff->employee()->create(['employee_code' => 'S', 'manager_id' => $this->manager->id]);
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'South']);
        $this->external->save();
    }

    private function policy(array $fields)
    {
        return $this->actingAs($this->admin)->postJson(self::API.'/policies', $fields)->assertCreated()->json('id');
    }

    public function test_legacy_and_team_visibility(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $id = $this->actingAs($this->staff)->postJson(self::API, self::CLAIM)->assertCreated()->assertJsonPath('stage', 'single')->json('id');
        $path = self::API."/$id";
        $this->patchJson($path.'/review', ['status' => 'approved'])->assertForbidden();
        foreach ([$this->other, $this->external] as $actor) {
            $this->actingAs($actor)->getJson($path)->assertNotFound();
            $this->getJson(self::API.'?scope=team')->assertJsonCount(0, 'data');
            $this->getJson(self::API.'/report?scope=team')->assertJsonCount(0, 'data');
            $this->patchJson($path.'/review', ['status' => 'approved'])->assertNotFound();
        }
        $this->actingAs($this->manager)->getJson(self::API.'?scope=team&status=pending')->assertJsonCount(1, 'data');
        $this->patchJson($path.'/review', ['status' => 'approved'])->assertJsonPath('status', 'approved');
        $this->patchJson($path.'/review', ['status' => 'approved'])->assertConflict();
    }

    public function test_policy_limits_and_release_on_rejection(): void
    {
        $id = $this->policy(['category' => 'food', 'daily_limit' => '200.19', 'claim_limit' => '120.00']);
        $path = self::API."/policies/$id";
        $this->actingAs($this->external)->patchJson($path, ['active' => false])->assertNotFound();
        $this->actingAs($this->staff)->postJson(self::API.'/policies', [])->assertForbidden();
        foreach ([['category' => 'fuel'], ['amount' => 150], ['amount' => '1.999'], ['expense_date' => '2026-12-17'], ['distance_km' => 10]] as $invalid) {
            $this->postJson(self::API, $invalid + self::CLAIM)->assertUnprocessable();
        }
        $claim = $this->postJson(self::API, self::CLAIM)->assertCreated()->json('id');
        $this->postJson(self::API, self::CLAIM)->assertConflict();
        $this->postJson(self::API, ['amount' => '100.09'] + self::CLAIM)->assertCreated();
        $this->actingAs($this->manager)->patchJson(self::API."/$claim/review", ['status' => 'rejected'])->assertUnprocessable();
        $this->patchJson(self::API."/$claim/review", ['status' => 'rejected', 'review_note' => 'Duplicate'])->assertOk();
        $this->actingAs($this->staff)->postJson(self::API, self::CLAIM)->assertCreated();
        $this->actingAs($this->admin)->patchJson($path, ['active' => false])->assertOk();
        $this->actingAs($this->staff)->postJson(self::API, self::CLAIM)->assertUnprocessable();
    }

    public function test_conveyance_rates_and_gps_day_boundary(): void
    {
        $policy = $this->policy(['category' => 'Travel', 'vehicle_rates' => ['bike' => '5.50']]);
        $data = ['category' => 'travel', 'expense_date' => '2026-12-16', 'vehicle' => 'bike', 'distance_km' => '10.125'];
        $this->actingAs($this->staff)->postJson(self::API, $data + ['amount' => 10])->assertUnprocessable();
        $this->postJson(self::API, ['vehicle' => 'car'] + $data)->assertUnprocessable();
        $id = $this->postJson(self::API, $data)->assertCreated()->assertJsonPath('amount', '55.69')->json('id');
        $this->actingAs($this->admin)->patchJson(self::API."/policies/$policy", ['vehicle_rates' => ['bike' => 6]])->assertOk();
        $this->actingAs($this->staff)->getJson(self::API."/$id")->assertJsonPath('rate_per_km', '5.50');
        unset($data['distance_km']);
        $data['distance_source'] = 'gps';
        $this->postJson(self::API, $data)->assertUnprocessable();
        foreach (['18:29:59', '18:30:00'] as $time) {
            LocationPing::create(['user_id' => $this->staff->id, 'latitude' => 0, 'longitude' => 0, 'step_m' => 1250, 'recorded_at' => "2026-12-15 $time"]);
        }
        $this->postJson(self::API, $data)->assertCreated()->assertJsonPath('distance_km', '1.250')->assertJsonPath('amount', '7.50');
        $this->postJson(self::API, $data)->assertConflict();
        $this->getJson(self::API.'/report?from=2026-12-16&to=2026-12-16')->assertJsonPath('data.0.total', '63.19')->assertJsonPath('data.0.distance_km', '11.375');
    }

    public function test_private_receipts_and_two_step_review(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->policy(['category' => 'food', 'two_step' => true, 'require_receipt' => true]);
        $this->actingAs($this->staff)->postJson(self::API, self::CLAIM)->assertJsonValidationErrors('receipt');
        $file = UploadedFile::fake()->createWithContent('bill.pdf', "%PDF-1.4\n%%EOF");
        $id = $this->postJson(self::API, self::CLAIM + ['receipt' => $file])->assertCreated()->assertJsonMissingPath('receipt_path')->assertJsonPath('has_receipt', true)->json('id');
        $this->assertCount(0, Storage::disk('public')->allFiles());
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $path = self::API."/$id";
        $this->actingAs($this->other)->getJson($path.'/receipt')->assertNotFound();
        $this->actingAs($this->manager)->get($path.'/receipt')->assertOk();
        $approve = ['status' => 'approved'];
        $this->actingAs($this->admin)->patchJson($path.'/review', $approve)->assertForbidden();
        $this->actingAs($this->manager)->patchJson($path.'/review', $approve)->assertJsonPath('stage', 'admin')->assertJsonPath('status', 'pending');
        $this->patchJson($path.'/review', $approve)->assertForbidden();
        $this->actingAs($this->admin)->patchJson($path.'/review',$approve)->assertJsonPath('status','approved')->assertJsonCount(3,'actions');
        $this->getJson('/api/v1/dashboard?date=2026-12-16')->assertJsonPath('daily.expense_approved',100.1);
    }
}
