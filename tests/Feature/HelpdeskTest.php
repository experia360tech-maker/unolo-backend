<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HelpdeskTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/helpdesk/tickets';

    private const INPUT = ['subject' => 'Device setup', 'description' => 'Need help signing in'];

    private const COUNTS = '/api/v1/helpdesk/unread-count';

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


    private function counts(User $user, int $tickets, int $messages): void
    {
        $this->actingAs($user)->getJson(self::COUNTS)->assertOk()
            ->assertExactJson(['unread_tickets' => $tickets, 'unread_messages' => $messages]);
    }

    public function test_inbox_visibility_assignment_and_message_previews(): void
    {
        $url = $this->ticket();
        $this->counts($this->staff, 0, 0);
        $this->counts($this->manager, 0, 0);
        $this->counts($this->external, 0, 0);
        $this->counts($this->admin, 1, 1);
        $opening = $this->getJson(self::API)->assertJsonPath('data.0.last_message', self::INPUT['description'])
            ->assertJsonPath('data.0.last_sender_role', 'employee')->assertJsonPath('data.0.unread_count', 1)
            ->assertJsonPath('data.0.has_unread', true)->assertJsonPath('data.0.last_read_event_id', null)
            ->json('data.0.last_event_id');
        $this->postJson("$url/comments", ['note' => 'Before assignment'])->assertOk();
        $this->patchJson($url, ['assignee_id' => $this->manager->id])->assertOk();
        $this->patchJson($url, ['priority' => 'urgent'])->assertOk();
        $this->counts($this->manager, 1, 1);
        $this->postJson("$url/comments", ['note' => 'Checking'])->assertOk();
        $this->counts($this->manager, 1, 1);
        $this->counts($this->staff, 1, 2);
        $this->counts($this->admin, 1, 2);
        $detail = $this->getJson($url)->assertJsonPath('history.total', 5)->assertJsonPath('unread_count', 2)
            ->assertJsonPath('ticket.unread_count', 2)->assertJsonPath('last_read_event_id', null)
            ->assertJsonPath('history.data.0.sender_id', $this->manager->id)
            ->assertJsonPath('history.data.0.sender_name', 'manager')->assertJsonPath('history.data.0.sender_role', 'manager')
            ->assertJsonPath('history.data.0.actor_id', $this->manager->id)->json();
        $last = $detail['history']['data'][0];
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $last['created_at']);
        $this->getJson(self::API.'?priority=urgent')->assertJsonPath('data.0.last_message', 'Checking')
            ->assertJsonPath('data.0.last_message_at', $last['created_at'])->assertJsonPath('data.0.last_event_id', $last['id'])
            ->assertJsonPath('data.0.last_sender_id', $this->manager->id)->assertJsonPath('data.0.last_sender_role', 'manager');
        $this->postJson("$url/read", ['last_read_event_id' => $opening])->assertExactJson(['message' => 'Ticket marked as read.', 'unread_count' => 1]);
        $this->patchJson($url, ['assignee_id' => $this->other->id])->assertOk();
        $this->counts($this->manager, 0, 0);
        $this->postJson("$url/read", ['last_read_event_id' => $last['id']])->assertNotFound();
        $this->counts($this->other, 1, 1);
    }

    public function test_read_marker_is_independent_monotonic_and_scoped_to_ticket(): void
    {
        $url = $this->ticket();
        $first = $this->getJson($url)->json('ticket.last_event_id');
        $this->postJson("$url/comments", ['note' => 'More'])->assertOk();
        $latest = $this->getJson($url)->json('history.data.0.id');
        $other = $this->ticket();
        $foreign = $this->getJson($other)->json('ticket.last_event_id');
        $this->counts($this->admin, 2, 3);
        foreach ([null, 0, -1, 'abc', $foreign, 99999] as $value) {
            $this->postJson("$url/read", ['last_read_event_id' => $value])->assertJsonValidationErrors('last_read_event_id');
        }
        $this->postJson(self::API.'/999/read', ['last_read_event_id' => $first])->assertNotFound();
        foreach ([$this->external, $this->other] as $actor) {
            $this->actingAs($actor)->postJson("$url/read", ['last_read_event_id' => $first])->assertNotFound();
        }
        $this->assertDatabaseCount('ticket_reads', 0);
        $this->actingAs($this->admin)->postJson("$url/read", ['last_read_event_id' => $first])->assertJsonPath('unread_count', 1);
        $this->counts($this->admin, 2, 2);
        foreach ([$latest, $first, $latest] as $value) {
            $this->postJson("$url/read", ['last_read_event_id' => $value])->assertOk()
                ->assertExactJson(['message' => 'Ticket marked as read.', 'unread_count' => 0]);
        }
        $this->assertDatabaseCount('ticket_reads', 1);
        $this->getJson($url)->assertJsonPath('last_read_event_id', $latest)->assertJsonPath('ticket.has_unread', false);
        $this->counts($this->admin, 1, 1);
        $this->other->update(['role' => 'admin']);
        $this->counts($this->other, 2, 3);
        $this->actingAs($this->staff)->postJson("$url/comments", ['note' => 'New reply'])->assertOk();
        $this->counts($this->admin, 2, 2);
    }

    public function test_read_access_and_device_persistence(): void
    {
        $this->getJson(self::COUNTS)->assertUnauthorized();
        $this->postJson(self::API.'/1/read', ['last_read_event_id' => 1])->assertUnauthorized();
        $url = $this->ticket();
        $this->actingAs($this->admin)->patchJson("$url/status", ['action' => 'resolve', 'note' => 'Done'])->assertOk();
        $last = $this->getJson($url)->json('ticket.last_event_id');
        $role = $this->postJson('/api/v1/roles', ['name' => 'Reader', 'permissions' => ['helpdesk.read']])->assertCreated()->json('id');
        $this->putJson('/api/v1/employees/'.$this->staff->id.'/custom-role', ['custom_role_id' => $role])->assertOk();
        $this->counts($this->staff->refresh(), 1, 1);
        $this->postJson("$url/comments", ['note' => 'No'])->assertForbidden();
        $this->postJson("$url/read", ['last_read_event_id' => $last])->assertOk()->assertJsonPath('unread_count', 0);
        Auth::forgetGuards();
        $this->withToken($this->staff->createToken('second device')->plainTextToken)
            ->getJson($url)->assertOk()->assertJsonPath('last_read_event_id', $last)->assertJsonPath('unread_count', 0);
        DB::table('custom_roles')->where('id', $role)->update(['permissions' => '["tasks.read"]']);
        $this->getJson(self::COUNTS)->assertForbidden();
        $this->postJson("$url/read", ['last_read_event_id' => $last])->assertForbidden();
    }

    public function test_pagination_preserves_full_counts_and_closed_ticket_can_be_read(): void
    {
        $url = $this->ticket();
        for ($i = 1; $i <= 25; $i++) {
            $this->postJson("$url/comments", ['note' => "Note $i"])->assertOk();
        }
        $this->counts($this->admin, 1, 26);
        $oldest = $this->getJson("$url?page=2")->assertJsonPath('history.current_page', 2)
            ->assertJsonPath('history.total', 26)->assertJsonCount(1, 'history.data')
            ->assertJsonPath('ticket.last_message', 'Note 25')->assertJsonPath('unread_count', 26)
            ->json('history.data.0.id');
        $this->postJson("$url/read", ['last_read_event_id' => $oldest])->assertJsonPath('unread_count', 25);
        $this->patchJson("$url/status", ['action' => 'resolve', 'note' => 'Done'])->assertOk();
        $this->actingAs($this->staff)->patchJson("$url/status", ['action' => 'close'])->assertOk();
        $id = $this->getJson(self::API.'?status=closed')->assertJsonPath('per_page', 25)
            ->assertJsonPath('data.0.unread_count', 1)->json('data.0.last_event_id');
        $this->postJson("$url/read", ['last_read_event_id' => $id])->assertOk()->assertJsonPath('unread_count', 0);
        $this->getJson($url)->assertJsonPath('history.total', 28);
    }
}
