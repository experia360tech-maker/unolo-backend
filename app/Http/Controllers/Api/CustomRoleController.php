<?php

namespace App\Http\Controllers\Api;

use App\Models\CustomRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomRoleController
{
    public function mine(Request $request)
    {
        return [
            'role' => $request->user()->role,
            'custom_role' => CustomRole::forUser($request->user()),
        ];
    }

    public function index(Request $request)
    {
        $roles = CustomRole::where('company_id', $request->user()->company_id)
            ->orderBy('name')->paginate(50);

        return ['modules' => CustomRole::MODULES, 'roles' => $roles];
    }

    public function save(Request $request, ?int $id = null)
    {
        $company = $request->user()->company_id;
        $allowed = [];
        foreach (CustomRole::MODULES as $module) {
            $allowed[] = $module.'.read';
            $allowed[] = $module.'.write';
        }

        return DB::transaction(function () use ($request, $company, $id, $allowed) {
            $role = $id === null ? new CustomRole : CustomRole::where('company_id', $company)->lockForUpdate()->findOrFail($id);
            $data = $request->validate([
                'name' => ['required', 'string', 'max:100', Rule::unique('custom_roles')->where('company_id', $company)->ignore($role->id)],
                'permissions' => 'present|array|list',
                'permissions.*' => ['string', 'distinct', Rule::in($allowed)],
            ]);
            $role->company_id = $company;
            $role->name = $data['name'];
            $role->permissions = $data['permissions'];
            $role->save();

            return response()->json($role, $id === null ? 201 : 200);
        });
    }

    public function assign(Request $request, int $user)
    {
        $data = $request->validate(['custom_role_id' => 'present|nullable|integer|min:1']);
        $actor = $request->user();

        return DB::transaction(function () use ($actor, $user, $data) {
            $role = $data['custom_role_id'] === null ? null : CustomRole::where('company_id', $actor->company_id)
                ->lockForUpdate()->findOrFail($data['custom_role_id']);
            $target = $actor->visibleUsers()->lockForUpdate()->findOrFail($user);
            abort_if($target->role === 'admin', 422, 'Admins cannot be assigned a custom role.');
            $target->custom_role_id = $role?->id;
            $target->save();

            return ['user_id' => $target->id, 'custom_role_id' => $target->custom_role_id];
        });
    }

    public function destroy(Request $request, int $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $role = CustomRole::where('company_id', $request->user()->company_id)->lockForUpdate()->findOrFail($id);
            abort_if(DB::table('users')->where('custom_role_id', $id)->exists(), 409, 'Unassign this role first.');
            $role->delete();

            return response()->noContent();
        });
    }
}
