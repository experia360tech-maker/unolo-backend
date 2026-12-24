<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employees';

    private const IMPORT = self::API.'/import';

    private const VALIDATE = self::IMPORT.'/validate';

    private function row(string $name): array
    {
        return ['name' => $name, 'email' => "$name@example.test", 'password' => 'test-password'];
    }

    private function admin(string $name = 'owner'): User
    {
        $user = User::create($this->row($name) + ['role' => 'admin', 'is_active' => true]);
        if ($name !== 'owner') {
            $user->company_id = DB::table('companies')->insertGetId(['name' => $name]);
            $user->save();
        }

        return $user;
    }

    public function test_independent_company_sequences_manual_codes_and_retirement(): void
    {
        $admin = $this->admin();
        $other = $this->admin('external');
        $id = $this->actingAs($admin)->postJson(self::API, $this->row('first'))->assertCreated()
            ->assertJsonPath('employee.employee_code', 'EMP-0001')->json('id');
        $this->postJson(self::API, $this->row('clash') + ['employee_code' => 'emp-0001'])->assertJsonValidationErrors('employee_code');
        $this->actingAs($other)->postJson(self::API, $this->row('second'))->assertCreated()->assertJsonPath('employee.employee_code', 'EMP-0001');
        $this->postJson(self::API, $this->row('first'))->assertJsonValidationErrors('email');
        $this->actingAs($admin)->patchJson(self::API."/$id", ['phone' => '123'])->assertJsonPath('employee.employee_code', 'EMP-0001');
        $this->patchJson(self::API."/$id", ['employee_code' => 'LOCAL'])->assertJsonPath('employee.employee_code', 'LOCAL');
        $this->delete("/employees/$id")->assertRedirect();
        foreach (['LOCAL', 'EMP-0001'] as $code) {
            $this->postJson(self::API, $this->row('new') + ['employee_code' => $code])->assertJsonValidationErrors('employee_code');
        }
        $this->postJson(self::API, $this->row('new') + ['employee_code' => null])->assertCreated()->assertJsonPath('employee.employee_code', 'EMP-0002');
        $this->actingAs($other)->postJson(self::API, $this->row('third') + ['employee_code' => 'LOCAL'])->assertCreated();
    }

    public function test_preview_returns_all_errors_without_writes_and_final_import_rechecks(): void
    {
        $admin = $this->admin();
        $external = $this->admin('external');
        $team = DB::table('teams')->insertGetId(['company_id' => $external->company_id, 'name' => 'Field']);
        $rows = [$this->row('one') + ['employee_code' => 'Manual'],
            $this->row('owner'), ['role' => 'unknown', 'email' => 'bad', 'password' => 'short', 'team_id' => $team, 'manager_id' => $external->id],
            ['email' => 'ONE@example.test', 'employee_code' => 'manual'] + $this->row('another'), [], 'invalid'];
        $result = $this->actingAs($admin)->postJson(self::VALIDATE, ['employees' => $rows])->assertOk()
            ->assertJsonPath('total', 6)->assertJsonPath('invalid', 5)->assertJsonPath('valid', 1)
            ->assertJsonFragment(['row' => 2, 'field' => 'email', 'message' => 'Email already exists.'])
            ->assertJsonFragment(['row' => 3, 'field' => 'role', 'message' => 'Invalid employee role.'])
            ->assertDontSee('test-password')->json('errors');
        $this->assertEqualsCanonicalizing(['role', 'name', 'email', 'password', 'team_id', 'manager_id'],
            collect($result)->where('row', 3)->pluck('field')->all());
        $this->assertEqualsCanonicalizing(['email', 'employee_code'], collect($result)->where('row', 4)->pluck('field')->all());
        $this->assertDatabaseCount('employee_codes', 0);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('audit_logs', 0);
        $batch = ['employees' => [$this->row('new'), $this->row('changed')]];
        $this->postJson(self::VALIDATE, $batch)->assertExactJson(['total' => 2, 'valid' => 2, 'invalid' => 0, 'errors' => []]);
        $this->postJson(self::API, $this->row('changed'))->assertJsonPath('employee.employee_code', 'EMP-0001');
        $this->postJson(self::IMPORT, $batch)->assertJsonValidationErrors('employees.1.email');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
        $this->assertDatabaseCount('employee_codes', 1);
    }

    public function test_mixed_batch_names_and_profile_visibility(): void
    {
        $owner = $this->admin();
        $team = $this->actingAs($owner)->postJson('/api/v1/teams', ['name' => 'Field'])->assertCreated()->json('id');
        $batch = ['employees' => [
            $this->row('one') + ['team_id' => $team, 'manager_id' => $owner->id, 'phone' => '123', 'joining_date' => '2026-12-24', 'department' => 'Sales', 'designation' => 'Rep'],
            $this->row('two') + ['employee_code' => 'EMP-0001', 'role' => 'manager'],
            $this->row('three'),
        ]];
        $response = $this->postJson(self::IMPORT, $batch)->assertCreated()->assertJsonPath('message', 'Employees imported successfully.')
            ->assertJsonPath('total', 3)->assertJsonPath('imported', 3)->assertJsonCount(3, 'ids')
            ->assertJsonPath('employees.0.employee_code', 'EMP-0002')->assertJsonPath('employees.1.employee_code', 'EMP-0001')
            ->assertJsonPath('employees.2.employee_code', 'EMP-0003')->assertDontSee('test-password')->json();
        $this->assertSame($response['ids'], array_column($response['employees'], 'id'));
        $id = $response['ids'][0];
        $detail = $this->getJson(self::API."/$id")->assertOk()->assertJson([
            'name' => 'one', 'email' => 'one@example.test', 'is_active' => true, 'role' => 'employee',
            'employee' => ['employee_code' => 'EMP-0002', 'team_name' => 'Field', 'manager_name' => 'owner',
                'phone' => '123', 'department' => 'Sales', 'designation' => 'Rep', 'status' => 'active'],
        ])->json();
        $this->assertStringStartsWith('2026-12-24', $detail['employee']['joining_date']);
        $this->getJson(self::API.'?team_id='.$team)->assertJsonPath('data.0.employee', $detail['employee']);
        $this->actingAs($this->admin('external'))->getJson(self::API."/$id")->assertNotFound();
    }

    public function test_preview_permissions_limits_and_web_creation(): void
    {
        $this->postJson(self::VALIDATE, [])->assertUnauthorized();
        $admin = $this->admin();
        $this->actingAs($admin)->get('/employees/create')->assertOk()->assertSee('Generate automatically');
        $this->post('/employees', $this->row('web') + ['employee_code' => '', 'role' => 'admin'])->assertRedirect('/employees');
        $user = User::where('email', 'web@example.test')->firstOrFail();
        $this->assertSame('employee', $user->role);
        $this->assertSame('EMP-0001', $user->employee->employee_code);
        $this->put("/employees/$user->id", ['name' => 'Edited', 'email' => $user->email, 'employee_code' => ''])->assertRedirect('/employees');
        $this->assertSame('EMP-0001', $user->refresh()->employee->employee_code);
        $this->postJson(self::API, $this->row('api'))->assertJsonPath('employee.employee_code', 'EMP-0002');
        $rows = array_map(fn ($n) => $this->row("person$n"), range(1, 100));
        $this->postJson(self::VALIDATE, ['employees' => $rows])->assertJsonPath('valid', 100);
        foreach ([self::VALIDATE, self::IMPORT] as $path) {
            $this->actingAs($admin)->postJson($path, ['employees' => [...$rows, $this->row('extra')]])->assertUnprocessable();
            $this->actingAs($user)->postJson($path, ['employees' => $rows])->assertForbidden();
        }
    }

    public function test_late_failure_rolls_back_profiles_users_and_reservations(): void
    {
        $this->actingAs($this->admin());
        DB::statement("CREATE TRIGGER reject_second BEFORE INSERT ON employees WHEN NEW.employee_code = 'EMP-0002' BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $this->postJson(self::IMPORT, ['employees' => [$this->row('one'), $this->row('two')]])->assertServerError();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('employees', 0);
        $this->assertDatabaseCount('employee_codes', 0);
        $this->postJson(self::API, $this->row('retry'))->assertJsonPath('employee.employee_code', 'EMP-0001');
    }
}
