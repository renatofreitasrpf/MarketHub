<?php

namespace App\Http\Controllers;

use App\Http\Resources\StoreProductOfferResource;
use App\Models\Store;
use App\Models\StoreProduct;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class StoreCatalogOfferController extends Controller
{
    public function index(Request $request, Store $store): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $offers = StoreProduct::query()
            ->where('store_id', $store->id)
            ->with(['product.category'])
            ->when(
                $filters['search'] ?? null,
                fn (Builder $query, string $search) => $query->whereHas(
                    'product',
                    fn (Builder $product) => $product
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%"),
                ),
            )
            ->when(
                array_key_exists('is_active', $filters),
                fn (Builder $query) => $query->where('is_active', $filters['is_active']),
            )
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return StoreProductOfferResource::collection($offers);
    }

    public function store(Request $request, Store $store): JsonResponse
    {
        $validated = $request->validate([
            'store_id' => ['prohibited'],
            'name' => ['prohibited'],
            'sku' => ['prohibited'],
            'category_id' => ['prohibited'],
            'product_id' => [
                'required',
                'integer',
                'exists:products,id',
                Rule::unique('store_products', 'product_id')->where('store_id', $store->id),
            ],
            'price' => ['required', 'string', 'regex:/^(?=.*[1-9])(?:0|[1-9][0-9]{0,7})(?:\\.[0-9]{1,2})?$/D'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $validated['is_active'] = $validated['is_active'] ?? true;
        $offer = $store->storeProducts()->create($validated);

        return StoreProductOfferResource::make($offer->load('product.category'))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        Request $request,
        Store $store,
        StoreProduct $offer,
    ): StoreProductOfferResource {
        $this->ensureOfferBelongsToStore($store, $offer);

        $validated = $request->validate([
            'product_id' => ['prohibited'],
            'store_id' => ['prohibited'],
            'name' => ['prohibited'],
            'sku' => ['prohibited'],
            'category_id' => ['prohibited'],
            'price' => [
                'sometimes',
                'required',
                'string',
                'regex:/^(?=.*[1-9])(?:0|[1-9][0-9]{0,7})(?:\\.[0-9]{1,2})?$/D',
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($validated === []) {
            throw ValidationException::withMessages([
                'price' => 'Provide a price or availability change.',
            ]);
        }

        $offer->update($validated);

        return new StoreProductOfferResource($offer->refresh()->load('product.category'));
    }

    private function ensureOfferBelongsToStore(Store $store, StoreProduct $offer): void
    {
        abort_unless($offer->store_id === $store->id, Response::HTTP_NOT_FOUND);
    }
}
