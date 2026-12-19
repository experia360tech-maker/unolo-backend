<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CompanyRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/companies/register';

    private function registration(string $name = 'West'): array
    {
        return [
            'company_name' => $name,
            'admin_name' => 'First Admin',
            'email' => strtolower($name).'@example.test',
            'password' => 'test-only-password',
            'password_confirmation' => 'test-only-password',
        ];
    }

    public function test_registration_creates_a_separate_admin_and_uses_existing_login(): void
    {
        $input = $this->registration();
        $response = $this->postJson(self::URL, $input)->assertCreated()
            ->assertJsonPath('company.name', 'West')->assertJsonPath('admin.role', 'admin')
            ->assertJsonMissingPath('admin.password')->assertJsonMissingPath('token');
        $id = $response->json('company.id');
        $this->assertNotEquals(DB::table('companies')->min('id'), $id);
        $user = User::findOrFail($response->json('admin.id'));
        $this->assertSame($id, $user->company_id);
        $this->assertTrue(Hash::check($input['password'], $user->password));
        $this->getJson('/api/v1/company')->assertUnauthorized();
        $token = $this->postJson('/api/v1/login', $input)->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/v1/company')->assertOk()->assertJsonPath('id', $id);
        $this->getJson('/api/v1/employees')->assertJsonPath('total', 1);
        $this->postJson('/api/v1/employees', [
            'name' => 'Second admin', 'email' => 'second@example.test', 'password' => 'test-only-password',
            'employee_code' => 'WA2', 'role' => 'admin', 'company_id' => 1,
        ])->assertCreated()->assertJsonPath('company_id', $id);
    }

    public function test_companies_cannot_read_or_change_each_others_records(): void
    {
        $west = $this->postJson(self::URL, $this->registration())->assertCreated()->json('admin.id');
        $east = $this->postJson(self::URL, $this->registration('East'))->assertCreated()->json('admin.id');
        $this->actingAs(User::findOrFail($west));
        $team = $this->postJson('/api/v1/teams', ['name' => 'Sales'])->assertCreated()->json('id');
        $lead = $this->postJson('/api/v1/leads', ['name' => 'West prospect'])->assertCreated()->json('id');
        $this->postJson('/api/v1/inventory/warehouses', ['name' => 'West depot'])->assertCreated();
        $this->actingAs(User::findOrFail($east));
        $this->getJson('/api/v1/employees')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $east);
        $this->getJson("/api/v1/employees/$west")->assertNotFound();
        $this->patchJson("/api/v1/employees/$west", ['name' => 'Changed'])->assertNotFound();
        $this->getJson('/api/v1/teams')->assertJsonPath('total', 0);
        $this->patchJson("/api/v1/teams/$team", ['name' => 'Changed'])->assertNotFound();
        $this->postJson('/api/v1/teams', ['name' => 'Sales'])->assertCreated();
        $this->getJson("/api/v1/leads/$lead")->assertNotFound();
        $this->getJson('/api/v1/inventory/warehouses')->assertJsonPath('total', 0);
        $this->getJson("/api/v1/dashboard?user_id=$west")->assertNotFound();
        $this->patchJson('/api/v1/company', ['name' => 'New East'])->assertOk();
        $this->actingAs(User::findOrFail($west))->getJson('/api/v1/company')->assertJsonPath('name', 'West');
    }

    public function test_invalid_and_duplicate_registrations_do_not_add_companies(): void
    {
        $this->postJson(self::URL, ['role' => 'admin', 'company_id' => 1, 'password_confirmation' => 'wrong'] + $this->registration())
            ->assertUnprocessable()->assertJsonValidationErrors(['company_id', 'role', 'password']);
        $this->postJson(self::URL, $this->registration())->assertCreated();
        $this->postJson(self::URL, ['company_name' => 'Other'] + $this->registration())
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('companies', 2);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_admin_insert_failure_rolls_back_company(): void
    {
        DB::statement("CREATE TRIGGER reject_admin BEFORE INSERT ON users BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $this->postJson(self::URL, $this->registration())->assertServerError();
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_limit_includes_invalid_attempts_and_expires(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::URL, [])->assertUnprocessable();
        }
        $this->postJson(self::URL, $this->registration())->assertStatus(429)->assertHeader('Retry-After');
        $this->travel(61)->seconds();
        $this->postJson(self::URL, $this->registration())->assertCreated();
    }
}
