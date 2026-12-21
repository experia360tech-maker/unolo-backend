<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/payslips';

    private User $admin;

    private User $manager;

    private User $employee;

    private User $other;

    private User $external;

    private array $draft;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin' => 'admin', 'manager' => 'manager', 'employee' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $name => $role) {
            $this->$name = User::create(['name' => $name, 'email' => $name.'@example.test', 'password' => 'testpassword', 'role' => $role, 'is_active' => true]);
        }
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->external->save();
        $this->employee->employee()->create(['employee_code' => 'E1', 'manager_id' => $this->manager->id]);
        $this->draft = ['user_id' => $this->employee->id, 'month' => '2026-12', 'version' => 0, 'base_paise' => 3000000, 'overtime_minutes' => 90, 'hourly_rate_paise' => 20001, 'incentives_paise' => 50000, 'deductions_paise' => 100000];
    }

    public function test_pagination_preserves_filters(): void
    {
        $filters = ['month' => '2026-12', 'user_id' => (string) $this->employee->id];
        $url = $this->actingAs($this->admin)->getJson(self::API.'?'.http_build_query($filters))
            ->assertOk()->json('first_page_url');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertEquals($filters + ['page' => '1'], $query);
    }

    public function test_draft_revision_rounding_and_publication(): void
    {
        $this->actingAs($this->admin);
        $id = $this->putJson(self::API, $this->draft)->assertCreated()->assertJson([
            'version' => 1, 'overtime_paise' => 30002, 'gross_paise' => 3080002, 'net_paise' => 2980002, 'published_at' => null,
        ])->json('id');
        $url = self::API."/$id/publish";
        $this->putJson(self::API, $this->draft)->assertConflict();
        $this->draft['version'] = 1;
        $this->draft['overtime_minutes'] = 0;
        $this->putJson(self::API, $this->draft)->assertOk()->assertJson(['id' => $id, 'version' => 2, 'net_paise' => 2950000]);
        $this->postJson($url, ['version' => 1])->assertConflict();
        $this->postJson($url, ['version' => 2])->assertOk()->assertJson(['published_by' => $this->admin->id, 'version' => 3]);
        $this->postJson($url, ['version' => 3])->assertConflict();
        $this->draft['version'] = 3;
        $this->putJson(self::API, $this->draft)->assertConflict();
        $this->assertDatabaseCount('payslips', 1);
        $this->actingAs($this->employee)->getJson(self::API."/$id")->assertOk()->assertJsonPath('net_paise', 2950000);
        $this->getJson(self::API.'?month=2026-11')->assertJsonPath('total', 0);
        $this->getJson(self::API.'?month=2026-12')->assertJsonPath('total', 1);
    }

    public function test_visibility_and_permissions(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $id = $this->actingAs($this->admin)->putJson(self::API, $this->draft)->assertCreated()->json('id');
        $url = self::API."/$id";
        $this->actingAs($this->employee)->getJson($url)->assertNotFound();
        $this->getJson(self::API)->assertJsonPath('total', 0);
        foreach ([$this->manager, $this->employee] as $actor) {
            $this->actingAs($actor)->putJson(self::API, $this->draft)->assertForbidden();
            $this->postJson("$url/publish", ['version' => 1])->assertForbidden();
        }
        $this->actingAs($this->external)->putJson(self::API, $this->draft)->assertNotFound();
        $this->postJson("$url/publish", ['version' => 1])->assertNotFound();
        $this->actingAs($this->admin)->postJson("$url/publish", ['version' => 1])->assertOk();
        foreach ([$this->manager, $this->other, $this->external] as $actor) {
            $this->actingAs($actor)->getJson($url)->assertNotFound();
            $this->getJson(self::API.'?user_id='.$this->employee->id)->assertJsonPath('total', 0);
        }
    }

    public function test_invalid_pay_and_missing_records(): void
    {
        $this->actingAs($this->admin);
        foreach (['month' => '2026-13', 'base_paise' => -1, 'hourly_rate_paise' => 0, 'deductions_paise' => 4000000, 'incentives_paise' => 1.5] as $key => $value) {
            $this->putJson(self::API, [$key => $value] + $this->draft)->assertUnprocessable()->assertJsonValidationErrors($key);
        }
        $this->putJson(self::API, ['user_id' => 99999] + $this->draft)->assertNotFound();
        $this->getJson(self::API.'/99999')->assertNotFound();
        $this->assertDatabaseCount('payslips',0);
    }
}
