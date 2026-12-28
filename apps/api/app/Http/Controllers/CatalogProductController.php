<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class CatalogProductController extends Controller
{
    public function index(Request $request, Store $store): AnonymousResourceCollection
    {
        abort_unless($store->is_active, 404);

        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'category' => ['sometimes', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $products = Product::query()
            ->listedAt($store)
            ->with([
                'category:id,name,slug,is_active',
                'storeProducts' => fn (HasMany $offers) => $offers
                    ->where('store_products.store_id', $store->id)
                    ->where('store_products.is_active', true),
            ])
            ->when(
                $filters['search'] ?? null,
                fn (Builder $query, string $search) => $query->where(
                    fn (Builder $products) => $products
                        ->whereLike('name', "%{$search}%")
                        ->orWhereLike('sku', "%{$search}%"),
                ),
            )
            ->when(
                $filters['category'] ?? null,
                fn (Builder $query, string $slug) => $query->whereHas(
                    'category',
                    fn (Builder $category) => $category->where('slug', $slug),
                ),
            )
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 12)
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function show(Store $store, string $product): JsonResource
    {
        abort_unless($store->is_active, 404);

        $product = Product::query()
            ->listedAt($store)
            ->with([
                'category:id,name,slug,is_active',
                'storeProducts' => fn (HasMany $offers) => $offers
                    ->where('store_products.store_id', $store->id)
                    ->where('store_products.is_active', true),
            ])
            ->where('slug', $product)
            ->firstOrFail();

        return new ProductResource($product);
    }
}
