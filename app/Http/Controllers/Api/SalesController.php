<?php

namespace App\Http\Controllers\Api;

use App\Models\Client;
use App\Models\SalesOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesController
{
    private function filtered(Request $request, bool $report = false)
    {
        $filters = $request->validate([
            'user_id' => 'sometimes|integer|min:1',
            'client_id' => 'sometimes|integer|min:1',
            'from' => ($report ? 'required' : 'required_with:to').'|date_format:Y-m-d',
            'to' => ($report ? 'required' : 'required_with:from').'|date_format:Y-m-d|after_or_equal:from',
        ]);
        $query = SalesOrder::visibleTo($request->user());
        if (isset($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'], 'Asia/Kolkata')->utc())
                ->where('created_at', '<', Carbon::parse($filters['to'], 'Asia/Kolkata')->addDay()->utc());
            unset($filters['from'], $filters['to']);
        }

        return $query->where($filters);
    }

    public function index(Request $request)
    {
        return $this->filtered($request)->latest('id')->paginate(30)->withQueryString();
    }

    public function show(Request $request, int $id)
    {
        $order = SalesOrder::visibleTo($request->user())->findOrFail($id);
        $order->payments = DB::table('order_payments')->where('order_id', $id)->orderBy('id')->get();

        return $order;
    }

    public function report(Request $request)
    {
        $orders = $this->filtered($request, true)->toBase();
        $columns = 'count(*) as order_count, coalesce(sum(subtotal_paise),0) as subtotal_paise,
            coalesce(sum(discount_paise),0) as discount_paise, coalesce(sum(total_paise),0) as total_paise,
            coalesce(sum(paid_paise),0) as paid_paise, coalesce(sum(total_paise - paid_paise),0) as balance_paise';

        return response()->json([
            'totals' => (clone $orders)->selectRaw($columns)->first(),
            'employees' => $orders->selectRaw('user_id, '.$columns)->groupBy('user_id')->orderBy('user_id')->paginate(50)->withQueryString(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'client_id' => 'required|integer|min:1',
            'reference' => 'required|string|max:80',
            'items' => 'required|array|list|min:1|max:50',
            'items.*' => 'required|array:product_id,quantity,discount_percent',
            'items.*.product_id' => 'required|integer|min:1|distinct',
            'items.*.quantity' => 'required|integer|between:1,10000',
            'items.*.discount_percent' => 'sometimes|integer|between:0,100',
        ]);
        $actor = $request->user();

        return DB::transaction(function () use ($data, $actor) {
            $client = Client::visibleTo($actor)->lockForUpdate()->findOrFail($data['client_id']);
            abort_if(SalesOrder::where('client_id', $client->id)->where('reference', $data['reference'])->exists(), 409, 'Duplicate order reference.');
            $products = DB::table('products as p')->join('product_categories as c', 'c.id', '=', 'p.category_id')
                ->where('p.company_id', $actor->company_id)->where('c.company_id', $actor->company_id)
                ->where('p.is_active', true)->where('c.is_active', true)
                ->whereIn('p.id', array_column($data['items'], 'product_id'))->select('p.*')
                ->orderBy('p.id')->lockForUpdate()->get()->keyBy('id');
            $items = [];
            $subtotal = $discount = 0;
            foreach ($data['items'] as $i => $line) {
                $product = $products->get((int) $line['product_id']);
                if (! $product) {
                    throw ValidationException::withMessages(["items.$i.product_id" => 'Choose an active product in an active category.']);
                }
                $percent = (int) ($line['discount_percent'] ?? 0);
                if ($percent > $product->max_discount_percent) {
                    throw ValidationException::withMessages(["items.$i.discount_percent" => 'Discount exceeds the product limit.']);
                }
                $quantity = (int) $line['quantity'];
                $gross = $product->price_paise * $quantity;
                $saving = intdiv($gross * $percent + 50, 100);
                $subtotal += $gross;
                $discount += $saving;
                $items[] = [
                    'product_id' => $product->id, 'sku' => $product->sku, 'name' => $product->name,
                    'price_paise' => $product->price_paise, 'quantity' => $quantity,
                    'discount_percent' => $percent, 'discount_paise' => $saving, 'total_paise' => $gross - $saving,
                ];
            }
            $order = SalesOrder::create([
                'client_id' => $client->id, 'user_id' => $client->owner_id, 'booked_by' => $actor->id,
                'reference' => $data['reference'], 'items' => $items, 'subtotal_paise' => $subtotal,
                'discount_paise' => $discount, 'total_paise' => $subtotal - $discount,
            ]);
            $client->activity($actor, 'order_booked', $order->id);

            return response()->json($order->refresh(), 201);
        });
    }

    public function payment(Request $request, int $id)
    {
        $data = $request->validate([
            'amount_paise' => 'required|integer|between:1,500000000000000',
            'method' => 'required|in:cash,upi,card,bank_transfer,cheque',
            'reference' => 'required|string|max:80',
        ]);
        $actor = $request->user();

        return DB::transaction(function () use ($id, $actor, $data) {
            $order = SalesOrder::visibleTo($actor)->lockForUpdate()->findOrFail($id);
            abort_if(DB::table('order_payments')->where('order_id', $id)->where('reference', $data['reference'])->exists(), 409, 'Duplicate payment reference.');
            abort_if($data['amount_paise'] > $order->balance_paise, 409, 'Payment exceeds outstanding balance.');
            $payment = DB::table('order_payments')->insertGetId($data + [
                'order_id' => $id, 'collected_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $order->paid_paise += $data['amount_paise'];
            $order->save();
            Client::findOrFail($order->client_id)->activity($actor, 'payment_recorded', $payment);

            return response()->json(['payment_id' => $payment, 'order' => $order], 201);
        });
    }
}
