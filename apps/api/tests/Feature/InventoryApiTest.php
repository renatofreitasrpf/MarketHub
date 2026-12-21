<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\StoreInventory;
use App\Models\StoreProduct;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryApiTest extends TestCase
{
    use RefreshDatabase;

    private int $productNumber = 0;

    public function test_inventory_listing_requires_store_permission_and_never_exposes_another_stores_balance(): void
    {
        $this->seed(AccessControlSeeder::class);

        $store = $this->createStore('central');
        $otherStore = $this->createStore('north');
        $storeProduct = $this->createStoreProduct($store);
        $uninitializedProduct = $this->createStoreProduct($store);
        $otherStoreProduct = $this->createStoreProduct($otherStore);
        StoreInventory::create([
            'store_product_id' => $storeProduct->id,
            'on_hand' => '2.500',
            'low_stock_threshold' => '5.000',
        ]);
        StoreInventory::create([
            'store_product_id' => $otherStoreProduct->id,
            'on_hand' => '50.000',
            'low_stock_threshold' => '1.000',
        ]);
        $stockkeeper = $this->createStaffUser('stockkeeper', $store);

        $this->getJson("/api/v1/stores/{$store->slug}/inventory?low_stock=1")
            ->assertUnauthorized();

        $this->withToken($stockkeeper->createToken('stockkeeper')->plainTextToken)
            ->getJson("/api/v1/stores/{$store->slug}/inventory?low_stock=1")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.store_product_id', $storeProduct->id)
            ->assertJsonPath('data.0.on_hand', '2.500')
            ->assertJsonPath('data.0.is_low_stock', true)
            ->assertJsonPath('data.1.store_product_id', $uninitializedProduct->id)
            ->assertJsonPath('data.1.on_hand', '0.000')
            ->assertJsonPath('data.1.is_low_stock', true)
            ->assertJsonMissing(['on_hand' => '50.000']);
    }

    public function test_employees_without_inventory_permission_cannot_view_stock(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $attendant = $this->createStaffUser('attendant', $store);

        $this->withToken($attendant->createToken('attendant')->plainTextToken)
            ->getJson("/api/v1/stores/{$store->slug}/inventory")
            ->assertForbidden();
    }

    public function test_staff_can_record_movements_and_read_filtered_audit_history(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $storeProduct = $this->createStoreProduct($store);
        $stockkeeper = $this->createStaffUser('stockkeeper', $store);
        $token = $stockkeeper->createToken('stockkeeper')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/inventory/{$storeProduct->id}/movements";

        $this->withToken($token)
            ->postJson($path, [
                'type' => InventoryMovementType::Receipt->value,
                'quantity_delta' => '5.000',
                'reference' => 'PO-1001',
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'receipt')
            ->assertJsonPath('data.quantity_delta', '5.000')
            ->assertJsonPath('data.balance_after', '5.000')
            ->assertJsonPath('data.user.id', $stockkeeper->id);

        $this->withToken($token)
            ->postJson($path, [
                'type' => InventoryMovementType::Sale->value,
                'quantity_delta' => '-1.250',
            ])
            ->assertCreated()
            ->assertJsonPath('data.balance_after', '3.750');

        $this->withToken($token)
            ->getJson("/api/v1/stores/{$store->slug}/inventory/movements?type=receipt")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', 'PO-1001')
            ->assertJsonPath('data.0.product.name', $storeProduct->product->name);

        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_movement_validation_and_insufficient_stock_return_client_errors_without_partial_changes(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $storeProduct = $this->createStoreProduct($store);
        $stockkeeper = $this->createStaffUser('stockkeeper', $store);
        $token = $stockkeeper->createToken('stockkeeper')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/inventory/{$storeProduct->id}/movements";

        $this->withToken($token)
            ->postJson($path, [
                'type' => InventoryMovementType::Sale->value,
                'quantity_delta' => '1.000',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity_delta');

        $this->withToken($token)
            ->postJson($path, [
                'type' => InventoryMovementType::Adjustment->value,
                'quantity_delta' => '1.000',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->withToken($token)
            ->postJson($path, [
                'type' => InventoryMovementType::Sale->value,
                'quantity_delta' => '-0.001',
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'The movement would result in negative stock.');

        $this->assertDatabaseCount('store_inventories', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_employee_cannot_change_or_read_inventory_for_another_store(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $otherStore = $this->createStore('north');
        $otherStoreProduct = $this->createStoreProduct($otherStore);
        $stockkeeper = $this->createStaffUser('stockkeeper', $store);
        $token = $stockkeeper->createToken('stockkeeper')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/v1/stores/{$store->slug}/inventory/{$otherStoreProduct->id}/movements", [
                'type' => InventoryMovementType::Receipt->value,
                'quantity_delta' => '10.000',
            ])
            ->assertNotFound();

        $this->withToken($token)
            ->patchJson("/api/v1/stores/{$store->slug}/inventory/{$otherStoreProduct->id}/threshold", [
                'low_stock_threshold' => '1.000',
            ])
            ->assertNotFound();

        $this->withToken($token)
            ->getJson("/api/v1/stores/{$store->slug}/inventory/movements")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_staff_can_set_a_low_stock_threshold_with_exact_decimal_precision(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $storeProduct = $this->createStoreProduct($store);
        $stockkeeper = $this->createStaffUser('stockkeeper', $store);
        $token = $stockkeeper->createToken('stockkeeper')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/inventory/{$storeProduct->id}/threshold";

        $this->withToken($token)
            ->patchJson($path, ['low_stock_threshold' => '3.125'])
            ->assertOk()
            ->assertJsonPath('data.store_product_id', $storeProduct->id)
            ->assertJsonPath('data.on_hand', '0.000')
            ->assertJsonPath('data.low_stock_threshold', '3.125')
            ->assertJsonPath('data.is_low_stock', true);

        $this->withToken($token)
            ->patchJson($path, ['low_stock_threshold' => '-1.000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('low_stock_threshold');

        $this->assertDatabaseHas('store_inventories', [
            'store_product_id' => $storeProduct->id,
            'on_hand' => '0.000',
            'low_stock_threshold' => '3.125',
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

    private function createStoreProduct(Store $store): StoreProduct
    {
        $number = ++$this->productNumber;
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

    private function createStaffUser(string $roleSlug, Store $store): User
    {
        $user = User::factory()->create();
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        $user->roles()->attach($role->id, ['store_id' => $store->id]);

        return $user;
    }
}
