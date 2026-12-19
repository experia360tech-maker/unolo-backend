<?php

namespace App\Http\Controllers\Api;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InventoryController
{
    public function warehouses(Request $request)
    {
        return DB::table('warehouses')->where('company_id', $request->user()->company_id)
            ->orderBy('name')->paginate(50);
    }

    public function createWarehouse(Request $request)
    {
        $company = $request->user()->company_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('warehouses')->where('company_id', $company)],
        ]);
        $id = DB::table('warehouses')->insertGetId($data + ['company_id' => $company]);

        return response()->json(['id' => $id] + $data, 201);
    }

    public function stock(Request $request)
    {
        $filters = $request->validate([
            'warehouse_id' => 'sometimes|integer|min:1',
            'product_id' => 'sometimes|integer|min:1',
            'low' => 'sometimes|boolean',
        ]);
        unset($filters['low']);
        $company = $request->user()->company_id;

        return DB::table('stock_balances as b')
            ->join('warehouses as w', 'w.id', '=', 'b.warehouse_id')
            ->join('products as p', 'p.id', '=', 'b.product_id')
            ->where('w.company_id', $company)->where('p.company_id', $company)
            ->where($filters)
            ->when($request->boolean('low'), fn ($q) => $q->whereColumn('b.quantity', '<=', 'b.threshold'))
            ->select('b.*', 'w.name as warehouse_name', 'p.name as product_name', 'p.sku')
            ->orderBy('b.id')->paginate(50)->withQueryString();
    }

    public function history(Request $request)
    {
        $data = $request->validate([
            'warehouse_id' => 'sometimes|integer|min:1',
            'product_id' => 'sometimes|integer|min:1',
        ]);

        return DB::table('stock_movements')->where('company_id', $request->user()->company_id)
            ->when($data['product_id'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->when($data['warehouse_id'] ?? null, fn ($q, $id) => $q->where(
                fn ($pair) => $pair->where('from_id', $id)->orWhere('to_id', $id)
            ))->orderByDesc('id')->paginate(50)->withQueryString();
    }

    public function threshold(Request $request)
    {
        $data = $request->validate([
            'warehouse_id' => 'required|integer|min:1',
            'product_id' => 'required|integer|min:1',
            'threshold' => 'present|nullable|integer|between:0,1000000000',
        ]);

        return DB::transaction(function () use ($request, $data) {
            $this->lockProduct($request->user()->company_id, $data['product_id'], [$data['warehouse_id']]);
            $key = ['warehouse_id' => $data['warehouse_id'], 'product_id' => $data['product_id']];
            DB::table('stock_balances')->updateOrInsert($key, ['threshold' => $data['threshold']]);

            return DB::table('stock_balances')->where($key)->first();
        });
    }

    public function move(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|integer|min:1',
            'from_id' => 'required_without:to_id|nullable|integer|min:1',
            'to_id' => 'required_without:from_id|nullable|integer|min:1',
            'quantity' => 'required|integer|between:1,1000000000',
            'reference' => 'required|string|max:80',
        ]);
        $from = $data['from_id'] ?? null;
        $to = $data['to_id'] ?? null;
        abort_if($from == $to, 422, 'Choose different warehouses.');
        $company = $request->user()->company_id;

        return DB::transaction(function () use ($request, $company, $data, $from, $to) {
            $this->lockProduct($company, $data['product_id'], array_filter([$from, $to]));
            $record = $data + ['company_id' => $company, 'created_by' => $request->user()->id, 'created_at' => now()];
            // Reserve the reference before changing either balance.
            try {
                $id = DB::table('stock_movements')->insertGetId($record);
            } catch (UniqueConstraintViolationException) {
                abort(409, 'Movement reference already used.');
            }
            $balances = DB::table('stock_balances')->where('product_id', $data['product_id']);
            if ($from) {
                $updated = (clone $balances)->where('warehouse_id', $from)
                    ->where('quantity', '>=', $data['quantity'])->decrement('quantity', $data['quantity']);
                abort_unless($updated, 409, 'Insufficient stock.');
            }
            if ($to) {
                if (! $balances->where('warehouse_id', $to)->increment('quantity', $data['quantity'])) {
                    DB::table('stock_balances')->insert([
                        'product_id' => $data['product_id'], 'warehouse_id' => $to, 'quantity' => $data['quantity'],
                    ]);
                }
            }

            return response()->json(['id' => $id] + $record, 201);
        });
    }

    // Serialize balance creation and changes per product, including first receipts.
    private function lockProduct(int $company, int $product, array $warehouses): void
    {
        abort_unless(DB::table('products')->where('company_id', $company)->where('id', $product)->lockForUpdate()->first(), 404);
        abort_unless(DB::table('warehouses')->where('company_id', $company)
            ->whereIn('id', $warehouses)->count() === count($warehouses), 404);
    }
}
