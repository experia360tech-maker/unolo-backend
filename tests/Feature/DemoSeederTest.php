<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_can_be_repeated_without_resetting_existing_accounts_or_decisions(): void
    {
        $admin = User::create(['name' => 'Existing Admin', 'email' => 'admin@example.com', 'password' => 'changed-password', 'is_active' => true, 'role' => 'admin']);
        $this->seed();
        $manager = User::where('role', 'manager')->firstOrFail();
        $worker = User::where('role', 'employee')->firstOrFail();
        $this->assertEquals($manager->id, $worker->employee->manager_id);
        $this->assertEquals($manager->employee->team_id, $worker->employee->team_id);
        $this->actingAs($manager)->patchJson('/api/v1/expenses/'.Expense::firstOrFail()->id.'/review', ['status' => 'approved'])->assertOk();
        $this->seed();
        $this->assertTrue(Hash::check('changed-password', $admin->fresh()->password));
        $this->assertDatabaseHas('expenses', ['status' => 'approved', 'reviewed_by' => $manager->id]);
        foreach (['users' => 3, 'employees' => 2, 'teams' => 1, 'attendance_shifts' => 1, 'attendances' => 1, 'location_pings' => 2, 'geofences' => 1, 'clients' => 1, 'visits' => 1, 'client_plans' => 1, 'client_activities' => 4, 'tasks' => 3, 'leave_requests' => 1, 'expenses' => 1] as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        $day = now('Asia/Kolkata')->subDay()->toDateString();
        $this->getJson('/api/v1/dashboard?date='.$day)->assertJsonPath('daily.worked_minutes', 480)->assertJsonPath('daily.visits', 1)->assertJsonPath('daily.distance_m', 444.78);
        $this->actingAs($worker)->postJson('/api/v1/attendance/check-in')->assertCreated();
    }

    public function test_demo_skips_an_unrelated_database(): void
    {
        User::create(['name' => 'Other', 'email' => 'other@example.test', 'password' => 'existing', 'role' => 'admin', 'is_active' => true]);
        $this->seed();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('teams',0);
    }
}
