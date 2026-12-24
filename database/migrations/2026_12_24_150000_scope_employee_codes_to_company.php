<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->whereNull('u.company_id')->exists()) {
            throw new RuntimeException('Resolve employees missing a company before migrating codes.');
        }

        // DDL may auto-commit on MySQL. Make each expansion step safe to resume.
        if (! Schema::hasColumn('employees', 'company_id')) {
            Schema::table('employees', fn (Blueprint $t) => $t->unsignedBigInteger('company_id')->nullable());
        }
        DB::table('employees')->whereNull('company_id')->update([
            'company_id' => DB::raw('(SELECT company_id FROM users WHERE users.id = employees.user_id)'),
        ]);

        if (! Schema::hasTable('employee_codes')) {
            Schema::create('employee_codes', function (Blueprint $t) {
                $t->foreignId('company_id')->constrained();
                $t->string('code');
                $t->unsignedBigInteger('sequence')->nullable();
                $t->primary(['company_id', 'code']);
                $t->index(['company_id', 'sequence']);
            });
        }

        // Keep reservations even after an employee is renamed or removed.
        foreach (['employees', 'payslips'] as $source) {
            DB::table($source)->select('id', 'company_id', 'employee_code')->chunkById(500, function ($rows) {
                $codes = [];
                foreach ($rows as $row) {
                    $code = mb_strtolower(trim($row->employee_code));
                    $codes[] = [
                        'company_id' => $row->company_id,
                        'code' => $code,
                        'sequence' => preg_match('/^emp-([0-9]{4,15})$/', $code, $match) ? (int) $match[1] : null,
                    ];
                }
                DB::table('employee_codes')->insertOrIgnore($codes);
            });
        }

        Schema::table('employees', fn (Blueprint $t) => $t->unsignedBigInteger('company_id')->nullable(false)->change());
        if (! Schema::hasIndex('employees', ['company_id', 'employee_code'], 'unique')) {
            Schema::table('employees', fn (Blueprint $t) => $t->unique(['company_id', 'employee_code']));
        }
        if (Schema::hasIndex('employees', ['employee_code'], 'unique')) {
            Schema::table('employees', fn (Blueprint $t) => $t->dropUnique(['employee_code']));
        }
    }

    public function down(): void
    {
        if (DB::table('employees')->groupBy('employee_code')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot restore global uniqueness while companies share employee codes.');
        }
        Schema::table('employees', fn (Blueprint $t) => $t->unique('employee_code'));
        Schema::table('employees', fn (Blueprint $t) => $t->dropUnique(['company_id', 'employee_code']));
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('company_id'));
        Schema::drop('employee_codes');
    }
};
