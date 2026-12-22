<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreProduct;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostgresSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_postgres_rejects_negative_store_product_prices(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This database constraint is specific to PostgreSQL.');
        }

        $category = Category::create([
            'name' => 'Produce',
            'slug' => 'produce',
            'is_active' => true,
        ]);
        $product = Product::create([
            'category_id' => $category->id,
            'sku' => 'PROD-001',
            'name' => 'Apple',
            'slug' => 'apple',
            'unit' => 'each',
            'is_active' => true,
        ]);
        $store = Store::create([
            'name' => 'Central',
            'slug' => 'central',
            'is_active' => true,
        ]);

        $this->expectException(QueryException::class);

        StoreProduct::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => '-0.01',
            'is_active' => true,
        ]);
    }
}
