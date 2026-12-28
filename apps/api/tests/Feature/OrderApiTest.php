<?php

namespace Tests\Feature;

use App\Enums\FulfillmentMethod;
use App\Enums\InventoryMovementType;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderApiTest extends TestCase
{
    use RefreshDatabase;

    private int $productNumber = 0;

    public function test_customer_checkout_uses_store_prices_rounds_each_line_and_decrements_stock(): void
    {
        $store = $this->createStore();
        $firstOffer = $this->createOffer($store, '2.50');
        $secondOffer = $this->createOffer($store, '1.99');
        $this->receiveStock($firstOffer, '5.000');
        $this->receiveStock($secondOffer, '5.000');
        $customer = User::factory()->create();
        $token = $customer->createToken('customer')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/orders";

        $this->withToken($token)
            ->postJson($path, [
                'fulfillment_method' => 'pickup',
                'coupon_percent' => 99,
                'discount_amount' => '99.00',
                'coupon_minimum_amount' => '0.00',
                'items' => [
                    ['product_id' => $firstOffer->product_id, 'quantity' => '2.000', 'price' => '0.01'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'items.0',
                'coupon_percent',
                'discount_amount',
                'coupon_minimum_amount',
            ]);

        $response = $this->withToken($token)
            ->postJson($path, [
                'fulfillment_method' => 'pickup',
                'items' => [
                    ['product_id' => $firstOffer->product_id, 'quantity' => '2.000'],
                    ['product_id' => $secondOffer->product_id, 'quantity' => '1.500'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.payment_method', 'simulated')
            ->assertJsonPath('data.fulfillment_method', 'pickup')
            ->assertJsonPath('data.delivery_fee', '0.00')
            ->assertJsonPath('data.subtotal', '7.99')
            ->assertJsonPath('data.total', '7.99')
            ->assertJsonPath('data.items.0.line_total', '5.00')
            ->assertJsonPath('data.items.0.unit_price', '2.50')
            ->assertJsonPath('data.items.1.line_total', '2.99');

        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $firstOffer->id,
            'on_hand' => '3.000',
        ]);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $secondOffer->id,
            'on_hand' => '3.500',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'store_product_id' => $firstOffer->id,
            'type' => InventoryMovementType::Sale->value,
            'quantity_delta' => '-2.000',
            'user_id' => $customer->id,
            'reference' => 'online-order:'.$response->json('data.id'),
        ]);
    }

    public function test_repeated_checkout_with_the_same_idempotency_key_returns_the_original_order(): void
    {
        $store = $this->createStore();
        $offer = $this->createOffer($store, '2.50');
        $this->receiveStock($offer, '5.000');
        $customer = User::factory()->create();
        $token = $customer->createToken('customer')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/orders";
        $key = 'd9428888-122b-4e45-a523-9f8d7c4f22be';
        $body = [
            'fulfillment_method' => 'pickup',
            'items' => [['product_id' => $offer->product_id, 'quantity' => '2']],
        ];

        $first = $this->withToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson($path, $body)
            ->assertCreated();
        $replay = $this->withToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson($path, $body)
            ->assertCreated();

        $this->assertSame($first->json('data.id'), $replay->json('data.id'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('idempotency_requests', 1);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '3.000',
        ]);
    }

    public function test_checkout_rejects_reusing_an_idempotency_key_for_a_different_payload(): void
    {
        $store = $this->createStore();
        $offer = $this->createOffer($store, '2.50');
        $this->receiveStock($offer, '5.000');
        $customer = User::factory()->create();
        $token = $customer->createToken('customer')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/orders";
        $key = 'd9428888-122b-4e45-a523-9f8d7c4f22be';

        $this->withToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson($path, [
                'fulfillment_method' => 'pickup',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertCreated();

        $this->withToken($token)
            ->withHeader('Idempotency-Key', $key)
            ->postJson($path, [
                'fulfillment_method' => 'pickup',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '2']],
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'idempotency_key_conflict');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '4.000',
        ]);
    }

    public function test_checkout_rejects_a_malformed_idempotency_key(): void
    {
        $store = $this->createStore();
        $offer = $this->createOffer($store, '2.50');
        $this->receiveStock($offer, '5.000');
        $customer = User::factory()->create();
        $token = $customer->createToken('customer')->plainTextToken;

        $this->withToken($token)
            ->withHeader('Idempotency-Key', 'not-a-uuid')
            ->postJson("/api/v1/stores/{$store->slug}/orders", [
                'fulfillment_method' => 'pickup',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $offer->id,
            'on_hand' => '5.000',
        ]);
    }

    public function test_delivery_requires_and_snapshots_the_address(): void
    {
        $store = $this->createStore();
        $offer = $this->createOffer($store, '4.25');
        $this->receiveStock($offer, '2.000');
        $customer = User::factory()->create();
        $token = $customer->createToken('customer')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/orders";

        $this->withToken($token)
            ->postJson($path, [
                'fulfillment_method' => 'delivery',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('delivery_address');

        $address = 'Rua das Flores, 123, Centro, Sao Paulo - SP';
        $response = $this->withToken($token)
            ->postJson($path, [
                'fulfillment_method' => 'delivery',
                'delivery_address' => $address,
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertCreated()
            ->assertJsonPath('data.delivery_address', $address);

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('data.id'),
            'delivery_address' => $address,
        ]);
    }

    public function test_coupon_applies_percentage_when_minimum_subtotal_is_met(): void
    {
        $store = $this->createStore();
        $offer = $this->createOffer($store, '50.00');
        $this->receiveStock($offer, '1.000');
        $customer = User::factory()->create();
        Coupon::create([
            'code' => 'MARKETHUB10',
            'percent' => 10,
            'minimum_amount' => '50.00',
            'is_active' => true,
        ]);

        $response = $this->withToken($customer->createToken('customer')->plainTextToken)
            ->postJson("/api/v1/stores/{$store->slug}/orders", [
                'fulfillment_method' => 'pickup',
                'coupon_code' => ' markethub10 ',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertCreated()
            ->assertJsonPath('data.subtotal', '50.00')
            ->assertJsonPath('data.coupon_code', 'MARKETHUB10')
            ->assertJsonPath('data.coupon_percent', 10)
            ->assertJsonPath('data.discount_amount', '5.00')
            ->assertJsonPath('data.coupon_minimum_amount', '50.00')
            ->assertJsonPath('data.total', '45.00');

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('data.id'),
            'coupon_code' => 'MARKETHUB10',
            'coupon_percent' => 10,
            'discount_amount' => '5.00',
            'coupon_minimum_amount' => '50.00',
            'total' => '45.00',
        ]);
    }

    public function test_coupon_rejects_a_subtotal_below_the_minimum(): void
    {
        $store = $this->createStore();
        $offer = $this->createOffer($store, '49.99');
        $this->receiveStock($offer, '1.000');
        $customer = User::factory()->create();
        Coupon::create([
            'code' => 'MARKETHUB10',
            'percent' => 10,
            'minimum_amount' => '50.00',
            'is_active' => true,
        ]);

        $this->withToken($customer->createToken('customer')->plainTextToken)
            ->postJson("/api/v1/stores/{$store->slug}/orders", [
                'fulfillment_method' => 'pickup',
                'coupon_code' => 'MARKETHUB10',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This coupon requires a minimum subtotal of 50.00.');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_coupon_rejects_an_unknown_or_inactive_code(): void
    {
        $store = $this->createStore();
        $offer = $this->createOffer($store, '50.00');
        $this->receiveStock($offer, '1.000');
        $customer = User::factory()->create();

        $this->withToken($customer->createToken('customer')->plainTextToken)
            ->postJson("/api/v1/stores/{$store->slug}/orders", [
                'fulfillment_method' => 'pickup',
                'coupon_code' => 'UNKNOWN',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This coupon does not exist or is not active.');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_insufficient_stock_rolls_back_the_entire_multi_item_order_and_ledger(): void
    {
        $store = $this->createStore();
        $availableOffer = $this->createOffer($store, '2.50');
        $emptyOffer = $this->createOffer($store, '3.00');
        $this->receiveStock($availableOffer, '2.000');
        $customer = User::factory()->create();

        $this->withToken($customer->createToken('customer')->plainTextToken)
            ->postJson("/api/v1/stores/{$store->slug}/orders", [
                'fulfillment_method' => 'pickup',
                'items' => [
                    ['product_id' => $availableOffer->product_id, 'quantity' => '1'],
                    ['product_id' => $emptyOffer->product_id, 'quantity' => '1'],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'There is not enough stock to complete this order.');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $availableOffer->id,
            'on_hand' => '2.000',
        ]);
        $this->assertDatabaseMissing('store_inventories', [
            'store_product_id' => $emptyOffer->id,
        ]);
    }

    public function test_unavailable_offer_is_rejected_without_creating_an_order(): void
    {
        $store = $this->createStore();
        $otherStore = $this->createStore('other-store');
        $offer = $this->createOffer($otherStore, '2.50');
        $customer = User::factory()->create();

        $this->withToken($customer->createToken('customer')->plainTextToken)
            ->postJson("/api/v1/stores/{$store->slug}/orders", [
                'fulfillment_method' => 'pickup',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertStatus(409)
            ->assertJsonPath('product_id', $offer->product_id);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_customer_can_list_their_order_history(): void
    {
        $store = $this->createStore();
        $offer = $this->createOffer($store, '2.50');
        $this->receiveStock($offer, '3.000');
        $owner = User::factory()->create();
        $order = app(OrderService::class)->placeOrder(
            $store,
            $owner,
            FulfillmentMethod::Pickup,
            null,
            [['product_id' => $offer->product_id, 'quantity' => '1']],
        );

        $this->withToken($owner->createToken('owner-history')->plainTextToken)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.status_history.0.to_status', 'confirmed');
    }

    public function test_customer_cannot_list_or_view_another_customers_order(): void
    {
        $store = $this->createStore();
        $offer = $this->createOffer($store, '2.50');
        $this->receiveStock($offer, '3.000');
        $owner = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $order = app(OrderService::class)->placeOrder(
            $store,
            $owner,
            FulfillmentMethod::Pickup,
            null,
            [['product_id' => $offer->product_id, 'quantity' => '1']],
        );
        $token = $otherCustomer->createToken('other-customer')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withToken($token)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertNotFound();
    }

    public function test_customer_checkout_rejects_an_inactive_store(): void
    {
        $store = $this->createStore();
        $store->is_active = false;
        $store->save();
        $offer = $this->createOffer($store, '2.50');
        $customer = User::factory()->create();

        $this->withToken($customer->createToken('customer')->plainTextToken)
            ->postJson("/api/v1/stores/{$store->slug}/orders", [
                'fulfillment_method' => 'pickup',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This store is not accepting orders.');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_customer_checkout_rejects_an_inactive_product_offer(): void
    {
        $store = $this->createStore();
        $offer = $this->createOffer($store, '2.50');
        $offer->is_active = false;
        $offer->save();
        $customer = User::factory()->create();

        $this->withToken($customer->createToken('customer')->plainTextToken)
            ->postJson("/api/v1/stores/{$store->slug}/orders", [
                'fulfillment_method' => 'pickup',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1']],
            ])
            ->assertStatus(409)
            ->assertJsonPath('product_id', $offer->product_id);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_checkout_requires_authentication(): void
    {
        $store = $this->createStore();

        $this->postJson("/api/v1/stores/{$store->slug}/orders", [
            'fulfillment_method' => 'pickup',
            'items' => [['product_id' => 1, 'quantity' => '1']],
        ])->assertUnauthorized();
    }

    private function createStore(string $slug = 'central'): Store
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
            'unit' => 'kg',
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
}
