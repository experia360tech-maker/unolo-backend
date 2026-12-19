<?php

namespace App\Http\Controllers\Api;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeController
{
    public function index(Request $r)
    {
        $data = $r->validate(['team_id' => 'sometimes|integer|min:1', 'manager_id' => 'sometimes|integer|min:1', 'department' => 'sometimes|string', 'designation' => 'sometimes|string']);
        $query = $r->user()->visibleUsers()->with('employee');
        if ($data) {
            $query->whereHas('employee', fn ($q) => $q->where($data));
        }

        return $query->orderBy('id')->paginate(25);
    }

    public function show(Request $r, int $employee)
    {
        return $r->user()->visibleUsers()->with('employee')->findOrFail($employee);
    }

    public function save(Request $r, ?int $employee = null)
    {
        return DB::transaction(function () use ($r, $employee) {
            $this->lockCompany($r->user());
            $user = $employee === null ? new User : $r->user()->visibleUsers()->with('employee')->findOrFail($employee);

            return response()->json($this->persist($r->user(), $user, $r->all()), $employee === null ? 201 : 200);
        });
    }

    private function lockCompany(User $actor)
    {
        DB::table('companies')->where('id', $actor->company_id)->lockForUpdate()->first();
    }

    public function import(Request $r)
    {
        $rows = $r->validate(['employees' => 'required|array|list|min:1|max:100', 'employees.*' => 'required|array'])['employees'];

        return DB::transaction(function () use ($r, $rows) {
            $this->lockCompany($r->user());
            $ids = [];
            foreach ($rows as $i => $row) {
                try {
                    $ids[] = $this->persist($r->user(), new User, $row)->id;
                } catch (ValidationException $e) {
                    $errors = [];
                    foreach ($e->errors() as $key => $messages) {
                        $errors["employees.$i.$key"] = $messages;
                    }
                    throw ValidationException::withMessages($errors);
                }
            }

            return response()->json(['ids' => $ids], 201);
        });
    }

    private function persist(User $actor, User $user, array $row)
    {
        $profile = $user->exists ? $user->employee : null;
        $required = $user->exists ? 'sometimes' : 'required';
        $data = Validator::make($row, [
            'name' => [$required, 'required', 'string', 'max:160'],
            'email' => [$required, 'required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password' => [$required, 'required', 'string', 'min:8', 'max:72'],
            'employee_code' => [$profile ? 'sometimes' : 'required', 'required', 'string', 'max:50', Rule::unique('employees')->ignore($profile?->id)],
            'role' => 'sometimes|in:employee,manager,admin',
            'status' => 'sometimes|in:active,inactive',
            'phone' => 'nullable|string|max:30', 'department' => 'nullable|string|max:100', 'designation' => 'nullable|string|max:100',
            'joining_date' => 'nullable|date_format:Y-m-d',
            'team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->where('company_id', $actor->company_id)],
            'manager_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $actor->company_id)->where('is_active', true)->whereIn('role', ['admin', 'manager'])],
        ])->validate();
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
        while ($manager) {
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
        $user->save();
        if (! $active || isset($data['password']) || $user->wasChanged('role')) {
            $user->tokens()->delete();
        }
        $fields = array_intersect_key($data, array_flip(['employee_code', 'phone', 'department', 'designation', 'joining_date', 'team_id', 'manager_id']));
        $user->employee()->updateOrCreate([], $fields + ['status' => $active ? 'active' : 'inactive']);

        return $user->load('employee');
    }
}
