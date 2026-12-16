<?php

namespace App\Http\Controllers\Api;

use App\Models\ExpensePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExpensePolicyController
{
    public function index(Request $r)
    {
        return ExpensePolicy::where('company_id', $r->user()->company_id)->orderBy('category')->get();
    }

    public function save(Request $r, ?int $id = null)
    {
        $d = $r->validate(['category' => $id === null ? 'required|string|max:80' : 'prohibited', 'claim_limit' => 'nullable|numeric|decimal:0,2|between:0.01,9999999999.99', 'daily_limit' => 'nullable|numeric|decimal:0,2|between:0.01,9999999999.99', 'vehicle_rates' => 'nullable|array|max:30', 'vehicle_rates.*' => 'required|numeric|decimal:0,2|between:0.01,9999.99', 'require_receipt' => 'sometimes|boolean', 'two_step' => 'sometimes|boolean', 'active' => 'sometimes|boolean']);
        foreach (array_keys($d['vehicle_rates'] ?? []) as $key) {
            if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/D', (string) $key)) {
                throw ValidationException::withMessages(['vehicle_rates' => 'Use lowercase vehicle keys such as bike or car.']);
            }
        }

        return DB::transaction(function () use ($r, $d, $id) {
            $company = $r->user()->company_id;
            DB::table('companies')->where('id', $company)->lockForUpdate()->first();
            $query = ExpensePolicy::where('company_id', $company);
            if ($id === null) {
                $d['category'] = mb_strtolower($d['category']);
                abort_if($query->where('category', $d['category'])->exists(), 409, 'Category already exists.');
                $policy = new ExpensePolicy;
                $policy->company_id = $company;
            } else {
                unset($d['category']);
                $policy = $query->findOrFail($id);
            }
            $policy->fill($d)->save();

            return response()->json($policy->refresh(), $id === null ? 201 : 200);
        });
    }
}
