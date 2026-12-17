<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function row($id)
    {
        return ['name' => 'Test '.$id, 'email' => "$id@example.test", 'password' => 'test-password', 'employee_code' => $id];
    }

    private function admin()
    {
        return User::create($this->row('admin') + ['role' => 'admin', 'is_active' => true]);
    }

    public function test_scope_and_permissions(): void
    {
        $this->getJson('/api/v1/employees')->assertUnauthorized();
        $admin = $this->admin();
        $this->actingAs($admin);
        $manager = $this->postJson('/api/v1/employees', $this->row('m') + ['role' => 'manager'])->assertCreated()->json('id');
        $id = $this->postJson('/api/v1/employees', $this->row('e') + ['manager_id' => $manager])->assertCreated()->json('id');
        $this->postJson('/api/v1/employees', $this->row('other'))->assertCreated();
        $this->patchJson("/api/v1/employees/$manager", ['manager_id' => $manager])->assertUnprocessable();
        $this->patchJson("/api/v1/employees/$manager", ['status' => 'inactive'])->assertUnprocessable();
        $this->actingAs(User::find($manager))->getJson('/api/v1/employees')->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/employees/$id")->assertOk();
        $this->actingAs(User::find($id))->getJson('/api/v1/employees')->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/employees/$manager")->assertNotFound();
        $this->postJson('/api/v1/employees', [])->assertForbidden();
        $this->get('/employees')->assertForbidden();
    }

    public function test_company_and_teams(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->patchJson('/api/v1/company', ['name' => 'North'])->assertOk();
        $team = $this->postJson('/api/v1/teams', ['name' => 'Field'])->assertCreated()->json('id');
        $this->patchJson("/api/v1/teams/$team", ['name' => 'Sales'])->assertOk();
        $id = $this->postJson('/api/v1/employees', $this->row('a') + ['team_id' => $team])->assertCreated()->json('id');
        $this->assertDatabaseHas('employees', ['user_id' => $id, 'team_id' => $team]);
        $this->patchJson("/api/v1/employees/$id", ['team_id' => null])->assertOk();
        $this->assertDatabaseHas('employees', ['user_id' => $id, 'team_id' => null]);
        $this->patchJson("/api/v1/employees/$id", ['team_id' => $team])->assertOk();
        $this->assertDatabaseHas('employees', ['user_id' => $id, 'team_id' => $team]);
        $other = User::create($this->row('external') + ['role' => 'admin', 'is_active' => true]);
        $other->company_id = DB::table('companies')->insertGetId(['name' => 'South']);
        $other->save();
        $this->actingAs($other)->getJson("/api/v1/employees/$id")->assertNotFound();
        $this->postJson('/api/v1/employees', $this->row('b') + ['team_id' => $team, 'manager_id' => $admin->id])->assertJsonValidationErrors(['team_id', 'manager_id']);
        $this->deleteJson("/api/v1/teams/$team")->assertNotFound();
        $this->actingAs($admin)->deleteJson("/api/v1/teams/$team")->assertNoContent();
        $this->assertDatabaseHas('employees', ['user_id' => $id, 'team_id' => null]);
    }

    public function test_atomic_import_and_activation(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/v1/employees/import', ['employees' => [$this->row('x'), ['employee_code' => 'x'] + $this->row('y')]])->assertJsonValidationErrors('employees.1.employee_code');
        $this->assertDatabaseMissing('users', ['email' => 'x@example.test']);
        $id = $this->postJson('/api/v1/employees/import', ['employees' => [$this->row('x'), $this->row('y')]])->assertCreated()->json('ids.0');
        User::find($id)->createToken('test');
        $this->patchJson("/api/v1/employees/$id", ['status' => 'inactive'])->assertOk()->assertJsonPath('is_active', false);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/v1/login', $this->row('x'))->assertUnprocessable();
        $this->patchJson("/api/v1/employees/$id", ['status' => 'active'])->assertOk()->assertJsonPath('employee.status','active');
    }
}
