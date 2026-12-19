<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LeadTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/leads';

    private User $admin;

    private User $manager;

    private User $employee;

    private User $other;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin' => 'admin', 'manager' => 'manager', 'employee' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $name => $role) {
            $this->$name = User::create(['name' => $name, 'email' => $name.'@example.test', 'password' => 'testpassword', 'role' => $role, 'is_active' => true]);
        }
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->external->save();
        $this->employee->employee()->create(['employee_code' => 'E1', 'manager_id' => $this->manager->id]);
        $this->other->employee()->create(['employee_code' => 'E2']);
    }

    private function createLead(): string
    {
        $id = $this->actingAs($this->manager)->postJson(self::API, ['name' => 'Ravi', 'owner_id' => $this->employee->id, 'email' => 'ravi@example.test'])->assertCreated()->assertJsonPath('stage', 'new')->json('id');

        return self::API.'/'.$id;
    }

    public function test_conversion_keeps_owner_and_creates_one_client(): void
    {
        $url = $this->createLead();
        $this->postJson("$url/convert")->assertConflict();
        $this->patchJson($url, ['stage' => 'qualified'])->assertConflict();
        $this->actingAs($this->employee)->patchJson($url, ['stage' => 'contacted', 'company' => 'Shop'])->assertOk();
        $this->postJson("$url/follow-ups", ['note' => 'Called', 'next_follow_up' => '2026-12-22'])->assertCreated();
        $this->getJson(self::API.'?due_by=2026-12-21')->assertJsonPath('total', 0);
        $this->getJson(self::API.'?due_by=2026-12-22&stage=contacted')->assertJsonPath('total', 1);
        $this->getJson($url)->assertJsonPath('follow_ups.data.0.note', 'Called');
        $this->patchJson($url, ['stage' => 'qualified'])->assertOk();
        $this->actingAs($this->manager);
        $client = $this->postJson("$url/convert")->assertCreated()->assertJsonPath('stage', 'converted')->assertJsonPath('next_follow_up', null)->json('client_id');
        $this->postJson("$url/convert")->assertConflict();
        $this->patchJson($url, ['name' => 'Edited'])->assertConflict();
        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseHas('clients', ['id' => $client, 'owner_id' => $this->employee->id, 'company' => 'Shop', 'email' => 'ravi@example.test']);
        $this->assertDatabaseHas('client_activities', ['client_id' => $client, 'event' => 'client_created']);
        $this->actingAs($this->employee)->getJson('/api/v1/clients/'.$client)->assertOk();
        $this->getJson(self::API.'/pipeline')->assertJsonPath('converted', 1)->assertJsonPath('new', 0);
    }

    public function test_access_follows_ownership_and_company(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $url = $this->createLead();
        foreach ([$this->other, $this->external] as $actor) {
            $this->actingAs($actor)->getJson(self::API)->assertJsonPath('total', 0);
            $this->getJson(self::API.'/pipeline')->assertJsonPath('new', 0);
            $this->getJson($url)->assertNotFound();
            $this->patchJson($url, ['name' => 'Other'])->assertNotFound();
            $this->postJson("$url/follow-ups", ['note' => 'Call', 'next_follow_up' => null])->assertNotFound();
            $this->postJson("$url/convert")->assertNotFound();
        }
        $this->actingAs($this->employee)->patchJson($url, ['owner_id' => $this->other->id])->assertForbidden();
        $this->actingAs($this->manager)->patchJson($url, ['owner_id' => $this->other->id])->assertNotFound();
        $this->patchJson($url, ['owner_id' => $this->manager->id])->assertOk();
        $this->actingAs($this->admin)->patchJson($url, ['owner_id' => $this->external->id])->assertNotFound();
        $this->patchJson($url, ['owner_id' => $this->other->id])->assertOk();
        $this->actingAs($this->manager)->getJson($url)->assertNotFound();
        $this->actingAs($this->employee)->getJson($url)->assertNotFound();
        $this->actingAs($this->other)->getJson($url)->assertOk();
    }

    public function test_validation_and_lost_leads(): void
    {
        $this->actingAs($this->employee)->postJson(self::API, [])->assertUnprocessable();
        $this->getJson(self::API.'/9999')->assertNotFound();
        $id = $this->postJson(self::API, ['name' => 'Prospect', 'next_follow_up' => '2026-12-21'])->assertCreated()->assertJsonPath('owner_id', $this->employee->id)->json('id');
        $url = self::API.'/'.$id;
        $this->patchJson($url, ['stage' => 'converted'])->assertUnprocessable();
        $this->patchJson($url, ['stage' => 'lost'])->assertUnprocessable();
        $this->patchJson($url, ['stage' => 'lost', 'lost_reason' => 'Declined'])->assertOk()->assertJsonPath('next_follow_up', null);
        $this->postJson("$url/follow-ups", ['note' => 'Call', 'next_follow_up' => null])->assertConflict();
        $this->postJson("$url/convert")->assertConflict();
        $this->assertDatabaseCount('clients',0);
    }
}
