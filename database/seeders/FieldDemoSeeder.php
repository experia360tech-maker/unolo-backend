<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\AttendanceShift;
use App\Models\Client;
use App\Models\ClientPlan;
use App\Models\Expense;
use App\Models\LeaveRequest;
use App\Models\LocationPing;
use App\Models\Task;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FieldDemoSeeder extends Seeder
{
    public function run(User $manager, User $employee): void
    {
        // Keep the original timeline and any decisions made during a previous demo.
        if (! app()->environment('local', 'testing') || ! $manager->exists || ! $employee->exists || Attendance::where('user_id', $employee->id)->exists() || Client::where('created_by', $manager->id)->where('email', 'outlet@example.test')->exists()) {
            return;
        }
        $today = now(AttendanceShift::ZONE)->startOfDay();
        $yesterday = $today->copy()->subDay();
        $start = $yesterday->copy()->addHours(9)->utc();
        $end = $start->copy()->addHours(8);
        $shift = AttendanceShift::create(['user_id' => $employee->id, 'work_date' => $yesterday->toDateString(),
            'starts_at' => $start, 'ends_at' => $end, 'grace_minutes' => 10, 'full_minutes' => 480, 'half_minutes' => 240, 'require_photo' => false]);
        $session = Attendance::create(['user_id' => $employee->id, 'check_in_at' => $start, 'check_out_at' => $end,
            'check_in_note' => 'Demo field day', 'check_in_lat' => 19.076, 'check_in_lng' => 72.8777,
            'check_out_lat' => 19.080, 'check_out_lng' => 72.8777]);
        $session->shift()->associate($shift);
        $session->save();
        $zone = DB::table('geofences')->insertGetId(['company_id' => $manager->company_id, 'name' => 'Demo Outlet', 'latitude' => 19.076, 'longitude' => 72.8777, 'radius_m' => 100, 'created_at' => $start, 'updated_at' => $start]);
        foreach (['entry', 'exit'] as $i => $event) {
            LocationPing::create(['user_id' => $employee->id, 'attendance_id' => $session->id, 'latitude' => $i ? 19.080 : 19.076, 'longitude' => 72.8777, 'accuracy_m' => 5,
                'recorded_at' => $start->copy()->addMinutes(15 + 60 * $i), 'step_m' => $i ? 444.78 : 0,
                'events' => [['geofence_id' => $zone, 'name' => 'Demo Outlet', 'type' => $event]]]);
        }
        $client = Client::create(['name' => 'Demo Outlet', 'company' => 'Harbour Retail', 'email' => 'outlet@example.test', 'address' => 'Mumbai',
            'latitude' => 19.076, 'longitude' => 72.8777, 'visit_radius_m' => 100, 'custom_fields' => ['segment' => 'Retail'],
            'created_by' => $manager->id, 'owner_id' => $employee->id]);
        $visit = Visit::create(['client_id' => $client->id, 'user_id' => $employee->id, 'check_in_at' => $start->copy()->addMinutes(15), 'check_out_at' => $start->copy()->addMinutes(45),
            'latitude' => 19.076, 'longitude' => 72.8777, 'notes' => 'Reviewed stock', 'outcome' => 'Follow up on restocking']);
        $visit->forceFill(['distance_m' => 0, 'verified_radius_m' => 100])->save();
        $plan = ClientPlan::create(['client_id' => $client->id, 'created_by' => $manager->id, 'type' => 'follow_up', 'scheduled_at' => $today->copy()->addDay()->addHours(11)->utc(), 'notes' => 'Confirm replenishment']);
        foreach ([['client_created', $client->id, $manager, $start], ['visit_checked_in', $visit->id, $employee, $visit->check_in_at], ['visit_checked_out', $visit->id, $employee, $visit->check_out_at], ['plan_created', $plan->id, $manager, now()]] as [$event,$record,$actor,$at]) {
            DB::table('client_activities')->insert(['client_id' => $client->id, 'event' => $event, 'record_id' => $record, 'actor_id' => $actor->id, 'created_at' => $at]);
        }
        foreach (['pending' => 'Confirm stock delivery', 'in_progress' => 'Update shelf inventory', 'completed' => 'Prepare visit summary'] as $status => $title) {
            Task::create(['title' => $title, 'created_by' => $manager->id, 'assigned_to' => $employee->id, 'priority' => $status === 'pending' ? 'high' : 'normal',
                'due_at' => $status === 'pending' ? now()->subHour() : now()->addDay(), 'status' => $status, 'completed_at' => $status === 'completed' ? now() : null]);
        }
        $date = $today->copy()->addWeek()->toDateString();
        $leave = new LeaveRequest(['user_id' => $employee->id, 'leave_type' => 'annual', 'start_date' => $date, 'end_date' => $date, 'reason' => 'Demo personal leave', 'stage' => 'single', 'status' => 'pending']);
        $leave->recordAction($employee, 'submitted');
        $leave->save();
        $claim = new Expense(['user_id' => $employee->id, 'category' => 'food', 'expense_date' => $today->toDateString(), 'amount' => '185.50', 'description' => 'Demo field lunch', 'stage' => 'single', 'status' => 'pending']);
        $claim->recordAction($employee, 'submitted');
        $claim->save();
    }
}
