<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_listing_is_store_scoped_and_uses_store_specific_prices(): void
    {
        $store = $this->createStore('central');
        $otherStore = $this->createStore('north');
        $category = $this->createCategory('produce');
        $product = $this->createProduct($category, 'BAN-0001', 'Banana prata', 'banana-prata');
        $this->createOffer($store, $product, '6.99');
        $this->createOffer($otherStore, $product, '7.49');

        $this->getJson('/api/v1/stores/central/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', 'BAN-0001')
            ->assertJsonPath('data.0.price', '6.99')
            ->assertJsonPath('data.0.category.slug', 'produce');
    }

    public function test_product_search_category_filter_and_pagination_are_applied(): void
    {
        $store = $this->createStore('central');
        $produce = $this->createCategory('produce');
        $dairy = $this->createCategory('dairy');

        $bananaPrata = $this->createProduct($produce, 'BAN-0001', 'Banana prata', 'banana-prata');
        $bananaNanica = $this->createProduct($produce, 'BAN-0002', 'Banana nanica', 'banana-nanica');
        $milk = $this->createProduct($dairy, 'LEI-0001', 'Leite integral', 'leite-integral');

        $this->createOffer($store, $bananaPrata);
        $this->createOffer($store, $bananaNanica);
        $this->createOffer($store, $milk);

        $this->getJson('/api/v1/stores/central/products?search=banana&category=produce&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.category.slug', 'produce')
            ->assertJsonPath('data.0.category.is_active', true);
    }

    public function test_pagination_links_preserve_https_when_behind_a_tls_terminating_proxy(): void
    {
        $store = $this->createStore('central');
        $category = $this->createCategory('produce');
        $firstProduct = $this->createProduct($category, 'BAN-0001', 'Banana prata', 'banana-prata');
        $secondProduct = $this->createProduct($category, 'BAN-0002', 'Banana nanica', 'banana-nanica');
        $this->createOffer($store, $firstProduct);
        $this->createOffer($store, $secondProduct);

        $response = $this->withServerVariables(['HTTP_X_FORWARDED_PROTO' => 'https'])
            ->getJson('/api/v1/stores/central/products?per_page=1')
            ->assertOk();

        $this->assertStringStartsWith('https://', $response->json('links.first'));
        $this->assertStringStartsWith('https://', $response->json('links.next'));
    }

    public function test_only_categories_with_active_store_listings_are_public(): void
    {
        $store = $this->createStore('central');
        $listedCategory = $this->createCategory('produce');
        $unlistedCategory = $this->createCategory('dairy');
        $inactiveCategory = $this->createCategory('bakery', false);

        $listedProduct = $this->createProduct($listedCategory, 'BAN-0001', 'Banana prata', 'banana-prata');
        $inactiveOfferProduct = $this->createProduct($unlistedCategory, 'LEI-0001', 'Leite integral', 'leite-integral');
        $inactiveProduct = $this->createProduct(
            $inactiveCategory,
            'PAO-0001',
            'Pão artesanal',
            'pao-artesanal',
            false,
        );

        $this->createOffer($store, $listedProduct);
        $this->createOffer($store, $inactiveOfferProduct, '5.00', false);
        $this->createOffer($store, $inactiveProduct);

        $this->getJson('/api/v1/stores/central/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'produce')
            ->assertJsonPath('data.0.products_count', 1);

        $this->getJson('/api/v1/stores/central/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', 'BAN-0001');
    }

    public function test_product_detail_requires_an_active_listing_at_the_requested_store(): void
    {
        $store = $this->createStore('central');
        $category = $this->createCategory('produce');
        $listedProduct = $this->createProduct($category, 'BAN-0001', 'Banana prata', 'banana-prata');
        $unlistedProduct = $this->createProduct($category, 'ABA-0001', 'Abacate hass', 'abacate-hass');
        $this->createOffer($store, $listedProduct, '6.99');

        $this->getJson('/api/v1/stores/central/products/banana-prata')
            ->assertOk()
            ->assertJsonPath('data.price', '6.99')
            ->assertJsonPath('data.category.is_active', true);

        $this->getJson('/api/v1/stores/central/products/abacate-hass')
            ->assertNotFound();
    }

    public function test_inactive_stores_are_not_available_and_page_size_is_bounded(): void
    {
        $this->createStore('central');
        $this->createStore('closed', false);

        $this->getJson('/api/v1/stores/closed/products')
            ->assertNotFound();

        $this->getJson('/api/v1/stores/central/products?per_page=51')
            ->assertUnprocessable();
    }

    private function createStore(string $slug, bool $isActive = true): Store
    {
        return Store::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => $isActive,
        ]);
    }

    private function createCategory(string $slug, bool $isActive = true): Category
    {
        return Category::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => $isActive,
        ]);
    }

    private function createProduct(
        Category $category,
        string $sku,
        string $name,
        string $slug,
        bool $isActive = true,
    ): Product {
        return Product::create([
            'category_id' => $category->id,
            'sku' => $sku,
            'name' => $name,
            'slug' => $slug,
            'unit' => 'unidade',
            'is_active' => $isActive,
        ]);
    }

    private function createOffer(
        Store $store,
        Product $product,
        string $price = '1.00',
        bool $isActive = true,
    ): StoreProduct {
        return StoreProduct::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => $price,
            'is_active' => $isActive,
        ]);
    }
}
