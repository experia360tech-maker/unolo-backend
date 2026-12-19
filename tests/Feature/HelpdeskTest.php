<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HelpdeskTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/helpdesk/tickets';

    private const INPUT = ['subject' => 'Device setup', 'description' => 'Need help signing in'];

    private User $admin;

    private User $manager;

    private User $staff;

    private User $other;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin' => 'admin', 'manager' => 'manager', 'staff' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $name => $role) {
            $this->$name = User::create(['name' => $name, 'email' => $name.'@example.test', 'password' => 'testpassword', 'role' => $role, 'is_active' => true]);
        }
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->external->save();
        $this->staff->employee()->create(['employee_code' => 'E1', 'manager_id' => $this->manager->id]);
        $this->other->employee()->create(['employee_code' => 'E2']);
    }

    private function ticket(): string
    {
        $id = $this->actingAs($this->staff)->postJson(self::API, self::INPUT)->assertCreated()
            ->assertJson(['priority' => 'normal', 'status' => 'open', 'requester_id' => $this->staff->id])->json('id');

        return self::API.'/'.$id;
    }

    public function test_history_and_resolution_cycle(): void
    {
        $url = $this->ticket();
        $this->actingAs($this->admin)->getJson(self::API.'?unassigned=1')->assertJsonPath('total', 1);
        $this->patchJson($url, ['assignee_id' => $this->manager->id, 'priority' => 'high'])->assertOk();
        $this->actingAs($this->manager)->getJson(self::API.'?priority=high&assignee_id='.$this->manager->id)->assertJsonPath('total', 1);
        $this->patchJson("$url/status", ['action' => 'start'])->assertJsonPath('status', 'in_progress');
        $this->postJson("$url/comments", ['note' => 'Private comment'])->assertOk();
        $this->patchJson("$url/status", ['action' => 'resolve'])->assertUnprocessable();
        $this->patchJson("$url/status", ['action' => 'resolve', 'note' => 'Fixed'])->assertJsonPath('status', 'resolved');
        $this->patchJson("$url/status", ['action' => 'close'])->assertForbidden();
        $this->actingAs($this->staff)->patchJson("$url/status", ['action' => 'reopen', 'note' => 'Still failing'])->assertJsonPath('resolved_at', null);
        $this->actingAs($this->admin)->patchJson("$url/status", ['action' => 'resolve', 'note' => 'Retested'])->assertOk();
        $this->actingAs($this->staff)->patchJson("$url/status", ['action' => 'close'])->assertJsonPath('status', 'closed');
        $this->postJson("$url/comments", ['note' => 'Late'])->assertConflict();
        $this->getJson($url)->assertJsonPath('history.total', 8)->assertJsonPath('history.data.1.note', 'Retested');
        $this->assertDatabaseHas('audit_logs', ['resource' => 'helpdesk', 'result_status' => 'closed']);
        $this->assertStringNotContainsString('Private comment', DB::table('audit_logs')->get()->toJson());
    }

    public function test_private_visibility_company_and_reassignment(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $url = $this->ticket();
        foreach ([$this->other, $this->external, $this->manager] as $actor) {
            $this->actingAs($actor)->getJson(self::API)->assertJsonPath('total', 0);
            $this->getJson($url)->assertNotFound();
            $this->postJson("$url/comments", ['note' => 'No'])->assertNotFound();
        }
        $this->actingAs($this->admin)->patchJson($url, ['assignee_id' => $this->external->id])->assertNotFound();
        $this->patchJson($url, ['assignee_id' => $this->other->id])->assertOk();
        $this->actingAs($this->other)->patchJson("$url/status", ['action' => 'start'])->assertOk();
        $this->actingAs($this->admin)->patchJson($url, ['assignee_id' => $this->manager->id])->assertJsonPath('status', 'open');
        $this->actingAs($this->other)->getJson($url)->assertNotFound();
        $this->actingAs($this->manager)->getJson($url)->assertOk();
        $this->patchJson($url, ['priority' => 'urgent'])->assertForbidden();
        $this->actingAs($this->admin)->patchJson($url, ['assignee_id' => null])->assertJsonPath('assignee_id', null);
    }

    public function test_validation_and_custom_roles(): void
    {
        $url = $this->ticket();
        $this->postJson(self::API, ['priority' => 'urgent'] + self::INPUT)->assertUnprocessable();
        $this->patchJson("$url/status", ['action' => 'close'])->assertConflict();
        $this->patchJson("$url/status", ['action' => 'resolve', 'note' => 'No'])->assertForbidden();
        $this->getJson(self::API.'/99999')->assertNotFound();
        $this->actingAs($this->admin)->patchJson($url, ['priority' => 'invalid'])->assertUnprocessable();
        $this->other->update(['is_active' => false]);
        $this->patchJson($url, ['assignee_id' => $this->other->id])->assertNotFound();
        $role = $this->postJson('/api/v1/roles', ['name' => 'Viewer', 'permissions' => ['helpdesk.read']])->assertCreated()->json('id');
        $this->putJson('/api/v1/employees/'.$this->staff->id.'/custom-role', ['custom_role_id' => $role])->assertOk();
        $this->patchJson($url, ['assignee_id' => $this->staff->id])->assertUnprocessable();
        $this->actingAs($this->staff->refresh())->getJson($url)->assertOk();
        $this->postJson("$url/comments",['note' => 'Blocked'])->assertForbidden();
    }
}
