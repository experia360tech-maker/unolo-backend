<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceShift;
use App\Models\Expense;
use App\Models\LeaveRequest;
use App\Models\LocationPing;
use App\Models\Task;
use App\Models\User;
use App\Services\EmployeeReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private const DASH = '/api/v1/dashboard';

    private const RANGE = '?from=2026-12-16&to=2026-12-16';

    private const REPORT = '/api/v1/reports/performance';

    private const EXPORT = '/api/v1/reports/export';

    private User $admin;

    private User $manager;

    private User $rep;

    private User $other;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-16 12:00:00', 'UTC'));
        foreach (['admin' => 'admin', 'manager' => 'manager', 'rep' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $key => $role) {
            $this->$key = User::create(['name' => $key, 'role' => $role, 'email' => $key.'@example.test', 'password' => 'testpass', 'is_active' => true]);
        }
        $this->rep->employee()->create(['employee_code' => 'REP', 'manager_id' => $this->manager->id]);
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'South']);
        $this->external->save();
    }

    public function test_daily_attendance_live_and_backlog(): void
    {
        $a = Attendance::create(['user_id' => $this->rep->id, 'check_in_at' => now()->subHour()]);
        LocationPing::create(['user_id' => $this->rep->id, 'attendance_id' => $a->id, 'latitude' => 0, 'longitude' => 0, 'recorded_at' => now(), 'step_m' => 123.45]);
        AttendanceShift::create(['user_id' => $this->other->id, 'work_date' => '2026-12-16', 'starts_at' => now()->subHours(9), 'ends_at' => now()->subHour(), 'grace_minutes' => 5, 'full_minutes' => 480, 'half_minutes' => 240, 'require_photo' => false]);
        LeaveRequest::create(['user_id' => $this->manager->id, 'leave_type' => 'annual', 'start_date' => '2026-12-16', 'end_date' => '2026-12-16', 'status' => 'approved']);
        $old = Task::create(['title' => 'Old', 'assigned_to' => $this->rep->id, 'created_by' => $this->manager->id, 'due_at' => now()->subHours(3)]);
        $old->created_at = now()->subDay();
        $old->save();
        $this->actingAs($this->admin)->getJson(self::DASH)->assertOk()->assertJsonPath('employees.total', 3)->assertJsonPath('daily.present_days', 1)->assertJsonPath('daily.absent_days', 1)->assertJsonPath('daily.leave_days', 1)->assertJsonPath('daily.worked_minutes', 60)->assertJsonPath('daily.distance_m', 123.45)->assertJsonPath('current.live_locations', 1)->assertJsonPath('current.working', 1)->assertJsonPath('current.overdue_tasks', 1)->assertJsonPath('daily.tasks_total', 0);
        $this->travel(121)->seconds();
        $this->getJson(self::DASH)->assertJsonPath('current.live_locations', 0);
        $this->getJson(self::DASH.'?date=2026-12-15')->assertJsonPath('daily.tasks_total', 1)->assertJsonPath('daily.present_days', 0);
    }

    public function test_period_metrics_and_india_day_boundary(): void
    {
        $this->actingAs($this->rep);
        $id = $this->postJson('/api/v1/clients', ['name' => 'Shop'])->json('id');
        $this->postJson('/api/v1/visits', ['client_id' => $id])->assertCreated();
        $this->postJson('/api/v1/visits', ['client_id' => $id])->assertCreated();
        Expense::create(['user_id' => $this->rep->id, 'category' => 'Travel', 'amount' => '45.32', 'expense_date' => '2026-12-16', 'status' => 'approved']);
        Expense::create(['user_id' => $this->rep->id, 'category' => 'Travel', 'amount' => '5.01', 'expense_date' => '2026-12-16', 'status' => 'pending']);
        foreach (['pending', 'completed', 'cancelled'] as $status) {
            Task::create(['title' => 'T', 'assigned_to' => $this->rep->id, 'created_by' => $this->manager->id, 'status' => $status, 'completed_at' => $status === 'completed' ? now() : null, 'due_at' => now()->addHour()]);
        }
        Attendance::create(['user_id' => $this->rep->id, 'check_in_at' => '2026-12-15 18:30:00', 'check_out_at' => '2026-12-15 19:30:00']);
        Attendance::create(['user_id' => $this->rep->id, 'check_in_at' => '2026-12-15 17:30:00', 'check_out_at' => '2026-12-15 18:30:00']);
        $this->getJson(self::REPORT.self::RANGE)->assertOk()->assertJsonPath('data.0.visits', 2)->assertJsonPath('data.0.customers_visited', 1)->assertJsonPath('data.0.expense_total', 50.33)->assertJsonPath('data.0.expense_pending', 5.01)->assertJsonPath('data.0.tasks_total', 3)->assertJsonPath('data.0.tasks_on_time', 1)->assertJsonPath('data.0.completion_percent', 50)->assertJsonPath('data.0.worked_minutes', 60);
        $this->getJson(self::REPORT.'?from=2026-12-15&to=2026-12-16')->assertJsonPath('data.0.worked_minutes', 120);
    }

    public function test_access_and_validation(): void
    {
        $this->getJson(self::DASH)->assertUnauthorized();
        $this->getJson(self::EXPORT.self::RANGE)->assertUnauthorized();
        $this->actingAs($this->manager)->getJson(self::REPORT.self::RANGE)->assertJsonPath('total', 2);
        $this->getJson(self::DASH.'?scope=mine')->assertJsonPath('employees.total', 1);
        $this->getJson(self::REPORT.self::RANGE.'&user_id='.$this->other->id)->assertNotFound();
        $this->actingAs($this->external)->getJson(self::EXPORT.self::RANGE.'&user_id='.$this->rep->id)->assertNotFound();
        $this->actingAs($this->rep)->getJson(self::DASH.'?user_id='.$this->other->id)->assertNotFound();
        $this->getJson(self::REPORT.'?from=2026-01-01&to=2026-02-01')->assertUnprocessable();
        $this->getJson(self::EXPORT.self::RANGE.'&format=bad')->assertUnprocessable();
        $this->getJson(self::DASH.'?date=2026-02-30')->assertUnprocessable();
    }

    public function test_exports_include_all_pages_and_escape_names(): void
    {
        $this->rep->update(['name' => '=SUM(1)&<test>']);
        $rows = [];
        for ($i = 0; $i < 101; $i++) {
            $rows[] = ['name' => 'Staff'.$i, 'email' => "staff$i@example.test", 'company_id' => $this->admin->company_id, 'password' => 'unused', 'role' => 'employee', 'is_active' => true];
        }
        DB::table('users')->insert($rows);
        $this->actingAs($this->admin)->getJson(self::DASH)->assertJsonPath('employees.total', 104);
        $this->getJson(self::REPORT.self::RANGE)->assertJsonCount(50, 'data')->assertJsonPath('total', 104);
        $csv = $this->get(self::EXPORT.self::RANGE)->assertOk()->streamedContent();
        $lines = explode("\r\n", trim(substr($csv, 3)));
        $this->assertCount(105, $lines);
        $this->assertSame(['from', 'to', ...EmployeeReport::COLUMNS], str_getcsv($lines[0], ',', '"', ''));
        $this->assertStringContainsString("'=SUM(1)", $csv);
        $this->assertStringContainsString('Staff100', $csv);
        $xml = $this->actingAs($this->manager)->get(self::EXPORT.self::RANGE.'&format=excel')->assertOk()->streamedContent();
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('=SUM(1)&amp;&lt;test&gt;', $xml);
        $this->assertStringNotContainsString('Staff100', $xml);
    }

    public function test_scheduled_csv_is_opt_in_and_company_admin_only(): void
    {
        $disk = Storage::fake('local');
        $path = '/api/v1/reports/daily';
        $this->actingAs($this->admin)->getJson($path)->assertNotFound();
        config(['reports.daily_companies' => [(string) $this->admin->company_id]]);
        $this->artisan('reports:daily')->assertExitCode(0);
        $this->artisan('reports:daily')->assertExitCode(0);
        $this->assertCount(1, $disk->files('reports'));
        $csv = $this->get($path)->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-12-15', $csv);
        $this->assertStringContainsString('rep', $csv);
        $this->assertStringNotContainsString('external', $csv);
        $this->actingAs($this->external)->getJson($path)->assertNotFound();
        $this->actingAs($this->manager)->getJson($path)->assertForbidden();
    }

    public function test_sales_and_collection_credit_use_separate_days_and_people(): void
    {
        $client = $this->actingAs($this->rep)->postJson('/api/v1/clients', ['name' => 'Store'])->assertCreated()->json('id');
        $this->postJson('/api/v1/visits', ['client_id' => $client])->assertCreated();
        $order = DB::table('sales_orders')->insertGetId([
            'client_id' => $client, 'user_id' => $this->rep->id, 'booked_by' => $this->manager->id,
            'reference' => 'order', 'items' => '[]', 'subtotal_paise' => 1500, 'discount_paise' => 300,
            'total_paise' => 1200, 'created_at' => '2026-12-15 18:30:00',
        ]);
        $this->actingAs($this->manager)->patchJson('/api/v1/targets', [
            'user_id' => $this->rep->id, 'period' => 'daily', 'date' => '2026-12-16',
            'sales_paise' => 1000, 'visits' => 2, 'collections_paise' => 1000,
        ])->assertOk();
        $this->postJson("/api/v1/orders/$order/payments", ['amount_paise' => 500, 'reference' => 'P1', 'method' => 'cash'])->assertCreated();
        $this->travelTo(Carbon::parse('2026-12-16 18:30:00', 'UTC'));
        $this->postJson("/api/v1/orders/$order/payments", ['amount_paise' => 100, 'reference' => 'P2', 'method' => 'cash'])->assertCreated();
        $this->getJson(self::DASH.'?date=2026-12-16')->assertJsonPath('daily.order_count', 1)
            ->assertJsonPath('daily.order_subtotal_paise', 1500)->assertJsonPath('daily.order_discount_paise', 300)
            ->assertJsonPath('daily.sales_paise', 1200)->assertJsonPath('daily.order_paid_paise', 600)
            ->assertJsonPath('daily.order_balance_paise', 600)->assertJsonPath('daily.collections_paise', 500)
            ->assertJsonPath('daily.targets.sales_paise.achievement_percent', 120)
            ->assertJsonPath('daily.targets.collections_paise.actual', 0)
            ->assertJsonPath('daily.targets.visits.achievement_percent', 50);
        $this->getJson(self::DASH)->assertJsonPath('daily.collections_paise', 100)->assertJsonPath('daily.order_count', 0);
        $this->actingAs($this->rep)->getJson(self::REPORT.self::RANGE)->assertJsonPath('data.0.sales_paise', 1200)
            ->assertJsonPath('data.0.collections_paise', 0)->assertJsonPath('data.0.visits_achievement_percent', 50);
        foreach ([$this->external, $this->other] as $actor) {
            $this->actingAs($actor)->getJson(self::DASH.'?date=2026-12-16')->assertJsonPath('daily.sales_paise', 0)
                ->assertJsonPath('daily.targets.sales_paise.employees', 0);
        }
        Storage::fake('local');
        config(['reports.daily_companies' => [(string) $this->admin->company_id]]);
        $this->artisan('reports:daily')->assertExitCode(0);
        $csv = $this->actingAs($this->admin)->get('/api/v1/reports/daily')->assertOk()->streamedContent();
        $this->assertStringContainsString('1200,600,600,0,daily,1000,120', $csv);
    }

    public function test_report_and_exports_match_exact_target_periods(): void
    {
        $this->actingAs($this->manager);
        foreach (['daily' => 10, 'weekly' => 70, 'monthly' => 300] as $period => $goal) {
            $this->patchJson('/api/v1/targets', ['period' => $period, 'date' => '2026-12-16', 'user_id' => $this->rep->id, 'visits' => $goal])->assertOk();
        }
        $this->actingAs($this->rep);
        $week = '?from=2026-12-14&to=2026-12-20';
        $this->getJson(self::REPORT.$week)->assertJsonPath('data.0.target_period', 'weekly')
            ->assertJsonPath('data.0.visits_target', 70)->assertJsonPath('data.0.visits_achievement_percent', 0);
        $this->getJson(self::REPORT.'?from=2026-12-01&to=2026-12-31')->assertJsonPath('data.0.visits_target', 300);
        $this->getJson(self::REPORT.'?from=2026-12-15&to=2026-12-21')->assertJsonPath('data.0.target_period', null)
            ->assertJsonPath('data.0.visits_target', null)->assertJsonPath('data.0.visits_achievement_percent', null);
        $csv = $this->get(self::EXPORT.$week)->assertOk()->streamedContent();
        $this->assertStringContainsString('weekly,,,70,0', $csv);
        $xml = $this->get(self::EXPORT.$week.'&format=excel')->assertOk()->streamedContent();
        $this->assertStringContainsString('visits_achievement_percent', $xml);
        $this->assertStringContainsString('ss:Type="Number">70</Data>', $xml);
    }
}
