<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Employee extends Model
{
    protected $fillable = ['user_id', 'employee_code', 'phone', 'department', 'designation', 'joining_date', 'team_id', 'manager_id', 'status'];

    protected $casts = ['joining_date' => 'date'];

    protected static function booted(): void
    {
        static::creating(function (Employee $employee) {
            $employee->company_id ??= User::whereKey($employee->user_id)->value('company_id');
        });

        static::created(fn (Employee $employee) => $employee->reserveCode());
        static::updated(function (Employee $employee) {
            if ($employee->wasChanged('employee_code')
                && mb_strtolower($employee->employee_code) !== mb_strtolower($employee->getRawOriginal('employee_code'))) {
                $employee->reserveCode();
            }
        });
    }

    private function reserveCode(): void
    {
        $code = mb_strtolower($this->employee_code);
        DB::table('employee_codes')->insert([
            'company_id' => $this->company_id,
            'code' => $code,
            'sequence' => preg_match('/^emp-([0-9]{4,15})$/', $code, $match) ? (int) $match[1] : null,
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
