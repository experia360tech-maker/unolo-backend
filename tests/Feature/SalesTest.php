<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private const C = '/api/v1/product-categories';

    private const P = '/api/v1/products';

    private const O = '/api/v1/orders';

    private const R = '/api/v1/reports/sales?from=2026-12-17&to=2026-12-17';

    private int $client;

    private User $admin;

    private User $manager;

    private User $employee;

    private User $other;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-16 18:31:00', 'UTC'));
        foreach (['admin' => 'admin', 'manager' => 'manager', 'employee' => 'employee', 'other' => 'employee', 'external' => 'admin'] as $key => $role) {
            $this->$key = User::create(['name' => $key, 'role' => $role, 'email' => $key.'@example.test', 'password' => 'testpassword', 'is_active' => true]);
        }
        $this->employee->employee()->create(['employee_code' => 'ST', 'manager_id' => $this->manager->id]);
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->external->save();
        $this->client = Client::create(['name' => 'Shop', 'owner_id' => $this->employee->id, 'created_by' => $this->manager->id])->id;
    }

    private function catalog(): array
    {
        $c = $this->actingAs($this->admin)->postJson(self::C, ['name' => 'Food'])->assertCreated()->json('id');
        $p = $this->postJson(self::P, ['category_id' => $c, 'sku' => 'A', 'name' => 'Rice', 'price_paise' => 1005, 'max_discount_percent' => 10])->assertCreated()->json('id');

        return [$c, $p];
    }

    private function order(int $p): array
    {
        return ['client_id' => $this->client, 'reference' => 'ORD1', 'items' => [['product_id' => $p, 'quantity' => 3, 'discount_percent' => 10]]];
    }

    public function test_catalog_access_and_availability(): void
    {
        $this->getJson(self::P)->assertUnauthorized();
        [$c,$p] = $this->catalog();
        $this->postJson(self::C, ['name' => 'Food'])->assertJsonValidationErrors('name');
        $this->patchJson(self::P."/$p", ['price_paise' => 0, 'max_discount_percent' => 101])->assertJsonValidationErrors(['price_paise', 'max_discount_percent']);
        $this->patchJson(self::C."/$c", ['is_active' => false])->assertOk();
        $this->actingAs($this->employee)->getJson(self::P."?category_id=$c")->assertJsonPath('total', 1);
        $this->postJson(self::O, $this->order($p))->assertUnprocessable();
        $this->postJson(self::C, ['name' => 'Test'])->assertForbidden();
        $this->actingAs($this->manager)->patchJson(self::P."/$p", ['price_paise' => 1])->assertForbidden();
        $this->actingAs($this->external)->getJson(self::P)->assertJsonPath('total', 0);
        $this->patchJson(self::P."/$p", ['price_paise' => 1])->assertNotFound();
        $this->postJson(self::P, ['category_id' => $c, 'name' => 'Rice', 'sku' => 'X', 'price_paise' => 100])->assertJsonValidationErrors('category_id');
    }

    public function test_validation_and_atomic_booking(): void
    {
        [$c,$p] = $this->catalog();
        $order = $this->order($p);
        foreach ([['quantity' => 0], ['discount_percent' => 11], ['price_paise' => 1], ['product_id' => 999]] as $invalid) {
            $this->postJson(self::O, ['items' => [$invalid + $order['items'][0]]] + $order)->assertUnprocessable();
        }
        $this->postJson(self::O, ['items' => [$order['items'][0], $order['items'][0]]] + $order)->assertUnprocessable();
        $this->assertDatabaseCount('sales_orders', 0);
        $order['items'][] = ['product_id' => $this->postJson(self::P, ['category_id' => $c, 'name' => 'Oil', 'sku' => 'B', 'price_paise' => 150])->json('id'), 'quantity' => 2];
        $id = $this->actingAs($this->manager)->postJson(self::O, $order + ['total_paise' => 1])->assertCreated()
            ->assertJsonPath('total_paise', 3013)->assertJsonPath('discount_paise', 302)->assertJsonPath('user_id', $this->employee->id)
            ->assertJsonPath('booked_by', $this->manager->id)->json('id');
        $this->postJson(self::O, $order)->assertConflict();
        $this->actingAs($this->admin)->patchJson(self::P."/$p", ['price_paise' => 2000, 'is_active' => false])->assertOk();
        $this->getJson(self::O."/$id")->assertJsonPath('items.0.price_paise', 1005);
        $this->postJson(self::O, ['reference' => 'new'] + $order)->assertUnprocessable();
        $this->assertDatabaseCount('sales_orders', 1);
    }

    public function test_payment_states_and_sales_report(): void
    {
        [,$p] = $this->catalog();
        $id = $this->actingAs($this->employee)->postJson(self::O, $this->order($p))->assertCreated()->assertJsonPath('payment_status', 'unpaid')->json('id');
        $path = self::O."/$id/payments";
        $payment = ['amount_paise' => 1000, 'method' => 'upi', 'reference' => 'A'];
        $this->postJson($path, ['amount_paise' => 0] + $payment)->assertUnprocessable();
        $this->postJson($path, $payment)->assertCreated()->assertJsonPath('order.payment_status', 'partial')->assertJsonPath('order.balance_paise', 1713);
        $this->postJson($path, $payment)->assertConflict();
        $this->postJson($path, ['amount_paise' => 1714, 'reference' => 'B'] + $payment)->assertConflict();
        $this->actingAs($this->manager)->getJson(self::R)->assertJsonPath('totals.order_count', 1)->assertJsonPath('totals.balance_paise', 1713)
            ->assertJsonPath('employees.data.0.user_id', $this->employee->id);
        $this->postJson($path, ['amount_paise' => 1713, 'reference' => 'B'] + $payment)->assertCreated()->assertJsonPath('order.payment_status', 'paid');
        $this->postJson($path, ['reference' => 'C'] + $payment)->assertConflict();
        $this->getJson(self::O."/$id")->assertJsonCount(2, 'payments')->assertJsonPath('payments.1.collected_by', $this->manager->id);
        $this->getJson(self::R)->assertJsonPath('totals.paid_paise', 2713);
        $this->getJson('/api/v1/reports/sales?from=2026-12-16&to=2026-12-16')->assertJsonPath('totals.order_count', 0);
        $this->assertDatabaseCount('client_activities', 3);
    }

    public function test_unrelated_users_cannot_access_sales(): void
    {
        [,$p] = $this->catalog();
        $order = $this->order($p);
        $id = $this->postJson(self::O, $order)->assertCreated()->json('id');
        foreach ([$this->other, $this->external] as $actor) {
            $this->actingAs($actor)->getJson(self::O)->assertJsonPath('total', 0);
            $this->getJson(self::O."/$id")->assertNotFound();
            $this->postJson(self::O, $order)->assertNotFound();
            $this->postJson(self::O."/$id/payments", ['reference' => 'A', 'amount_paise' => 1, 'method' => 'cash'])->assertNotFound();
            $this->getJson(self::R)->assertJsonPath('totals.order_count',0);
        }
        $this->assertDatabaseCount('order_payments',0);
    }
}
