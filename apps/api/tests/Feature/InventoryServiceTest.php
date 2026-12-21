<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreInventory;
use App\Models\StoreProduct;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $productNumber = 0;

    public function test_receipt_updates_stock_and_records_auditable_movement(): void
    {
        $storeProduct = $this->createStoreProduct();
        $actor = User::factory()->create();

        $movement = app(InventoryService::class)->recordMovement(
            $storeProduct,
            InventoryMovementType::Receipt,
            '12.500',
            $actor,
            reference: 'PO-1001',
        );

        $this->assertSame('12.500', $storeProduct->inventory()->firstOrFail()->on_hand);
        $this->assertSame(InventoryMovementType::Receipt, $movement->type);
        $this->assertSame('12.500', $movement->quantity_delta);
        $this->assertSame('12.500', $movement->balance_after);
        $this->assertSame($actor->id, $movement->user_id);
        $this->assertSame('PO-1001', $movement->reference);
    }

    public function test_sale_reduces_stock_and_insufficient_stock_rolls_back(): void
    {
        $storeProduct = $this->createStoreProduct();
        $service = app(InventoryService::class);

        $service->recordMovement($storeProduct, InventoryMovementType::Receipt, '2.000');
        $sale = $service->recordMovement($storeProduct, InventoryMovementType::Sale, '-0.750');

        $this->assertSame('1.250', $sale->balance_after);

        try {
            $service->recordMovement($storeProduct, InventoryMovementType::Sale, '-1.251');
            $this->fail('A sale must not reduce stock below zero.');
        } catch (InsufficientStockException) {
            $this->assertSame('1.250', $storeProduct->inventory()->firstOrFail()->on_hand);
            $this->assertSame(2, InventoryMovement::count());
        }
    }

    public function test_sale_from_an_uninitialized_inventory_does_not_leave_partial_records(): void
    {
        $storeProduct = $this->createStoreProduct();

        try {
            app(InventoryService::class)->recordMovement(
                $storeProduct,
                InventoryMovementType::Sale,
                '-0.001',
            );
            $this->fail('A sale must not create negative stock for an uninitialized offer.');
        } catch (InsufficientStockException) {
            $this->assertDatabaseCount('store_inventories', 0);
            $this->assertDatabaseCount('inventory_movements', 0);
        }
    }

    public function test_movement_sign_and_audit_reason_are_validated(): void
    {
        $storeProduct = $this->createStoreProduct();
        $service = app(InventoryService::class);

        try {
            $service->recordMovement($storeProduct, InventoryMovementType::Sale, '1.000');
            $this->fail('A sale movement must have a negative quantity delta.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('The quantity delta does not match the movement type.', $exception->getMessage());
        }

        try {
            $service->recordMovement($storeProduct, InventoryMovementType::Adjustment, '1.000');
            $this->fail('An adjustment must include an audit reason.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('This inventory movement requires a reason.', $exception->getMessage());
        }

        try {
            $service->recordMovement(
                $storeProduct,
                InventoryMovementType::Adjustment,
                '1.000',
                reason: 'Cycle count',
            );
            $this->fail('An adjustment must include the responsible user.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('This inventory movement requires an actor.', $exception->getMessage());
        }

        $this->assertSame(0, InventoryMovement::count());
        $this->assertDatabaseCount('store_inventories', 0);
    }

    public function test_manual_adjustments_require_and_record_an_actor_and_reason(): void
    {
        $storeProduct = $this->createStoreProduct();
        $actor = User::factory()->create();

        $movement = app(InventoryService::class)->recordMovement(
            $storeProduct,
            InventoryMovementType::Adjustment,
            '1.000',
            $actor,
            'Cycle count',
        );

        $this->assertSame($actor->id, $movement->user_id);
        $this->assertSame('Cycle count', $movement->reason);
        $this->assertSame('1.000', $movement->balance_after);
    }

    public function test_low_stock_threshold_is_inclusive_and_uses_decimal_precision(): void
    {
        $storeProduct = $this->createStoreProduct();
        $inventory = StoreInventory::create([
            'store_product_id' => $storeProduct->id,
            'on_hand' => '0.000',
            'low_stock_threshold' => '5.000',
        ]);
        $service = app(InventoryService::class);

        $service->recordMovement($storeProduct, InventoryMovementType::Receipt, '5.000');
        $this->assertTrue($inventory->refresh()->isLowStock());

        $service->recordMovement($storeProduct, InventoryMovementType::Receipt, '0.001');
        $this->assertFalse($inventory->refresh()->isLowStock());
    }

    public function test_stock_is_tracked_independently_for_each_store_offer(): void
    {
        $storeProduct = $this->createStoreProduct();
        $otherStore = Store::create(['name' => 'North', 'slug' => 'north']);
        $otherOffer = StoreProduct::create([
            'store_id' => $otherStore->id,
            'product_id' => $storeProduct->product_id,
            'price' => '2.00',
            'is_active' => true,
        ]);

        app(InventoryService::class)->recordMovement(
            $storeProduct,
            InventoryMovementType::Receipt,
            '10.000',
        );

        $this->assertSame('10.000', $storeProduct->inventory()->firstOrFail()->on_hand);
        $this->assertNull($otherOffer->inventory()->first());
    }

    public function test_inventory_movements_are_append_only(): void
    {
        $storeProduct = $this->createStoreProduct();
        $movement = app(InventoryService::class)->recordMovement(
            $storeProduct,
            InventoryMovementType::Receipt,
            '1.000',
        );

        try {
            $movement->update(['reference' => 'corrected']);
            $this->fail('Inventory movements must not be updated.');
        } catch (LogicException $exception) {
            $this->assertSame('Inventory movements are append-only.', $exception->getMessage());
        }

        try {
            $movement->delete();
            $this->fail('Inventory movements must not be deleted.');
        } catch (LogicException $exception) {
            $this->assertSame('Inventory movements are append-only.', $exception->getMessage());
        }

        $this->assertDatabaseCount('inventory_movements', 1);
    }

    private function createStoreProduct(): StoreProduct
    {
        $number = ++$this->productNumber;
        $store = Store::firstOrCreate(
            ['slug' => 'central'],
            ['name' => 'Central', 'is_active' => true],
        );
        $category = Category::create([
            'name' => 'Produce',
            'slug' => 'produce-'.$number,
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
            'price' => '1.00',
            'is_active' => true,
        ]);
    }
}
