<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Http\Resources\StoreProductOfferResource;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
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

    public function store(
        Request $request,
        Store $store,
        ActivityLogService $activity,
    ): JsonResponse {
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
        $offer = DB::transaction(function () use ($store, $validated, $request, $activity): StoreProduct {
            $offer = $store->storeProducts()->create($validated);
            $actor = $request->user();
            abort_unless($actor instanceof User, Response::HTTP_UNAUTHORIZED);
            $activity->record(
                $store,
                $actor,
                ActivityAction::CatalogOfferCreated,
                'store_product',
                $offer->id,
                [
                    'product_id' => $offer->product_id,
                    'price' => $offer->price,
                    'is_active' => $offer->is_active,
                ],
            );

            return $offer;
        });

        return StoreProductOfferResource::make($offer->load('product.category'))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        Request $request,
        Store $store,
        StoreProduct $offer,
        ActivityLogService $activity,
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

        DB::transaction(function () use ($offer, $validated, $request, $store, $activity): void {
            $previous = [];
            foreach (array_keys($validated) as $attribute) {
                $previous[$attribute] = $offer->getAttribute($attribute);
            }

            $offer->update($validated);
            $offer->refresh();

            $changes = [];
            foreach (array_keys($validated) as $attribute) {
                $current = $offer->getAttribute($attribute);
                if ($previous[$attribute] !== $current) {
                    $changes[$attribute] = ['from' => $previous[$attribute], 'to' => $current];
                }
            }

            if ($changes !== []) {
                $actor = $request->user();
                abort_unless($actor instanceof User, Response::HTTP_UNAUTHORIZED);
                $activity->record(
                    $store,
                    $actor,
                    ActivityAction::CatalogOfferUpdated,
                    'store_product',
                    $offer->id,
                    ['changes' => $changes],
                );
            }
        });

        return new StoreProductOfferResource($offer->refresh()->load('product.category'));
    }

    private function ensureOfferBelongsToStore(Store $store, StoreProduct $offer): void
    {
        abort_unless($offer->store_id === $store->id, Response::HTTP_NOT_FOUND);
    }
}
