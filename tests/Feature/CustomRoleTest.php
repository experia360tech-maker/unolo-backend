<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FirebasePush;
use App\Services\PushAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomRoleTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/';

    private array $users = [];

    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $name => $role) {
            $user = User::create(['name' => $name, 'email' => $name.'@example.test', 'password' => 'testpassword', 'role' => $role, 'is_active' => true]);
            $this->users[$name] = $user;
            $this->tokens[$name] = $user->createToken('test')->plainTextToken;
        }
        $this->users['external']->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->users['external']->save();
        $this->users['staff']->employee()->create(['employee_code' => 'E1', 'manager_id' => $this->users['manager']->id]);
    }

    private function loginAs(string $name): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokens[$name]);
    }

    private function assign(string $name, ?int $id)
    {
        return $this->putJson(self::API.'employees/'.$this->users[$name]->id.'/custom-role', ['custom_role_id' => $id]);
    }

    private function createRole(array $permissions): int
    {
        $this->loginAs('admin');

        return $this->postJson(self::API.'roles', compact('permissions') + ['name' => 'Field'])->assertCreated()->json('id');
    }

    public function test_live_permissions_and_restoring_defaults(): void
    {
        $this->getJson(self::API.'roles')->assertUnauthorized();
        $id = $this->createRole(['leads.read']);
        $this->assign('staff', $id)->assertOk();
        $url = self::API."roles/$id";
        $this->deleteJson($url)->assertConflict();
        $this->loginAs('staff');
        $this->getJson(self::API.'me/permissions')->assertJsonPath('custom_role.id', $id);
        $this->getJson(self::API.'leads')->assertOk();
        $this->postJson(self::API.'leads', ['name' => 'Shop'])->assertForbidden();
        $this->getJson(self::API.'tasks')->assertForbidden();
        $this->getJson(self::API.'dashboard')->assertForbidden();
        $this->loginAs('admin');
        $this->putJson($url, ['name' => 'Field', 'permissions' => ['leads.write', 'inventory.write', 'directory.write']])->assertOk();
        $this->loginAs('staff');
        $lead = $this->postJson(self::API.'leads', ['name' => 'Shop'])->assertCreated()->json('id');
        $this->getJson(self::API.'leads')->assertOk();
        $this->postJson(self::API."leads/$lead/convert")->assertForbidden();
        $this->getJson(self::API.'inventory/stock')->assertForbidden();
        $this->postJson(self::API.'employees', [])->assertForbidden();
        $this->loginAs('admin');
        $this->assign('staff', null)->assertOk();
        $this->deleteJson($url)->assertNoContent();
        $this->loginAs('staff');
        $this->getJson(self::API.'me/permissions')->assertJsonPath('custom_role', null);
        $this->getJson(self::API.'tasks')->assertOk();
    }

    public function test_company_boundaries_and_team_visibility(): void
    {
        $id = $this->createRole(['directory.write']);
        $this->assign('manager', $id)->assertOk();
        $this->assign('admin', $id)->assertUnprocessable();
        $this->assign('external', $id)->assertNotFound();
        $this->loginAs('manager');
        $this->getJson(self::API.'employees')->assertJsonPath('total', 2);
        $this->getJson(self::API.'employees/'.$this->users['other']->id)->assertNotFound();
        $this->getJson(self::API.'roles')->assertForbidden();
        $this->assign('staff', $id)->assertForbidden();
        $this->loginAs('external');
        $this->getJson(self::API.'roles')->assertJsonPath('roles.total', 0);
        $this->putJson(self::API."roles/$id", ['name' => 'Changed', 'permissions' => []])->assertNotFound();
        $this->deleteJson(self::API."roles/$id")->assertNotFound();
        $this->assign('external', $id)->assertNotFound();
        $this->postJson(self::API.'roles', ['name' => 'Field', 'permissions' => []])->assertCreated();
    }

    public function test_validation_and_empty_role(): void
    {
        $id = $this->createRole([]);
        foreach ([['bad.read'], ['tasks.read', 'tasks.read'], ['admin.write']] as $permissions) {
            $this->postJson(self::API.'roles', ['name' => 'Other', 'permissions' => $permissions])->assertUnprocessable();
        }
        $this->postJson(self::API.'roles', ['name' => 'Field', 'permissions' => []])->assertUnprocessable();
        $this->assign('staff', 99999)->assertNotFound();
        $this->assign('staff', $id)->assertOk();
        $this->loginAs('staff');
        $this->getJson(self::API.'me')->assertOk();
        $this->getJson(self::API.'me/permissions')->assertJsonPath('custom_role.permissions', []);
        $this->getJson(self::API.'employees')->assertForbidden();
        $this->postJson(self::API.'logout')->assertOk();
    }

    public function test_pending_alert_rechecks_module_at_delivery(): void
    {
        $this->loginAs('staff');
        $this->putJson(self::API.'push/device', ['token' => str_repeat('a', 32)])->assertNoContent();
        PushAlerts::queue($this->users['staff']->id, 'task.assigned', 1);
        $this->assertDatabaseCount('push_deliveries', 1);
        $id = $this->createRole(['push.write']);
        $this->assign('staff', $id)->assertOk();
        config(['push.credentials' => 'test']);
        $mock = $this->mock(FirebasePush::class);
        $mock->shouldReceive('authenticate')->once()->andReturn([]);
        $mock->shouldNotReceive('send');
        $this->artisan('push:send')->assertExitCode(0);
        $this->assertDatabaseCount('push_deliveries',0);
    }
}
