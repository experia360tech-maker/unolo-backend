<?php

namespace App\Http\Controllers\Api;

use App\Services\CompanyProvisioner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrganizationController
{
    public function register(Request $request, CompanyProvisioner $provisioner)
    {
        return response()->json($provisioner->create($request->all()), 201);
    }

    public function company(Request $request)
    {
        $company = DB::table('companies')->where('id', $request->user()->company_id);
        if ($request->isMethod('patch')) {
            $company->update($request->validate(['name' => 'required|string|max:160']) + ['updated_at' => now()]);
        }

        return response()->json($company->first());
    }

    public function teams(Request $request)
    {
        return DB::table('teams')->where('company_id', $request->user()->company_id)->orderBy('name')->paginate(50);
    }

    public function saveTeam(Request $request, ?int $team = null)
    {
        $company = $request->user()->company_id;
        $teams = DB::table('teams')->where('company_id', $company);
        if ($team !== null) {
            abort_unless((clone $teams)->where('id', $team)->exists(), 404);
        }
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('teams')->where('company_id', $company)->ignore($team)]]);
        $data['updated_at'] = now();
        if ($team !== null) {
            $teams->where('id', $team)->update($data);
        } else {
            $team = $teams->insertGetId($data + ['company_id' => $company, 'created_at' => now()]);
        }

        return response()->json($teams->where('id', $team)->first(), $request->isMethod('post') ? 201 : 200);
    }

    public function deleteTeam(Request $request, int $team)
    {
        abort_unless(DB::table('teams')->where('company_id', $request->user()->company_id)->where('id', $team)->delete(), 404);

        return response()->noContent();
    }
}
