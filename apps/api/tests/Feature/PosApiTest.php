<?php

namespace Tests\Feature;

use App\Enums\FulfillmentMethod;
use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\User;
use App\Services\CashRegisterShiftService;
use App\Services\InventoryService;
use App\Services\OrderService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosApiTest extends TestCase
{
    use RefreshDatabase;

    private int $productNumber = 0;

    public function test_online_order_then_store_operation_then_pos_share_the_same_stock(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store, '2.50');
        $this->receiveStock($offer, '10.000');
        $customer = User::factory()->create();
        $customerToken = $customer->createToken('customer')->plainTextToken;
        $attendant = $this->createStaffUser('manager', $store);
        $this->assertTrue($attendant->hasPermissionTo('orders.manage', $store));
        $this->assertTrue($attendant->hasPermissionTo('pos.operate', $store));
        $attendantToken = $attendant->createToken('attendant')->plainTextToken;

        $order = app(OrderService::class)->placeOrder(
            $store,
            $customer,
            FulfillmentMethod::Pickup,
            null,
            [['product_id' => $offer->product_id, 'quantity' => '2.000']],
        );

        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '8.000',
        ]);

        $orderId = $order->id;
        foreach (['preparing', 'ready', 'completed'] as $status) {
            $this->withToken($attendantToken)
                ->patchJson("/api/v1/stores/{$store->slug}/orders/{$orderId}/status", [
                    'status' => $status,
                ])
                ->assertOk();
        }

        $this->withToken($attendantToken)
            ->postJson("/api/v1/stores/{$store->slug}/cash-register-shifts", [
                'opening_cash' => '100.00',
            ])
            ->assertCreated();

        $sale = $this->withToken($attendantToken)
            ->postJson("/api/v1/stores/{$store->slug}/pos/sales", [
                'payment_method' => PaymentMethod::Cash->value,
                'cash_received' => '10.00',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '3.000']],
            ])
            ->assertCreated();

        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '5.000',
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => OrderStatus::Completed->value,
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'store_product_id' => $offer->id,
            'type' => InventoryMovementType::Sale->value,
            'quantity_delta' => '-2.000',
            'reference' => 'online-order:'.$orderId,
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'store_product_id' => $offer->id,
            'type' => InventoryMovementType::Sale->value,
            'quantity_delta' => '-3.000',
            'reference' => 'pos-sale:'.$sale->json('data.id'),
        ]);

        $this->withToken($customerToken)
            ->postJson("/api/v1/stores/{$store->slug}/orders", [
                'fulfillment_method' => 'pickup',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '6.000']],
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'There is not enough stock to complete this order.');

        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '5.000',
        ]);
    }

    public function test_cashier_can_open_only_one_shift_and_read_their_current_shift(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $cashier = $this->createStaffUser('attendant', $store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/cash-register-shifts";

        $this->withToken($token)
            ->getJson("{$path}/current")
            ->assertOk()
            ->assertJsonPath('data', null);

        $response = $this->withToken($token)
            ->postJson($path, ['opening_cash' => '100'])
            ->assertCreated()
            ->assertJsonPath('data.opening_cash', '100.00');
        $shiftId = $response->json('data.id');

        $this->withToken($token)
            ->getJson("{$path}/current")
            ->assertOk()
            ->assertJsonPath('data.id', $shiftId);

        $this->withToken($token)
            ->postJson($path, ['opening_cash' => '20.00'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This cashier already has an open shift at this store.');
    }

    public function test_pos_sales_use_store_prices_and_close_shift_with_exact_cash_reconciliation(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store, '2.50');
        $this->receiveStock($offer, '5.000');
        $cashier = $this->createStaffUser('attendant', $store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $shiftPath = "/api/v1/stores/{$store->slug}/cash-register-shifts";
        $salesPath = "/api/v1/stores/{$store->slug}/pos/sales";

        $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Cash->value,
                'cash_received' => '10.00',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '2.000']],
            ])
            ->assertStatus(409);

        $this->withToken($token)
            ->postJson($shiftPath, ['opening_cash' => '100.00'])
            ->assertCreated();

        $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Cash->value,
                'cash_received' => '10.00',
                'items' => [[
                    'product_id' => $offer->product_id,
                    'quantity' => '2.000',
                    'unit_price' => '0.01',
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0');

        $cashSale = $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Cash->value,
                'cash_received' => '10.00',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '2.000']],
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', PaymentMethod::Cash->value)
            ->assertJsonPath('data.subtotal', '5.00')
            ->assertJsonPath('data.total', '5.00')
            ->assertJsonPath('data.cash_received', '10.00')
            ->assertJsonPath('data.change_due', '5.00')
            ->assertJsonPath('data.items.0.unit_price', '2.50');

        $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::DebitCard->value,
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1.000']],
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', PaymentMethod::DebitCard->value)
            ->assertJsonPath('data.cash_received', null)
            ->assertJsonPath('data.change_due', null);

        $shiftId = $cashSale->json('data.cash_register_shift_id');
        $this->withToken($token)
            ->postJson("{$shiftPath}/{$shiftId}/close", ['closing_cash' => '104.50'])
            ->assertOk()
            ->assertJsonPath('data.opening_cash', '100.00')
            ->assertJsonPath('data.expected_cash', '105.00')
            ->assertJsonPath('data.closing_cash', '104.50')
            ->assertJsonPath('data.cash_difference', '-0.50');

        $this->withToken($token)
            ->postJson("{$shiftPath}/{$shiftId}/close", ['closing_cash' => '104.50'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This cash register shift is already closed.');

        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '2.000',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'store_product_id' => $offer->id,
            'user_id' => $cashier->id,
            'type' => InventoryMovementType::Sale->value,
            'quantity_delta' => '-2.000',
            'reference' => 'pos-sale:'.$cashSale->json('data.id'),
        ]);
        $this->assertDatabaseCount('pos_sales', 2);

        $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Pix->value,
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1.000']],
            ])
            ->assertStatus(409);
    }

    public function test_cash_payment_must_cover_the_total_and_non_cash_cannot_submit_tendered_cash(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store, '3.50');
        $this->receiveStock($offer, '3.000');
        $cashier = $this->createStaffUser('attendant', $store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $shiftPath = "/api/v1/stores/{$store->slug}/cash-register-shifts";
        $salesPath = "/api/v1/stores/{$store->slug}/pos/sales";

        $this->withToken($token)
            ->postJson($shiftPath, ['opening_cash' => '0'])
            ->assertCreated();

        $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Cash->value,
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cash_received');

        $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Cash->value,
                'cash_received' => '3.49',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cash_received');

        $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Pix->value,
                'cash_received' => '3.50',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cash_received');

        $this->assertDatabaseCount('pos_sales', 0);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '3.000',
        ]);
    }

    public function test_stock_shortage_rolls_back_the_pos_sale_and_ledger(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store, '1.25');
        $this->receiveStock($offer, '1.000');
        $cashier = $this->createStaffUser('attendant', $store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $shiftPath = "/api/v1/stores/{$store->slug}/cash-register-shifts";
        $salesPath = "/api/v1/stores/{$store->slug}/pos/sales";

        $this->withToken($token)
            ->postJson($shiftPath, ['opening_cash' => '50.00'])
            ->assertCreated();

        $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::CreditCard->value,
                'items' => [['product_id' => $offer->product_id, 'quantity' => '2.000']],
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'There is not enough stock to complete this sale.');

        $this->assertDatabaseCount('pos_sales', 0);
        $this->assertDatabaseCount('pos_sale_items', 0);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '1.000',
        ]);
    }

    public function test_pos_rejects_products_not_offered_by_the_requested_store(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $otherStore = $this->createStore('north');
        $offer = $this->createOffer($otherStore, '2.50');
        $cashier = $this->createStaffUser('attendant', $store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $shiftPath = "/api/v1/stores/{$store->slug}/cash-register-shifts";
        $salesPath = "/api/v1/stores/{$store->slug}/pos/sales";

        $this->withToken($token)
            ->postJson($shiftPath, ['opening_cash' => '20.00'])
            ->assertCreated();

        $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Pix->value,
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertStatus(409)
            ->assertJsonPath('product_id', $offer->product_id);

        $this->assertDatabaseCount('pos_sales', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_only_pos_staff_can_open_shifts_and_cashiers_cannot_close_another_users_shift(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $cashier = $this->createStaffUser('attendant', $store);
        $stockkeeper = $this->createStaffUser('stockkeeper', $store);
        $shift = app(CashRegisterShiftService::class)->open($store, $cashier, '10.00');
        $stockkeeperToken = $stockkeeper->createToken('stockkeeper')->plainTextToken;

        $this->withToken($stockkeeperToken)
            ->getJson("/api/v1/stores/{$store->slug}/cash-register-shifts/current")
            ->assertForbidden();

        $this->withToken($stockkeeperToken)
            ->postJson("/api/v1/stores/{$store->slug}/cash-register-shifts", [
                'opening_cash' => '5.00',
            ])
            ->assertForbidden();

        $this->withToken($stockkeeperToken)
            ->postJson("/api/v1/stores/{$store->slug}/cash-register-shifts/{$shift->id}/close", [
                'closing_cash' => '10.00',
            ])
            ->assertForbidden();
    }

    public function test_cashier_can_close_only_their_own_shift(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $owner = $this->createStaffUser('attendant', $store);
        $otherCashier = User::factory()->create();
        $otherShift = app(CashRegisterShiftService::class)->open($store, $otherCashier, '10.00');
        $token = $owner->createToken('cashier')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/v1/stores/{$store->slug}/cash-register-shifts/{$otherShift->id}/close", [
                'closing_cash' => '10.00',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('cash_register_shifts', [
            'id' => $otherShift->id,
            'closed_at' => null,
        ]);
    }

    public function test_repeated_pos_sale_with_the_same_idempotency_key_returns_the_original_sale(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store, '2.50');
        $this->receiveStock($offer, '5.000');
        $cashier = $this->createStaffUser('attendant', $store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $shiftPath = "/api/v1/stores/{$store->slug}/cash-register-shifts";
        $salesPath = "/api/v1/stores/{$store->slug}/pos/sales";
        $key = '8f3a7f7b-d2ae-45a2-b4f8-3bde929f4310';
        $body = [
            'payment_method' => PaymentMethod::Cash->value,
            'cash_received' => '5.00',
            'items' => [['product_id' => $offer->product_id, 'quantity' => '2']],
        ];

        $this->withToken($token)
            ->postJson($shiftPath, ['opening_cash' => '20.00'])
            ->assertCreated();

        $first = $this->withToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson($salesPath, $body)
            ->assertCreated();
        $replay = $this->withToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson($salesPath, $body)
            ->assertCreated();

        $this->assertSame($first->json('data.id'), $replay->json('data.id'));
        $this->assertDatabaseCount('pos_sales', 1);
        $this->assertDatabaseCount('idempotency_requests', 1);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '3.000',
        ]);
    }

    public function test_pos_sale_rejects_reusing_an_idempotency_key_for_a_different_payload(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store, '2.50');
        $this->receiveStock($offer, '5.000');
        $cashier = $this->createStaffUser('attendant', $store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $shiftPath = "/api/v1/stores/{$store->slug}/cash-register-shifts";
        $salesPath = "/api/v1/stores/{$store->slug}/pos/sales";
        $key = '8f3a7f7b-d2ae-45a2-b4f8-3bde929f4310';

        $this->withToken($token)
            ->postJson($shiftPath, ['opening_cash' => '20.00'])
            ->assertCreated();
        $this->withToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Pix->value,
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertCreated();

        $this->withToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Pix->value,
                'items' => [['product_id' => $offer->product_id, 'quantity' => '2']],
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'idempotency_key_conflict');

        $this->assertDatabaseCount('pos_sales', 1);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '4.000',
        ]);
    }

    private function createStore(string $slug): Store
    {
        return Store::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => true,
        ]);
    }

    private function createOffer(Store $store, string $price): StoreProduct
    {
        $number = ++$this->productNumber;
        $category = Category::create([
            'name' => 'Category '.$number,
            'slug' => 'category-'.$number,
            'is_active' => true,
        ]);
        $product = Product::create([
            'category_id' => $category->id,
            'sku' => sprintf('SKU-%04d', $number),
            'name' => 'Product '.$number,
            'slug' => 'product-'.$number,
            'unit' => 'unit',
            'is_active' => true,
        ]);

        return StoreProduct::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => $price,
            'is_active' => true,
        ]);
    }

    private function receiveStock(StoreProduct $offer, string $quantity): void
    {
        app(InventoryService::class)->recordMovement(
            $offer,
            InventoryMovementType::Receipt,
            $quantity,
            reference: 'test-receipt',
        );
    }

    private function createStaffUser(string $roleSlug, Store $store): User
    {
        $user = User::factory()->create();
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        $user->roles()->attach($role->id, ['store_id' => $store->id]);

        return $user;
    }
}
