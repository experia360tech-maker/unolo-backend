<?php

namespace App\Http\Controllers\Api;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyAdminController
{
    public function dashboard()
    {
        $companies = DB::table('companies')->where('status', '!=', 'deleted');
        $admins = User::where('role', 'admin')->whereIn('company_id', (clone $companies)->select('id'));

        return response()->json([
            'companies' => $companies->count(),
            'suspended' => (clone $companies)->where('status', 'suspended')->count(),
            'admins' => $admins->count(),
            'disabled' => (clone $admins)->where('is_active', false)->count(),
            'recent' => $companies->orderByDesc('id')->limit(5)->get(['id', 'name', 'status', 'created_at']),
        ])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request)
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:255',
            'status' => 'nullable|in:enabled,disabled',
            'company_id' => 'nullable|integer|min:1',
            'page' => 'sometimes|integer|min:1|max:1000000',
        ]);
        $admins = User::join('companies', 'users.company_id', '=', 'companies.id')
            ->where('companies.status', '!=', 'deleted')->where('users.role', 'admin')
            ->select(['users.id', 'users.company_id', 'users.name', 'users.email', 'users.is_active',
                'companies.name as company', 'companies.status as company_status']);
        if (isset($data['company_id'])) {
            $admins->where('users.company_id', $data['company_id']);
        }
        if (isset($data['status'])) {
            $admins->where('users.is_active', $data['status'] === 'enabled');
        }
        if (isset($data['search'])) {
            $term = '%'.$data['search'].'%';
            $admins->where(fn ($q) => $q->whereLike('users.name', $term)->orWhereLike('users.email', $term)->orWhereLike('companies.name', $term));
        }

        return response()->json($admins->orderByDesc('users.id')->paginate(20))->header('Cache-Control', 'no-store');
    }

    public function save(Request $request, int $company, ?int $admin = null)
    {
        try {
            $user = DB::transaction(function () use ($request, $company, $admin) {
                abort_unless(DB::table('companies')->where('status', '!=', 'deleted')->lockForUpdate()->find($company), 404);
                $user = $admin === null ? new User : User::where('company_id', $company)
                    ->where('role', 'admin')->lockForUpdate()->findOrFail($admin);
                $required = $admin === null ? 'required' : 'sometimes';
                $data = $request->validate([
                    'name' => [$required, 'required', 'string', 'max:160'],
                    'email' => [$required, 'required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
                    'password' => [$required, 'required', 'string', 'min:12', 'max:72', 'confirmed'],
                    'is_active' => $admin === null ? 'prohibited' : 'sometimes|boolean',
                    'company_id' => 'prohibited', 'role' => 'prohibited',
                ]);
                if (isset($data['password']) && strlen($data['password']) > 72) {
                    throw ValidationException::withMessages(['password' => 'Use at most 72 bytes.']);
                }
                if (! $data) {
                    throw ValidationException::withMessages(['admin' => 'Provide a change.']);
                }
                $user->company_id = $company;
                $user->role = 'admin';
                $user->is_active = $data['is_active'] ?? $user->is_active ?? true;
                $user->fill(array_intersect_key($data, array_flip(['name', 'email'])));
                if (isset($data['password'])) {
                    $user->password = Hash::make($data['password']);
                }
                if ($admin && $user->isDirty('is_active') && ! $user->is_active) {
                    abort_unless(User::where('company_id', $company)->where('role', 'admin')
                        ->where('is_active', true)->whereKeyNot($admin)->exists(), 409, 'Keep at least one enabled admin.');
                    abort_if(Employee::where('manager_id', $admin)->exists(), 409, 'Reassign direct reports first.');
                }
                if ($admin && $user->isDirty('email')) {
                    $user->email_verified_at = null;
                }
                $user->save();
                if ($admin && $user->wasChanged('is_active')) {
                    $user->employee()->update(['status' => $user->is_active ? 'active' : 'inactive']);
                }
                if ($admin && $user->wasChanged(['password', 'email', 'is_active'])) {
                    $user->tokens()->delete();
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email already in use.']);
        }

        Log::info('Company admin saved', [
            'operator' => $request->user()->id, 'company' => $company, 'admin' => $user->id,
            'action' => $admin ? 'update' : 'create', 'fields' => array_keys($user->getChanges()),
        ]);

        return response()->json($user->only(['id', 'company_id', 'name', 'email', 'is_active']), $admin ? 200 : 201);
    }
}
