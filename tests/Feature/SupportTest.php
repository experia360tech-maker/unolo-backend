<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupportTest extends TestCase
{
    use RefreshDatabase;

    private const COMPANY = '/api/v1/support/tickets';
    private const PLATFORM = '/api/v1/super-admin/support/tickets';
    private const INPUT = ['subject' => 'Billing', 'message' => 'Private question'];

    private User $owner;
    private SuperAdmin $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'disposable', 'role' => 'admin', 'is_active' => true]);
        $this->operator = SuperAdmin::create(['name' => 'Operator', 'email' => 'operator@example.test', 'password' => 'disposable']);
    }

    private function login(User|SuperAdmin $actor): void
    {
        Auth::forgetGuards();
        $this->withToken($actor->createToken('test', ['platform'])->plainTextToken);
    }

    private function openTicket(): int
    {
        $this->login($this->owner);

        return $this->postJson(self::COMPANY, self::INPUT)->assertCreated()->assertJsonPath('status', 'open')->json('id');
    }

    public function test_support_thread_and_audit(): void
    {
        $id = $this->openTicket();
        $url = self::PLATFORM.'/'.$id;
        $this->login($this->operator);
        $this->getJson(self::PLATFORM.'?status=open&company_id='.$this->owner->company_id)->assertOk()->assertJsonPath('total', 1);
        $this->postJson($url.'/reply', ['message' => 'Checking'])->assertOk()->assertJsonPath('status', 'in_progress');
        $this->login($this->owner);
        $this->postJson(self::COMPANY."/$id/reply", ['message' => 'Thanks'])->assertOk()->assertJsonPath('status', 'in_progress');
        $this->login($this->operator);
        $this->postJson($url.'/resolve', ['message' => 'Private solution'])->assertOk()->assertJsonPath('status', 'resolved');
        $this->assertNotNull(DB::table('support_tickets')->value('resolved_at'));
        $this->getJson('/api/v1/super-admin/audit-logs?event=support_resolve')->assertOk()
            ->assertJsonPath('data.0.resource', 'support')->assertJsonPath('data.0.record_id', $id)
            ->assertJsonPath('data.0.company_id', $this->owner->company_id);
        $this->assertStringNotContainsString('Private solution', DB::table('platform_audit_logs')->get()->toJson());
        $this->login($this->owner);
        $this->getJson(self::COMPANY."/$id")->assertOk()->assertJsonPath('messages.total', 4)
            ->assertJsonPath('messages.data.0.super_admin_id', $this->operator->id)
            ->assertJsonPath('messages.data.0.message', 'Private solution')
            ->assertJsonPath('messages.data.1.user_id', $this->owner->id);
        $this->postJson(self::COMPANY."/$id/reopen", self::INPUT)->assertOk()->assertJsonPath('resolved_at', null)->assertJsonPath('status', 'open');
        $this->login($this->operator);
        $this->getJson($url)->assertOk()->assertJsonPath('messages.data.0.event', 'reopen');
    }

    public function test_permissions_and_company_isolation(): void
    {
        $this->getJson(self::PLATFORM)->assertUnauthorized();
        $this->postJson(self::COMPANY, self::INPUT)->assertUnauthorized();
        $id = $this->openTicket();
        $this->postJson(self::PLATFORM."/$id/resolve", self::INPUT)->assertForbidden();
        $other = $this->owner->replicate();
        $other->email = 'other@example.test';
        $other->company_id = DB::table('companies')->insertGetId(['name' => 'Other']);
        $other->save();
        $this->login($other);
        $this->getJson(self::COMPANY)->assertOk()->assertJsonPath('total', 0);
        $this->getJson(self::COMPANY."/$id")->assertNotFound();
        $this->postJson(self::COMPANY."/$id/reply", self::INPUT)->assertNotFound();
        $this->postJson(self::COMPANY, self::INPUT + ['company_id' => $this->owner->company_id])->assertUnprocessable();
        $this->postJson(self::COMPANY, self::INPUT)->assertCreated();
        $this->login($this->operator);
        $this->getJson(self::COMPANY)->assertForbidden();
        $this->getJson(self::PLATFORM)->assertJsonPath('total', 2);
        $this->getJson(self::PLATFORM.'?company_id='.$other->company_id)->assertJsonPath('total', 1)->assertJsonPath('data.0.company', 'Other');
        $other->update(['role' => 'employee']);
        $this->login($other);
        $this->getJson(self::COMPANY)->assertForbidden();
        $this->postJson(self::COMPANY, self::INPUT)->assertForbidden();
    }

    public function test_validation_and_transitions(): void
    {
        $id = $this->openTicket();
        $this->postJson(self::COMPANY, [])->assertJsonValidationErrors(['subject', 'message']);
        $this->login($this->operator);
        $url = self::PLATFORM.'/'.$id;
        $this->getJson(self::PLATFORM.'?status=invalid')->assertUnprocessable();
        $this->postJson(self::PLATFORM.'/999/reply', self::INPUT)->assertNotFound();
        $this->postJson($url.'/resolve', ['message' => ' '])->assertUnprocessable();
        $this->postJson($url.'/reopen', self::INPUT)->assertConflict();
        $this->postJson($url.'/resolve', self::INPUT)->assertOk();
        $this->postJson($url.'/resolve', self::INPUT)->assertConflict();
        $this->postJson($url.'/reply', self::INPUT)->assertConflict();
        $this->postJson($url.'/reopen', self::INPUT)->assertOk()->assertJsonPath('status', 'open');
        $this->assertDatabaseCount('support_messages', 3);
    }
}
