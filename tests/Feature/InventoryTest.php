<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/inventory/';

    private User $admin;

    private User $manager;

    private User $employee;

    private User $external;

    private int $product;

    private int $a;

    private int $b;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin' => 'admin', 'manager' => 'manager', 'employee' => 'employee', 'external' => 'admin'] as $name => $role) {
            $this->$name = User::create(['name' => $name, 'email' => $name.'@example.test', 'password' => 'testpassword', 'role' => $role, 'is_active' => true]);
        }
        $this->external->company_id = DB::table('companies')->insertGetId(['name' => 'External']);
        $this->external->save();
        $company = ['company_id' => $this->admin->company_id];
        $category = DB::table('product_categories')->insertGetId($company + ['name' => 'Tools']);
        $this->product = DB::table('products')->insertGetId($company + ['category_id' => $category, 'name' => 'Hammer', 'sku' => 'H', 'price_paise' => 200]);
        $this->a = DB::table('warehouses')->insertGetId($company + ['name' => 'Central']);
        $this->b = DB::table('warehouses')->insertGetId($company + ['name' => 'West']);
    }

    private function move(string $reference, int $quantity, ?int $from, ?int $to)
    {
        return $this->postJson(self::API.'movements', [
            'reference' => $reference, 'quantity' => $quantity, 'product_id' => $this->product, 'from_id' => $from, 'to_id' => $to,
        ]);
    }

    public function test_stock_cycle_and_alerts(): void
    {
        $this->actingAs($this->admin);
        $this->postJson(self::API.'warehouses', ['name' => 'North'])->assertCreated();
        $this->postJson(self::API.'warehouses', ['name' => 'North'])->assertUnprocessable();
        $key = ['warehouse_id' => $this->a, 'product_id' => $this->product];
        $this->putJson(self::API.'threshold', $key + ['threshold' => 5])->assertOk()->assertJsonPath('quantity', 0);
        $this->move('in', 12, null, $this->a)->assertCreated();
        $this->getJson(self::API.'stock?low=1')->assertJsonPath('total', 0);
        $this->move('transfer', 7, $this->a, $this->b)->assertCreated();
        $this->move('out', 2, $this->b, null)->assertCreated();
        $this->actingAs($this->manager);
        $this->getJson(self::API.'warehouses')->assertJsonPath('total', 3);
        $this->getJson(self::API.'stock?low=1')->assertJsonPath('total', 1)->assertJsonPath('data.0.quantity', 5);
        $this->getJson(self::API.'stock?warehouse_id='.$this->b)->assertJsonPath('data.0.quantity', 5);
        $this->getJson(self::API.'movements?warehouse_id='.$this->a)->assertJsonPath('total', 2)->assertJsonPath('data.0.reference', 'transfer');
        $this->actingAs($this->admin)->putJson(self::API.'threshold', $key + ['threshold' => null])->assertJsonPath('quantity', 5);
        $this->getJson(self::API.'stock?low=1')->assertJsonPath('total', 0);
    }

    public function test_invalid_or_repeated_movements_leave_balances_unchanged(): void
    {
        $this->actingAs($this->admin);
        $this->move('in', 5, null, $this->a)->assertCreated();
        $this->move('in', 5, null, $this->a)->assertConflict();
        $this->move('bad', 6, $this->a, $this->b)->assertConflict();
        $this->move('bad', 1, $this->a, $this->a)->assertUnprocessable();
        $this->move('bad', 1, null, null)->assertUnprocessable();
        $this->move('bad', 0, $this->a, null)->assertUnprocessable();
        $this->move('bad', 1, $this->a, 99999)->assertNotFound();
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('stock_balances', 1);
        $this->assertDatabaseHas('stock_balances', ['warehouse_id' => $this->a, 'quantity' => 5]);
    }

    public function test_roles_and_company_isolation(): void
    {
        $this->getJson(self::API.'stock')->assertUnauthorized();
        $this->actingAs($this->admin);
        $this->move('in', 10, null, $this->a)->assertCreated();
        foreach ([$this->manager, $this->employee] as $actor) {
            $this->actingAs($actor);
            $this->move('out', 1, $this->a, null)->assertForbidden();
            $this->postJson(self::API.'warehouses', [])->assertForbidden();
            $this->putJson(self::API.'threshold', [])->assertForbidden();
        }
        foreach (['stock', 'movements', 'warehouses'] as $path) {
            $this->actingAs($this->employee)->getJson(self::API.$path)->assertForbidden();
            $this->actingAs($this->external)->getJson(self::API.$path)->assertJsonPath('total', 0);
        }
        $foreign = $this->postJson(self::API.'warehouses', ['name' => 'Central'])->assertCreated()->json('id');
        $this->move('foreign', 1, null, $foreign)->assertNotFound();
        $this->actingAs($this->admin);
        $this->move('transfer', 1, $this->a, $foreign)->assertNotFound();
        $this->putJson(self::API.'threshold',['warehouse_id' => $foreign, 'product_id' => $this->product, 'threshold' => 2])->assertNotFound();
        $this->assertDatabaseCount('stock_movements',1);
    }
}
