<?php

namespace Tests\Feature;

use App\Enums\ActivityAction;
use App\Enums\InventoryMovementType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\InventoryService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogApiTest extends TestCase
{
    use RefreshDatabase;

    private int $productNumber = 0;

    public function test_activity_feed_is_store_scoped_filterable_and_requires_report_permission(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $otherStore = $this->createStore('north');
        $manager = $this->createStaffUser('manager', $store);
        $otherManager = $this->createStaffUser('manager', $otherStore);
        $activity = app(ActivityLogService::class);

        $activity->record(
            $store,
            $manager,
            ActivityAction::PosSaleRecorded,
            'pos_sale',
            10,
            ['total' => '12.50'],
        );
        $activity->record(
            $store,
            $manager,
            ActivityAction::CashRegisterShiftOpened,
            'cash_register_shift',
            20,
            ['opening_cash' => '50.00'],
        );
        $activity->record(
            $otherStore,
            $otherManager,
            ActivityAction::PosSaleRecorded,
            'pos_sale',
            30,
            ['total' => '999.00'],
        );
        $token = $manager->createToken('manager')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/activity";

        $this->withToken($token)
            ->getJson("{$path}?action=pos.sale.recorded&actor_id={$manager->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', ActivityAction::PosSaleRecorded->value)
            ->assertJsonPath('data.0.actor.id', $manager->id)
            ->assertJsonPath('data.0.subject.type', 'pos_sale')
            ->assertJsonPath('data.0.metadata.total', '12.50');

        $this->withToken($token)
            ->getJson($path)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['total' => '999.00']);

        $this->app['auth']->forgetGuards();
        $attendant = $this->createStaffUser('attendant', $store);
        $attendantToken = $attendant->createToken('attendant')->plainTextToken;
        $this->withToken($attendantToken)
            ->getJson($path)
            ->assertForbidden();

        $this->assertDatabaseCount('activity_logs', 3);
    }

    public function test_employee_inventory_and_store_offer_changes_are_logged_with_safe_metadata(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $manager = $this->createStaffUser('manager', $store);
        $employee = User::factory()->create();
        $offer = $this->createOffer($store, 'Product One');
        $newProduct = $this->createProduct('Product Two');
        $token = $manager->createToken('manager')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/v1/stores/{$store->slug}/employees/{$employee->id}/roles", [
                'roles' => ['attendant'],
            ])
            ->assertOk();

        $this->withToken($token)
            ->postJson("/api/v1/stores/{$store->slug}/inventory/{$offer->id}/movements", [
                'type' => InventoryMovementType::Receipt->value,
                'quantity_delta' => '5.000',
            ])
            ->assertCreated();

        $this->withToken($token)
            ->patchJson("/api/v1/stores/{$store->slug}/inventory/{$offer->id}/threshold", [
                'low_stock_threshold' => '2.000',
            ])
            ->assertOk();

        $this->withToken($token)
            ->postJson("/api/v1/stores/{$store->slug}/catalog/offers", [
                'product_id' => $newProduct->id,
                'price' => '3.50',
            ])
            ->assertCreated();

        $createdOffer = StoreProduct::query()
            ->where('store_id', $store->id)
            ->where('product_id', $newProduct->id)
            ->firstOrFail();

        $this->withToken($token)
            ->patchJson("/api/v1/stores/{$store->slug}/catalog/offers/{$createdOffer->id}", [
                'price' => '4.00',
            ])
            ->assertOk();

        $logs = ActivityLog::query()->where('store_id', $store->id)->orderBy('id')->get();

        $this->assertSame([
            ActivityAction::EmployeeRolesUpdated,
            ActivityAction::InventoryMovementRecorded,
            ActivityAction::InventoryThresholdUpdated,
            ActivityAction::CatalogOfferCreated,
            ActivityAction::CatalogOfferUpdated,
        ], $logs->pluck('action')->all());
        $this->assertSame([], $logs[0]->metadata['previous_roles']);
        $this->assertSame(['attendant'], $logs[0]->metadata['new_roles']);
        $this->assertSame('5.000', $logs[1]->metadata['quantity_delta']);
        $this->assertSame('2.000', $logs[2]->metadata['low_stock_threshold']);
        $this->assertSame('3.50', $logs[3]->metadata['price']);
        $this->assertSame('3.50', $logs[4]->metadata['changes']['price']['from']);
        $this->assertSame('4.00', $logs[4]->metadata['changes']['price']['to']);
        $this->assertArrayNotHasKey('reason', $logs[1]->metadata);
    }

    public function test_order_pos_and_cash_register_operations_are_logged(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $cashier = $this->createStaffUser('attendant', $store);
        $offer = $this->createOffer($store, 'Product One');
        app(InventoryService::class)->recordMovement(
            $offer,
            InventoryMovementType::Receipt,
            '3.000',
            reference: 'seed-stock',
        );
        $customer = User::factory()->create();
        $order = Order::create([
            'store_id' => $store->id,
            'user_id' => $customer->id,
            'status' => 'confirmed',
            'fulfillment_method' => 'pickup',
            'payment_status' => PaymentStatus::Paid,
            'payment_method' => 'simulated',
            'subtotal' => '2.50',
            'delivery_fee' => '0.00',
            'total' => '2.50',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'store_product_id' => $offer->id,
            'product_id' => $offer->product_id,
            'product_name' => $offer->product->name,
            'product_sku' => $offer->product->sku,
            'unit' => $offer->product->unit,
            'quantity' => '1.000',
            'unit_price' => '2.50',
            'line_total' => '2.50',
        ]);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $shiftPath = "/api/v1/stores/{$store->slug}/cash-register-shifts";

        $this->withToken($token)
            ->postJson($shiftPath, ['opening_cash' => '10.00'])
            ->assertCreated();

        $sale = $this->withToken($token)
            ->postJson("/api/v1/stores/{$store->slug}/pos/sales", [
                'payment_method' => PaymentMethod::Cash->value,
                'cash_received' => '3.00',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '1.000']],
            ])
            ->assertCreated();
        $shiftId = $sale->json('data.cash_register_shift_id');

        $this->withToken($token)
            ->postJson("{$shiftPath}/{$shiftId}/movements", [
                'type' => 'cash_in',
                'amount' => '1.00',
                'reason' => 'Additional change',
            ])
            ->assertCreated();

        $this->withToken($token)
            ->postJson("{$shiftPath}/{$shiftId}/close", ['closing_cash' => '13.50'])
            ->assertOk();

        $this->withToken($token)
            ->patchJson("/api/v1/stores/{$store->slug}/orders/{$order->id}/status", [
                'status' => 'preparing',
            ])
            ->assertOk();

        $logs = ActivityLog::query()->where('store_id', $store->id)->orderBy('id')->get();

        $this->assertSame([
            ActivityAction::CashRegisterShiftOpened,
            ActivityAction::PosSaleRecorded,
            ActivityAction::CashRegisterMovementRecorded,
            ActivityAction::CashRegisterShiftClosed,
            ActivityAction::OrderStatusUpdated,
        ], $logs->pluck('action')->all());
        $this->assertSame('2.50', $logs[1]->metadata['total']);
        $this->assertSame('1.00', $logs[2]->metadata['amount']);
        $this->assertSame('13.50', $logs[3]->metadata['closing_cash']);
        $this->assertSame('preparing', $logs[4]->metadata['to_status']);
        $this->assertSame($cashier->id, $logs[4]->actor_id);
    }

    private function createStore(string $slug): Store
    {
        return Store::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => true,
        ]);
    }

    private function createOffer(Store $store, string $name): StoreProduct
    {
        $product = $this->createProduct($name);

        return StoreProduct::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => '2.50',
            'is_active' => true,
        ]);
    }

    private function createProduct(string $name): Product
    {
        $number = ++$this->productNumber;
        $category = Category::create([
            'name' => 'Category '.$number,
            'slug' => 'category-'.$number,
            'is_active' => true,
        ]);

        return Product::create([
            'category_id' => $category->id,
            'sku' => sprintf('SKU-%04d', $number),
            'name' => $name,
            'slug' => 'product-'.$number,
            'unit' => 'unit',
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
}
