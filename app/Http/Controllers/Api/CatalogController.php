<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CatalogController
{
    public function categories(Request $request)
    {
        return DB::table('product_categories')->where('company_id', $request->user()->company_id)
            ->orderBy('name')->orderBy('id')->paginate(50);
    }

    public function products(Request $request)
    {
        $filters = $request->validate(['category_id' => 'sometimes|integer|min:1']);

        return DB::table('products')->join('product_categories as c', 'c.id', '=', 'products.category_id')
            ->where('products.company_id', $request->user()->company_id)->where($filters)
            ->select('products.*', 'c.name as category_name', 'c.is_active as category_active')
            ->orderBy('products.name')->orderBy('products.id')->paginate(50)->withQueryString();
    }

    public function category(Request $request, ?int $id = null)
    {
        return $this->save($request, 'product_categories', $id);
    }

    public function product(Request $request, ?int $id = null)
    {
        return $this->save($request, 'products', $id);
    }

    private function save(Request $request, string $table, ?int $id)
    {
        $company = $request->user()->company_id;
        $query = DB::table($table)->where('company_id', $company);
        if ($id !== null) {
            abort_unless((clone $query)->where('id', $id)->exists(), 404);
        }
        $required = $id === null ? 'required' : 'sometimes|required';
        $rules = ['name' => "$required|string|max:120", 'is_active' => 'sometimes|boolean'];
        if ($table === 'products') {
            $rules += [
                'category_id' => [$required === 'required' ? 'required' : 'sometimes', 'integer', 'min:1', Rule::exists('product_categories', 'id')->where('company_id', $company)],
                'sku' => "$required|string|max:64",
                'price_paise' => "$required|integer|between:1,1000000000",
                'max_discount_percent' => 'sometimes|integer|between:0,100',
            ];
        }
        $key = $table === 'products' ? 'sku' : 'name';
        $rules[$key] = [...explode('|', $rules[$key]), Rule::unique($table, $key)->where('company_id', $company)->ignore($id)];
        $data = $request->validate($rules);
        abort_if(! $data, 422, 'Supply at least one catalog field.');
        $data['updated_at'] = now();
        $creating = $id === null;
        if ($creating) {
            $id = DB::table($table)->insertGetId($data + ['company_id' => $company, 'created_at' => now()]);
        } else {
            $query->where('id', $id)->update($data);
        }

        return response()->json($query->find($id), $creating ? 201 : 200);
    }
}
