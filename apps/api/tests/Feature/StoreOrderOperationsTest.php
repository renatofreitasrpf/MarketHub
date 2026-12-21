<?php

namespace Tests\Feature;

use App\Enums\FulfillmentMethod;
use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\StoreInventory;
use App\Models\StoreProduct;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\OrderService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreOrderOperationsTest extends TestCase
{
    use RefreshDatabase;

    private int $productNumber = 0;

    public function test_staff_can_process_orders_and_read_the_status_audit_trail(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store);
        $this->receiveStock($offer, '5.000');
        $order = $this->placeOrder($store, $offer, '1.000');
        $attendant = $this->createStaffUser('attendant', $store);
        $token = $attendant->createToken('attendant')->plainTextToken;
        $basePath = "/api/v1/stores/{$store->slug}/orders";

        $this->withToken($token)
            ->getJson($basePath)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.status', OrderStatus::Confirmed->value);

        $this->withToken($token)
            ->getJson("{$basePath}/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.status_history.0.from_status', null)
            ->assertJsonPath('data.status_history.0.to_status', OrderStatus::Confirmed->value);

        foreach ([
            OrderStatus::Preparing,
            OrderStatus::Ready,
            OrderStatus::Completed,
        ] as $status) {
            $this->withToken($token)
                ->patchJson("{$basePath}/{$order->id}/status", [
                    'status' => $status->value,
                ])
                ->assertOk()
                ->assertJsonPath('data.status', $status->value);
        }

        $this->assertDatabaseCount('order_status_histories', 4);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'actor_id' => $attendant->id,
            'from_status' => OrderStatus::Ready->value,
            'to_status' => OrderStatus::Completed->value,
        ]);

        $this->withToken($token)
            ->getJson($basePath)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withToken($token)
            ->getJson($basePath.'?status=completed')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_invalid_transitions_leave_order_stock_and_audit_unchanged(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store);
        $this->receiveStock($offer, '5.000');
        $order = $this->placeOrder($store, $offer, '1.000');
        $attendant = $this->createStaffUser('attendant', $store);

        $this->withToken($attendant->createToken('attendant')->plainTextToken)
            ->patchJson("/api/v1/stores/{$store->slug}/orders/{$order->id}/status", [
                'status' => OrderStatus::Ready->value,
            ])
            ->assertStatus(409)
            ->assertJsonPath('current_status', OrderStatus::Confirmed->value)
            ->assertJsonPath('requested_status', OrderStatus::Ready->value);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => OrderStatus::Confirmed->value,
            'payment_status' => PaymentStatus::Paid->value,
        ]);
        $this->assertDatabaseCount('order_status_histories', 1);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '4.000',
        ]);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_cancelling_a_confirmed_order_refunds_payment_and_restores_stock_once(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store);
        $this->receiveStock($offer, '5.000');
        $order = $this->placeOrder($store, $offer, '2.000');
        $attendant = $this->createStaffUser('attendant', $store);
        $token = $attendant->createToken('attendant')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/orders/{$order->id}/status";

        $this->withToken($token)
            ->patchJson($path, [
                'status' => OrderStatus::Cancelled->value,
                'note' => 'Customer changed their mind',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Cancelled->value)
            ->assertJsonPath('data.payment_status', PaymentStatus::Refunded->value)
            ->assertJsonPath('data.status_history.1.note', 'Customer changed their mind');

        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '5.000',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'store_product_id' => $offer->id,
            'user_id' => $attendant->id,
            'type' => InventoryMovementType::Return->value,
            'quantity_delta' => '2.000',
            'reference' => 'online-order:'.$order->id.':cancel',
        ]);
        $this->assertDatabaseCount('order_status_histories', 2);

        $this->withToken($token)
            ->patchJson($path, ['status' => OrderStatus::Cancelled->value])
            ->assertStatus(409);

        $this->assertDatabaseCount('inventory_movements', 3);
        $this->assertDatabaseCount('order_status_histories', 2);
    }

    public function test_orders_cannot_be_cancelled_after_preparation_begins(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store);
        $this->receiveStock($offer, '5.000');
        $order = $this->placeOrder($store, $offer, '2.000');
        $attendant = $this->createStaffUser('attendant', $store);
        $token = $attendant->createToken('attendant')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/orders/{$order->id}/status";

        $this->withToken($token)
            ->patchJson($path, ['status' => OrderStatus::Preparing->value])
            ->assertOk();

        $this->withToken($token)
            ->patchJson($path, ['status' => OrderStatus::Cancelled->value])
            ->assertStatus(409);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => OrderStatus::Preparing->value,
            'payment_status' => PaymentStatus::Paid->value,
        ]);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '3.000',
        ]);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('order_status_histories', 2);
    }

    public function test_failed_stock_restoration_rolls_back_cancellation_and_all_return_movements(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $firstOffer = $this->createOffer($store);
        $secondOffer = $this->createOffer($store);
        $this->receiveStock($firstOffer, '2.000');
        $this->receiveStock($secondOffer, '2.000');
        $order = app(OrderService::class)->placeOrder(
            $store,
            User::factory()->create(),
            FulfillmentMethod::Pickup,
            null,
            [
                ['product_id' => $firstOffer->product_id, 'quantity' => '1.000'],
                ['product_id' => $secondOffer->product_id, 'quantity' => '1.000'],
            ],
        );
        StoreInventory::query()
            ->where('store_product_id', $secondOffer->id)
            ->update(['on_hand' => '999999999.999']);
        $attendant = $this->createStaffUser('attendant', $store);

        $this->withToken($attendant->createToken('attendant')->plainTextToken)
            ->patchJson("/api/v1/stores/{$store->slug}/orders/{$order->id}/status", [
                'status' => OrderStatus::Cancelled->value,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Inventory could not be restored for this order.');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => OrderStatus::Confirmed->value,
            'payment_status' => PaymentStatus::Paid->value,
        ]);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $firstOffer->id,
            'on_hand' => '1.000',
        ]);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $secondOffer->id,
            'on_hand' => '999999999.999',
        ]);
        $this->assertDatabaseCount('inventory_movements', 4);
        $this->assertDatabaseCount('order_status_histories', 1);
    }

    public function test_staff_cannot_view_an_order_from_another_store(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $otherStore = $this->createStore('north');
        $offer = $this->createOffer($otherStore);
        $this->receiveStock($offer, '2.000');
        $order = $this->placeOrder($otherStore, $offer, '1.000');
        $attendant = $this->createStaffUser('attendant', $store);

        $this->withToken($attendant->createToken('attendant')->plainTextToken)
            ->getJson("/api/v1/stores/{$store->slug}/orders/{$order->id}")
            ->assertNotFound();
    }

    public function test_employees_without_order_permissions_cannot_view_or_manage_orders(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store);
        $this->receiveStock($offer, '2.000');
        $order = $this->placeOrder($store, $offer, '1.000');
        $stockkeeper = $this->createStaffUser('stockkeeper', $store);
        $token = $stockkeeper->createToken('stockkeeper')->plainTextToken;

        $this->withToken($token)
            ->getJson("/api/v1/stores/{$store->slug}/orders")
            ->assertForbidden();

        $this->withToken($token)
            ->patchJson("/api/v1/stores/{$store->slug}/orders/{$order->id}/status", [
                'status' => OrderStatus::Preparing->value,
            ])
            ->assertForbidden();
    }

    public function test_order_operations_require_authentication_and_validate_filters(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');

        $this->getJson("/api/v1/stores/{$store->slug}/orders")
            ->assertUnauthorized();

        $attendant = $this->createStaffUser('attendant', $store);
        $this->withToken($attendant->createToken('attendant')->plainTextToken)
            ->getJson("/api/v1/stores/{$store->slug}/orders?status=unknown")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    private function createStore(string $slug): Store
    {
        return Store::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => true,
        ]);
    }

    private function createOffer(Store $store): StoreProduct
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
            'unit' => 'kg',
            'is_active' => true,
        ]);

        return StoreProduct::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => '2.50',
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

    private function placeOrder(Store $store, StoreProduct $offer, string $quantity): Order
    {
        return app(OrderService::class)->placeOrder(
            $store,
            User::factory()->create(),
            FulfillmentMethod::Pickup,
            null,
            [['product_id' => $offer->product_id, 'quantity' => $quantity]],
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
