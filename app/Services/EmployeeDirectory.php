<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EmployeeDirectory
{
    public function preview(User $actor, array $rows): array
    {
        [, $failures] = $this->validateRows($actor, $rows);
        $errors = [];
        foreach ($failures as $index => $fields) {
            foreach ($fields as $field => $messages) {
                foreach ($messages as $message) {
                    $errors[] = ['row' => $index + 1, 'field' => $field, 'message' => $message];
                }
            }
        }

        return ['total' => count($rows), 'valid' => count($rows) - count($failures),
            'invalid' => count($failures), 'errors' => $errors];
    }

    public function save(User $actor, array $row, ?int $id = null, bool $employeeOnly = false): User
    {
        return $this->write($actor, [$row], false, $id, $employeeOnly)[0];
    }

    public function import(User $actor, array $rows): array
    {
        return $this->write($actor, $rows, true);
    }

    private function write(User $actor, array $rows, bool $bulk, ?int $id = null, bool $employeeOnly = false): array
    {
        return DB::transaction(function () use ($actor, $rows, $bulk, $id, $employeeOnly) {
            // All code allocation and reservations for this company share the same lock.
            $company = DB::table('companies')->where('id', $actor->company_id);
            if (DB::getDriverName() === 'sqlite') {
                // SQLite ignores FOR UPDATE. Acquire its write lock before reading the sequence.
                $company->update(['id' => DB::raw('id')]);
            } else {
                $company->lockForUpdate()->first();
            }
            $existing = $id === null ? null : $actor->visibleUsers()->with('employee')
                ->when($employeeOnly, fn ($q) => $q->where('role', 'employee'))->findOrFail($id);
            [$valid, $failures] = $this->validateRows($actor, $rows, $existing);
            if ($failures) {
                $errors = [];
                foreach ($failures as $index => $fields) {
                    foreach ($fields as $field => $messages) {
                        $errors[$bulk ? "employees.$index.$field" : $field] = $messages;
                    }
                }
                throw ValidationException::withMessages($errors);
            }

            $sequence = null;
            $reserved = array_fill_keys(array_map('mb_strtolower', array_column($valid, 'employee_code')), true);
            $users = [];
            foreach ($valid as $index => $data) {
                if (! isset($data['employee_code']) && ! $existing?->employee) {
                    $sequence ??= (int) DB::table('employee_codes')->where('company_id', $actor->company_id)
                        ->whereNotNull('sequence')->orderByDesc('sequence')->lockForUpdate()->value('sequence');
                    do {
                        $code = sprintf('EMP-%04d', ++$sequence);
                    } while (isset($reserved[mb_strtolower($code)]));
                    $data['employee_code'] = $code;
                }
                try {
                    $users[] = $this->persist($actor, $existing ?? new User, $data);
                } catch (UniqueConstraintViolationException $e) {
                    // Another company can register the same email while this transaction runs.
                    $field = match (true) {
                        str_contains($e->getSql(), 'employee_codes'), str_contains($e->getSql(), 'employees') => 'employee_code',
                        str_contains($e->getSql(), 'users') => 'email',
                        default => throw $e,
                    };
                    $message = $field === 'email' ? 'Email already exists.' : 'Employee code already used in this company.';
                    throw ValidationException::withMessages([$bulk ? "employees.$index.$field" : $field => $message]);
                }
            }

            return $users;
        }, 3);
    }

    private function validateRows(User $actor, array $rows, ?User $existing = null): array
    {
        $required = $existing ? 'sometimes' : 'required';
        $rules = [
            'name' => [$required, 'required', 'string', 'max:160'],
            'email' => [$required, 'required', 'string', 'email', 'max:255'],
            'password' => [$required, 'required', 'string', 'min:8', 'max:72'],
            'employee_code' => 'nullable|string|max:50',
            'role' => 'sometimes|string|in:employee,manager,admin',
            'status' => 'sometimes|string|in:active,inactive',
            'phone' => 'nullable|string|max:30', 'department' => 'nullable|string|max:100',
            'designation' => 'nullable|string|max:100', 'joining_date' => 'nullable|date_format:Y-m-d',
            'team_id' => 'nullable|integer|min:1', 'manager_id' => 'nullable|integer|min:1',
        ];

        $valid = $errors = $seen = [];
        foreach ($rows as $i => $row) {
            if (! is_array($row)) {
                $errors[$i]['row'][] = 'Expected an employee object.';

                continue;
            }
            $validator = Validator::make($row, $rules, ['role.in' => 'Invalid employee role.']);
            $issues = $validator->errors()->toArray();
            if ($issues) {
                $errors[$i] = $issues;
            }
            if (is_string($row['password'] ?? null) && ! isset($issues['password'])
                && (strlen($row['password']) > 72 || str_contains($row['password'], "\0"))) {
                $errors[$i]['password'][] = 'Use at most 72 bytes and no null characters.';
            }
            $valid[$i] = array_intersect_key($row, $rules);
            if (! isset($row['employee_code'])) {
                unset($valid[$i]['employee_code']);
            }
            foreach (['email', 'employee_code', 'team_id', 'manager_id'] as $key) {
                if (! isset($row[$key]) || isset($issues[$key])) {
                    continue;
                }
                $value = mb_strtolower((string) $row[$key]);
                if (isset($seen[$key][$value]) && in_array($key, ['email', 'employee_code'], true)) {
                    $errors[$i][$key][] = $key === 'email' ? 'Duplicate email in import.' : 'Duplicate employee code in import.';
                }
                $seen[$key][$value][] = $i;
            }
        }

        // Batch lookups keep preview and final validation independent of the row count.
        if (isset($seen['email'])) {
            $taken = DB::table('users')->when($existing, fn ($q) => $q->where('id', '<>', $existing->id))
                ->whereIn(DB::raw('LOWER(email)'), array_keys($seen['email']))->pluck('email');
            foreach ($taken as $email) {
                foreach ($seen['email'][mb_strtolower($email)] ?? [] as $i) {
                    $errors[$i]['email'][] = 'Email already exists.';
                }
            }
        }
        if (isset($seen['employee_code'])) {
            $taken = DB::table('employee_codes')->where('company_id', $actor->company_id)
                ->whereIn('code', array_map('strval', array_keys($seen['employee_code'])))->pluck('code');
            foreach ($taken as $code) {
                if ($existing?->employee && mb_strtolower($existing->employee->employee_code) === $code) {
                    continue;
                }
                foreach ($seen['employee_code'][$code] ?? [] as $i) {
                    $errors[$i]['employee_code'][] = 'Employee code already used in this company.';
                }
            }
        }
        foreach (['team_id' => 'teams', 'manager_id' => 'users'] as $key => $table) {
            if (empty($seen[$key])) {
                continue;
            }
            $allowed = DB::table($table)->where('company_id', $actor->company_id)
                ->when($key === 'manager_id', fn ($q) => $q->where('is_active', true)->whereIn('role', ['admin', 'manager']))
                ->whereIn('id', array_keys($seen[$key]))->pluck('id')->all();
            foreach (array_diff(array_keys($seen[$key]), $allowed) as $missing) {
                foreach ($seen[$key][$missing] as $i) {
                    $errors[$i][$key][] = $key === 'team_id' ? 'Invalid team.' : 'Invalid manager.';
                }
            }
        }
        ksort($errors);

        return [$valid, $errors];
    }

    private function persist(User $actor, User $user, array $data): User
    {
        $role = $data['role'] ?? $user->role ?? 'employee';
        $active = isset($data['status']) ? $data['status'] === 'active' : ($user->is_active ?? true);
        if ($actor->is($user) && (! $active || $role !== 'admin')) {
            throw ValidationException::withMessages(['role' => 'You cannot demote or disable yourself.']);
        }
        if ($user->exists && (! $active || $role === 'employee') && Employee::where('manager_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['manager_id' => 'Reassign direct reports first.']);
        }
        $manager = $data['manager_id'] ?? null;
        $seen = $user->exists ? [$user->id => true] : [];
        while ($user->exists && $manager) {
            if (isset($seen[$manager])) {
                throw ValidationException::withMessages(['manager_id' => 'Circular reporting relationship.']);
            }
            $seen[$manager] = true;
            $manager = Employee::where('user_id', $manager)->value('manager_id');
        }
        $user->company_id = $actor->company_id;
        $user->fill(array_intersect_key($data, array_flip(['name', 'email'])));
        if (isset($data['password'])) {
            $user->password = Hash::make($data['password']);
        }
        if ($role === 'admin') {
            $user->custom_role_id = null;
        }
        $user->role = $role;
        $user->is_active = $active;
        $creating = ! $user->exists;
        $user->save();
        if (! $creating && (! $active || isset($data['password']) || $user->wasChanged('role'))) {
            $user->tokens()->delete();
        }
        $fields = array_intersect_key($data, array_flip(['employee_code', 'phone', 'department', 'designation', 'joining_date', 'team_id', 'manager_id']));
        $profile = $creating ? new Employee : ($user->employee ?? new Employee);
        $profile->company_id = $actor->company_id;
        $profile->fill($fields + ['status' => $active ? 'active' : 'inactive']);
        $user->employee()->save($profile);

        return $user->setRelation('employee', $profile);
    }
}
