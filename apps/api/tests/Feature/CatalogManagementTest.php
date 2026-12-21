<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_global_catalog_administrators_can_manage_shared_categories_and_products(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $manager = $this->createStaffUser('manager', $store);
        $administrator = $this->createStaffUser('administrator');
        $this->assertFalse($manager->hasPermissionTo('catalog.manage'));
        $this->assertTrue($manager->hasPermissionTo('catalog.manage', $store));
        $this->assertTrue($administrator->hasPermissionTo('catalog.manage'));
        $managerToken = $manager->createToken('manager')->plainTextToken;
        $administratorToken = $administrator->createToken('administrator')->plainTextToken;

        $this->withToken($managerToken)
            ->postJson('/api/v1/admin/categories', [
                'name' => 'Produce',
                'slug' => 'produce',
            ])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $categoryResponse = $this->withToken($administratorToken)
            ->postJson('/api/v1/admin/categories', [
                'name' => 'Produce',
                'slug' => 'produce',
                'description' => 'Fresh fruit and vegetables',
            ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'produce')
            ->assertJsonPath('data.is_active', true);
        $categoryId = $categoryResponse->json('data.id');

        $this->withToken($administratorToken)
            ->postJson('/api/v1/admin/products', [
                'category_id' => $categoryId,
                'sku' => 'BAN-0001',
                'name' => 'Banana prata',
                'slug' => 'banana-prata',
                'unit' => '1 kg',
                'price' => '1.00',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price');

        $productResponse = $this->withToken($administratorToken)
            ->postJson('/api/v1/admin/products', [
                'category_id' => $categoryId,
                'sku' => 'BAN-0001',
                'name' => 'Banana prata',
                'slug' => 'banana-prata',
                'description' => 'Fresh bananas',
                'unit' => '1 kg',
            ])
            ->assertCreated()
            ->assertJsonPath('data.category.slug', 'produce')
            ->assertJsonPath('data.is_active', true);
        $productId = $productResponse->json('data.id');

        $this->withToken($administratorToken)
            ->patchJson("/api/v1/admin/products/{$productId}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product');

        $this->app['auth']->forgetGuards();
        $this->withToken($managerToken)
            ->patchJson("/api/v1/admin/products/{$productId}", [
                'name' => 'Renamed banana',
            ])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($administratorToken)
            ->patchJson("/api/v1/admin/products/{$productId}", [
                'name' => 'Banana prata selecionada',
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Banana prata selecionada')
            ->assertJsonPath('data.is_active', false);

        $this->withToken($administratorToken)
            ->patchJson("/api/v1/admin/categories/{$categoryId}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category');

        $this->withToken($administratorToken)
            ->patchJson("/api/v1/admin/categories/{$categoryId}", [
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_store_staff_can_manage_only_local_offer_prices_and_availability(): void
    {
        $this->seed(AccessControlSeeder::class);
        $firstStore = $this->createStore('central');
        $secondStore = $this->createStore('north');
        $product = $this->createProduct();
        $firstManager = $this->createStaffUser('manager', $firstStore);
        $secondManager = $this->createStaffUser('manager', $secondStore);
        $firstToken = $firstManager->createToken('first-store')->plainTextToken;
        $secondToken = $secondManager->createToken('second-store')->plainTextToken;

        $firstOfferResponse = $this->withToken($firstToken)
            ->postJson("/api/v1/stores/{$firstStore->slug}/catalog/offers", [
                'product_id' => $product->id,
                'price' => '1.5',
            ])
            ->assertCreated()
            ->assertJsonPath('data.price', '1.50')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.product.name', $product->name);
        $firstOfferId = $firstOfferResponse->json('data.id');

        $this->app['auth']->forgetGuards();
        $secondOfferResponse = $this->withToken($secondToken)
            ->postJson("/api/v1/stores/{$secondStore->slug}/catalog/offers", [
                'product_id' => $product->id,
                'price' => '2.00',
            ])
            ->assertCreated();
        $secondOfferId = $secondOfferResponse->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($firstToken)
            ->patchJson("/api/v1/stores/{$firstStore->slug}/catalog/offers/{$firstOfferId}", [
                'price' => '1.75',
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.price', '1.75')
            ->assertJsonPath('data.is_active', false);

        $this->withToken($firstToken)
            ->patchJson("/api/v1/stores/{$firstStore->slug}/catalog/offers/{$secondOfferId}", [
                'price' => '0.99',
            ])
            ->assertNotFound();

        $this->withToken($firstToken)
            ->getJson("/api/v1/stores/{$firstStore->slug}/catalog/offers")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.price', '1.75');

        $this->assertDatabaseHas('store_products', [
            'id' => $secondOfferId,
            'price' => '2.00',
            'is_active' => true,
        ]);
        $this->assertSame($product->name, $product->fresh()->name);
    }

    public function test_store_offer_rejects_invalid_prices_duplicate_products_and_empty_updates(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $product = $this->createProduct();
        $manager = $this->createStaffUser('manager', $store);
        $token = $manager->createToken('manager')->plainTextToken;
        $path = "/api/v1/stores/{$store->slug}/catalog/offers";

        $this->withToken($token)
            ->postJson($path, [
                'product_id' => $product->id,
                'price' => '1.00',
                'store_id' => $store->id + 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('store_id');

        foreach (['0', '0.00', '1.234', '100000000.00'] as $invalidPrice) {
            $this->withToken($token)
                ->postJson($path, [
                    'product_id' => $product->id,
                    'price' => $invalidPrice,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('price');
        }

        $offerResponse = $this->withToken($token)
            ->postJson($path, [
                'product_id' => $product->id,
                'price' => '0.1',
            ])
            ->assertCreated();
        $offerId = $offerResponse->json('data.id');

        $this->withToken($token)
            ->patchJson("{$path}/{$offerId}", [
                'product_id' => $product->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_id');

        $this->withToken($token)
            ->postJson($path, [
                'product_id' => $product->id,
                'price' => '1.00',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_id');

        $this->withToken($token)
            ->patchJson("{$path}/{$offerId}", [])
            ->assertUnprocessable();

        $this->assertDatabaseCount('store_products', 1);
    }

    public function test_store_scoped_catalog_permission_cannot_list_or_change_global_master_data(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $manager = $this->createStaffUser('manager', $store);
        $token = $manager->createToken('manager')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/admin/products')
            ->assertForbidden();

        $this->withToken($token)
            ->getJson('/api/v1/admin/categories')
            ->assertForbidden();
    }

    private function createStore(string $slug): Store
    {
        return Store::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => true,
        ]);
    }

    private function createProduct(): Product
    {
        $category = Category::create([
            'name' => 'Produce',
            'slug' => 'produce',
            'is_active' => true,
        ]);

        return Product::create([
            'category_id' => $category->id,
            'sku' => 'BAN-0001',
            'name' => 'Banana prata',
            'slug' => 'banana-prata',
            'unit' => '1 kg',
            'is_active' => true,
        ]);
    }

    private function createStaffUser(string $roleSlug, ?Store $store = null): User
    {
        $user = User::factory()->create();
        $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
        $user->roles()->attach($role->id, ['store_id' => $store?->id]);

        return $user;
    }
}
