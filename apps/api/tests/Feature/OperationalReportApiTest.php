<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\CashRegisterShift;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\StoreInventory;
use App\Models\StoreProduct;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalReportApiTest extends TestCase
{
    use RefreshDatabase;

    private int $productNumber = 0;

    private int $receiptNumber = 0;

    public function test_sales_report_aggregates_paid_online_and_pos_sales_with_store_period_and_cashier_filters(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $otherStore = $this->createStore('north');
        $offer = $this->createOffer($store);
        $otherOffer = $this->createOffer($otherStore);
        $manager = $this->createStaffUser('manager', $store);
        $cashier = $this->createStaffUser('attendant', $store);
        $otherCashier = $this->createStaffUser('attendant', $store);
        $customer = User::factory()->create();
        $today = CarbonImmutable::now()->startOfDay();

        $this->createOrder($store, $offer, $customer, '10.00', '2.000', PaymentStatus::Paid, $today);
        $this->createOrder($store, $offer, $customer, '90.00', '1.000', PaymentStatus::Refunded, $today);
        $this->createOrder($otherStore, $otherOffer, $customer, '40.00', '1.000', PaymentStatus::Paid, $today);
        $this->createPosSale($store, $cashier, $offer, '7.50', '3.000', $today);
        $this->createPosSale($store, $otherCashier, $offer, '20.00', '4.000', $today);
        $this->createPosSale($store, $cashier, $offer, '50.00', '1.000', $today->subDay());
        $token = $manager->createToken('manager')->plainTextToken;
        $basePath = "/api/v1/stores/{$store->slug}/reports";
        $period = 'from='.$today->toDateString().'&to='.$today->toDateString();

        $this->withToken($token)
            ->getJson("{$basePath}/sales?{$period}")
            ->assertOk()
            ->assertJsonPath('data.totals.transactions', 3)
            ->assertJsonPath('data.totals.revenue', '37.50')
            ->assertJsonPath('data.channels.online.transactions', 1)
            ->assertJsonPath('data.channels.online.revenue', '10.00')
            ->assertJsonPath('data.channels.pos.transactions', 2)
            ->assertJsonPath('data.channels.pos.revenue', '27.50')
            ->assertJsonPath('data.daily.0.date', $today->toDateString());

        $this->withToken($token)
            ->getJson("{$basePath}/sales?{$period}&channel=pos&cashier_id={$cashier->id}")
            ->assertOk()
            ->assertJsonPath('data.totals.transactions', 1)
            ->assertJsonPath('data.totals.revenue', '7.50')
            ->assertJsonPath('data.filters.cashier_id', $cashier->id);

        $this->withToken($token)
            ->getJson("{$basePath}/sales?from={$today->toDateString()}&to={$today->subDay()->toDateString()}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->withToken($token)
            ->getJson("{$basePath}/sales?{$period}&cashier_id={$cashier->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cashier_id');

        $this->app['auth']->forgetGuards();
        $attendantToken = $cashier->createToken('attendant')->plainTextToken;
        $this->withToken($attendantToken)
            ->getJson("{$basePath}/sales")
            ->assertForbidden();
    }

    public function test_top_products_combines_online_and_pos_items_and_inventory_report_lists_only_store_low_stock(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $otherStore = $this->createStore('north');
        $apple = $this->createOffer($store, 'Apple');
        $milk = $this->createOffer($store, 'Milk');
        $otherApple = $this->createOffer($otherStore, 'Other apple');
        $manager = $this->createStaffUser('manager', $store);
        $cashier = $this->createStaffUser('attendant', $store);
        $customer = User::factory()->create();
        $today = CarbonImmutable::now()->startOfDay();

        $this->createOrder($store, $apple, $customer, '3.75', '1.500', PaymentStatus::Paid, $today);
        $this->createOrder($store, $apple, $customer, '100.00', '100.000', PaymentStatus::Refunded, $today);
        $this->createPosSale($store, $cashier, $apple, '5.00', '2.000', $today);
        StoreInventory::create([
            'store_product_id' => $apple->id,
            'on_hand' => '1.250',
            'low_stock_threshold' => '5.000',
        ]);
        StoreInventory::create([
            'store_product_id' => $milk->id,
            'on_hand' => '10.000',
            'low_stock_threshold' => '2.000',
        ]);
        StoreInventory::create([
            'store_product_id' => $otherApple->id,
            'on_hand' => '0.000',
            'low_stock_threshold' => '10.000',
        ]);
        $token = $manager->createToken('manager')->plainTextToken;
        $basePath = "/api/v1/stores/{$store->slug}/reports";
        $period = 'from='.$today->toDateString().'&to='.$today->toDateString();

        $this->withToken($token)
            ->getJson("{$basePath}/top-products?{$period}")
            ->assertOk()
            ->assertJsonPath('data.products.0.product_id', $apple->product_id)
            ->assertJsonPath('data.products.0.quantity', '3.500')
            ->assertJsonPath('data.products.0.revenue', '8.75');

        $this->withToken($token)
            ->getJson("{$basePath}/top-products?{$period}&channel=pos&cashier_id={$cashier->id}")
            ->assertOk()
            ->assertJsonPath('data.products.0.quantity', '2.000')
            ->assertJsonPath('data.products.0.revenue', '5.00');

        $this->withToken($token)
            ->getJson("{$basePath}/inventory")
            ->assertOk()
            ->assertJsonPath('data.active_offer_count', 2)
            ->assertJsonPath('data.low_stock_count', 1)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.store_product_id', $apple->id)
            ->assertJsonPath('data.items.0.on_hand', '1.250');
    }

    private function createStore(string $slug): Store
    {
        return Store::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => true,
        ]);
    }

    private function createOffer(Store $store, ?string $name = null): StoreProduct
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
            'name' => $name ?? 'Product '.$number,
            'slug' => 'product-'.$number,
            'unit' => 'unit',
            'is_active' => true,
        ]);

        return StoreProduct::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => '2.50',
            'is_active' => true,
        ]);
    }

    private function createStaffUser(string $roleSlug, Store $store): User
    {
        $user = User::factory()->create();
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        $user->roles()->attach($role->id, ['store_id' => $store->id]);

        return $user;
    }

    private function createOrder(
        Store $store,
        StoreProduct $offer,
        User $customer,
        string $total,
        string $quantity,
        PaymentStatus $paymentStatus,
        CarbonImmutable $createdAt,
    ): Order {
        $order = Order::create([
            'store_id' => $store->id,
            'user_id' => $customer->id,
            'status' => 'confirmed',
            'fulfillment_method' => 'pickup',
            'payment_status' => $paymentStatus,
            'payment_method' => 'simulated',
            'subtotal' => $total,
            'delivery_fee' => '0.00',
            'total' => $total,
        ]);
        $order->forceFill([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ])->saveQuietly();
        OrderItem::create([
            'order_id' => $order->id,
            'store_product_id' => $offer->id,
            'product_id' => $offer->product_id,
            'product_name' => $offer->product->name,
            'product_sku' => $offer->product->sku,
            'unit' => $offer->product->unit,
            'quantity' => $quantity,
            'unit_price' => $total,
            'line_total' => $total,
        ]);

        return $order;
    }

    private function createPosSale(
        Store $store,
        User $cashier,
        StoreProduct $offer,
        string $total,
        string $quantity,
        CarbonImmutable $createdAt,
    ): PosSale {
        $shift = CashRegisterShift::create([
            'store_id' => $store->id,
            'cashier_id' => $cashier->id,
            'opening_cash' => '0.00',
            'opened_at' => $createdAt,
        ]);
        $sale = PosSale::create([
            'cash_register_shift_id' => $shift->id,
            'store_id' => $store->id,
            'cashier_id' => $cashier->id,
            'receipt_number' => sprintf('R-%05d', ++$this->receiptNumber),
            'payment_method' => 'pix',
            'currency' => 'BRL',
            'subtotal' => $total,
            'total' => $total,
        ]);
        $sale->forceFill([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ])->saveQuietly();
        PosSaleItem::create([
            'pos_sale_id' => $sale->id,
            'store_product_id' => $offer->id,
            'product_id' => $offer->product_id,
            'product_name' => $offer->product->name,
            'product_sku' => $offer->product->sku,
            'unit' => $offer->product->unit,
            'quantity' => $quantity,
            'unit_price' => $total,
            'line_total' => $total,
        ]);

        return $sale;
    }
}
