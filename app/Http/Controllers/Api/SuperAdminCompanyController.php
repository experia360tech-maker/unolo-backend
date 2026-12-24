<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class SuperAdminCompanyController
{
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
            'status' => 'nullable|in:active,suspended',
            'page' => 'sometimes|integer|min:1|max:1000000',
        ]);
        $companies = $this->companies();
        if (isset($filters['status'])) {
            $companies->where('status', $filters['status']);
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

        return DB::transaction(function () use ($request, $id, $data) {
            $company = DB::table('companies')->lockForUpdate()->find($id);
            abort_unless($company, 404);
            abort_if($company->status === $data['status'], 409, 'Company already has this status.');
            DB::table('companies')->where('id', $id)->update(['status' => $data['status'], 'updated_at' => now()]);
            DB::table('company_access_changes')->insert($data + [
                'company_id' => $id, 'super_admin_id' => $request->user()->id, 'created_at' => now(),
            ]);
            if ($data['status'] === 'suspended') {
                PersonalAccessToken::where('tokenable_type', (new User)->getMorphClass())
                    ->whereIn('tokenable_id', User::select('id')->where('company_id', $id))->delete();
            }

            return $this->show($id);
        });
    }
}
