<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Services\CompanyProvisioner;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class SuperAdminCompanyController
{
    public function store(Request $request, CompanyProvisioner $provisioner)
    {
        $status = $request->validate(['status' => 'sometimes|in:active,suspended'])['status'] ?? 'active';

        return DB::transaction(function () use ($request, $provisioner, $status) {
            $result = $provisioner->create($request->all());
            $id = $result['company']['id'];
            if ($status === 'suspended') {
                DB::table('companies')->where('id', $id)->update(['status' => $status]);
            }
            $result['company']['status'] = $status;

            return response()->json($result, 201)->header('Cache-Control', 'no-store');
        });
    }

    private function companies(): Builder
    {
        return DB::table('companies')->select('id', 'name', 'created_at', 'status')
            ->selectSub(DB::table('users')->selectRaw('count(*)')->whereColumn('company_id', 'companies.id'), 'accounts_count')
            ->selectSub(DB::table('users')->selectRaw('count(*)')->whereColumn('company_id', 'companies.id')->where('role', 'admin'), 'admins_count');
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:255',
            'status' => 'nullable|in:active,suspended,deleted',
            'page' => 'sometimes|integer|min:1|max:1000000',
        ]);
        $companies = $this->companies();
        if (isset($filters['status'])) {
            $companies->where('status', $filters['status']);
        } else {
            $companies->where('status', '!=', 'deleted');
        }
        if (isset($filters['search'])) {
            $term = $filters['search'];
            $companies->where(function (Builder $query) use ($term) {
                $query->whereLike('name', '%'.$term.'%')
                    ->orWhereIn('id', DB::table('users')->select('company_id')->where('role', 'admin')->where('email', $term));
            });
        }

        return $companies->orderByDesc('id')->paginate(20)->withQueryString();
    }

    public function employeeOverview(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:255',
            'company_id' => 'nullable|integer|min:1',
            'page' => 'sometimes|integer|min:1|max:1000000',
        ]);
        $companies = DB::table('companies')->where('status', '!=', 'deleted')->select('id', 'name', 'status');
        if (isset($filters['company_id'])) {
            $companies->where('id', $filters['company_id']);
        }
        if (isset($filters['search'])) {
            $companies->whereLike('name', '%'.$filters['search'].'%');
        }

        $accounts = DB::table('users')->whereColumn('company_id', 'companies.id')->selectRaw('COUNT(*)');
        $page = $companies
            ->selectSub((clone $accounts)->where('role', 'employee'), 'employees_count')
            ->selectSub((clone $accounts)->where('role', 'manager'), 'managers_count')
            ->selectSub((clone $accounts)->where('is_active', false), 'inactive_users_count')
            ->orderBy('id')->paginate(20)->withQueryString();

        return response()->json($page)->header('Cache-Control', 'no-store');
    }

    public function show(int $id)
    {
        $company = $this->companies()->find($id);
        abort_unless($company, 404);
        $company->admins = DB::table('users')->where('company_id', $id)->where('role', 'admin')
            ->orderBy('id')->get(['id', 'name', 'email', 'is_active']);
        $company->changes = DB::table('company_access_changes as changes')
            ->join('super_admins', 'super_admins.id', '=', 'changes.super_admin_id')
            ->where('changes.company_id', $id)->orderByDesc('changes.id')->limit(10)
            ->get(['changes.status', 'changes.reason', 'changes.created_at', 'super_admins.name as actor']);

        return response()->json($company)->header('Cache-Control', 'no-store');
    }

    public function status(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => 'required|in:active,suspended',
            'reason' => 'required|string|max:300',
        ]);

        return $this->transition($request, $id, $data['status']);
    }

    public function destroy(Request $request, int $id)
    {
        return $this->transition($request, $id, 'deleted');
    }

    public function restore(Request $request, int $id)
    {
        return $this->transition($request, $id, 'restored');
    }

    private function transition(Request $request, int $id, string $event)
    {
        $reason = $request->validate(['reason' => 'required|string|max:300'])['reason'];
        $status = $event === 'restored' ? 'suspended' : $event;

        return DB::transaction(function () use ($request, $id, $reason, $status, $event) {
            $company = DB::table('companies')->lockForUpdate()->find($id);
            abort_unless($company, 404);
            abort_if(($company->status === 'deleted') !== ($event === 'restored'), 409, 'Invalid company transition.');
            abort_if($company->status === $status, 409, 'Company already has this status.');
            DB::table('companies')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
            DB::table('company_access_changes')->insert([
                'status' => $event, 'reason' => $reason,
                'company_id' => $id, 'super_admin_id' => $request->user()->id, 'created_at' => now(),
            ]);
            if ($status !== 'active') {
                PersonalAccessToken::where('tokenable_type', (new User)->getMorphClass())
                    ->whereIn('tokenable_id', User::select('id')->where('company_id', $id))->delete();
            }

            return $this->show($id);
        });
    }
}
