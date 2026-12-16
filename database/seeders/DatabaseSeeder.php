<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->warn('Demo data is available only in local and testing environments.');

            return;
        }
        DB::transaction(function () {
            $accounts = [
                'admin' => ['System Admin', 'admin@example.com'],
                'manager' => ['Demo Manager', 'manager@example.com'],
                'employee' => ['Demo Employee', 'employee@example.com'],
            ];
            // Support both a clean install and the original two-account demo.
            $emails = array_column($accounts, 1);
            if (User::whereNotIn('email', $emails)->exists() || DB::table('companies')->count() !== 1) {
                $this->command?->warn('Skipped demo data because this database already contains other users or companies.');

                return;
            }
            $users = [];
            foreach ($accounts as $role => [$name,$email]) {
                $users[$role] = User::firstOrCreate(['email' => $email], ['name' => $name, 'role' => $role, 'password' => 'password', 'is_active' => true]);
                if ($users[$role]->role !== $role) {
                    throw new \RuntimeException('A demo email belongs to another role. Use a separate local database.');
                }
            }
            $manager = $users['manager'];
            $employee = $users['employee'];
            $team = ['company_id' => $manager->company_id, 'name' => 'Mumbai Field Team'];
            DB::table('teams')->insertOrIgnore($team + ['created_at' => now(), 'updated_at' => now()]);
            $teamId = DB::table('teams')->where($team)->firstOrFail()->id;
            foreach (['manager' => 'Team Lead', 'employee' => 'Field Executive'] as $role => $title) {
                $users[$role]->employee()->firstOrCreate([], [
                    'employee_code' => $role === 'manager' ? 'DEMO-MGR' : 'DEMO-REP',
                    'department' => 'Field Operations', 'designation' => $title, 'team_id' => $teamId,
                    'manager_id' => $role === 'employee' ? $manager->id : null,
                    'joining_date' => now()->subMonths(3)->toDateString(),
                ]);
            }
            $this->callWith(FieldDemoSeeder::class, ['manager' => $manager, 'employee' => $employee]);
        });
    }
}
