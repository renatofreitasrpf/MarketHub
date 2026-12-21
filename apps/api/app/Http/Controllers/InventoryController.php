<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Enums\InventoryMovementType;
use App\Exceptions\InsufficientStockException;
use App\Http\Resources\InventoryMovementResource;
use App\Http\Resources\StoreInventoryResource;
use App\Models\InventoryMovement;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\InventoryService;
use App\ValueObjects\InventoryQuantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class InventoryController extends Controller
{
    public function index(Request $request, Store $store): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'low_stock' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $storeProducts = StoreProduct::query()
            ->join('products', 'products.id', '=', 'store_products.product_id')
            ->where('store_products.store_id', $store->id)
            ->where('store_products.is_active', true)
            ->select('store_products.*')
            ->with(['product:id,sku,name,unit', 'inventory'])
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
                $filters['low_stock'] ?? false,
                fn (Builder $query) => $query->where(
                    fn (Builder $lowStock) => $lowStock
                        ->whereDoesntHave('inventory')
                        ->orWhereHas(
                            'inventory',
                            fn (Builder $inventory) => $inventory->whereColumn(
                                'on_hand',
                                '<=',
                                'low_stock_threshold',
                            ),
                        ),
                ),
            )
            ->orderBy('products.name')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return StoreInventoryResource::collection($storeProducts);
    }

    public function movements(Request $request, Store $store): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'store_product_id' => ['sometimes', 'integer', 'min:1'],
            'type' => ['sometimes', Rule::enum(InventoryMovementType::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $movements = InventoryMovement::query()
            ->whereHas(
                'storeProduct',
                fn (Builder $query) => $query->where('store_id', $store->id),
            )
            ->with([
                'storeProduct:id,store_id,product_id',
                'storeProduct.product:id,sku,name,unit',
                'user:id,name',
            ])
            ->when(
                $filters['store_product_id'] ?? null,
                fn (Builder $query, int $storeProductId) => $query->where(
                    'store_product_id',
                    $storeProductId,
                ),
            )
            ->when(
                $filters['type'] ?? null,
                fn (Builder $query, string $type) => $query->where('type', $type),
            )
            ->latest('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return InventoryMovementResource::collection($movements);
    }

    public function recordMovement(
        Request $request,
        Store $store,
        StoreProduct $storeProduct,
        InventoryService $inventory,
        ActivityLogService $activity,
    ): JsonResponse {
        $this->ensureStoreProductBelongsToStore($store, $storeProduct);

        $validated = $request->validate([
            'type' => ['required', Rule::enum(InventoryMovementType::class)],
            'quantity_delta' => [
                'required',
                'string',
                'regex:/^-?(?:0|[1-9][0-9]{0,8})(?:\\.[0-9]{1,3})?$/D',
            ],
            'reference' => ['nullable', 'string', 'max:128'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $type = InventoryMovementType::from($validated['type']);
        $quantity = InventoryQuantity::from($validated['quantity_delta']);

        if (
            $quantity->isZero()
            || ($type->direction() > 0 && $quantity->isNegative())
            || ($type->direction() < 0 && ! $quantity->isNegative())
        ) {
            throw ValidationException::withMessages([
                'quantity_delta' => 'The quantity delta must be non-zero and match the movement type.',
            ]);
        }

        if ($type->requiresReason() && blank($validated['reason'] ?? null)) {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required for this movement type.',
            ]);
        }

        $actor = $request->user();
        abort_unless($actor instanceof User, Response::HTTP_UNAUTHORIZED);

        try {
            $movement = DB::transaction(function () use (
                $inventory,
                $storeProduct,
                $type,
                $quantity,
                $actor,
                $validated,
                $store,
                $activity,
            ): InventoryMovement {
                $movement = $inventory->recordMovement(
                    $storeProduct,
                    $type,
                    $quantity->toDecimal(),
                    $actor,
                    $validated['reason'] ?? null,
                    $validated['reference'] ?? null,
                );
                $activity->record(
                    $store,
                    $actor,
                    ActivityAction::InventoryMovementRecorded,
                    'inventory_movement',
                    $movement->id,
                    [
                        'type' => $movement->type->value,
                        'quantity_delta' => $movement->quantity_delta,
                        'balance_after' => $movement->balance_after,
                    ],
                );

                return $movement;
            });
        } catch (InsufficientStockException $exception) {
            return response()->json(
                ['message' => $exception->getMessage()],
                Response::HTTP_CONFLICT,
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'quantity_delta' => $exception->getMessage(),
            ]);
        }

        return InventoryMovementResource::make($movement->load([
            'storeProduct:id,store_id,product_id',
            'storeProduct.product:id,sku,name,unit',
            'user:id,name',
        ]))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function updateThreshold(
        Request $request,
        Store $store,
        StoreProduct $storeProduct,
        InventoryService $inventory,
        ActivityLogService $activity,
    ): StoreInventoryResource {
        $this->ensureStoreProductBelongsToStore($store, $storeProduct);

        $validated = $request->validate([
            'low_stock_threshold' => [
                'required',
                'string',
                'regex:/^(?:0|[1-9][0-9]{0,8})(?:\\.[0-9]{1,3})?$/D',
            ],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, Response::HTTP_UNAUTHORIZED);

        $balance = DB::transaction(function () use (
            $inventory,
            $storeProduct,
            $validated,
            $store,
            $actor,
            $activity,
        ) {
            $balance = $inventory->setLowStockThreshold(
                $storeProduct,
                $validated['low_stock_threshold'],
            );
            $activity->record(
                $store,
                $actor,
                ActivityAction::InventoryThresholdUpdated,
                'store_product',
                $storeProduct->id,
                ['low_stock_threshold' => $balance->low_stock_threshold],
            );

            return $balance;
        });

        return new StoreInventoryResource(
            $storeProduct->load(['product:id,sku,name,unit'])->setRelation('inventory', $balance),
        );
    }

    private function ensureStoreProductBelongsToStore(Store $store, StoreProduct $storeProduct): void
    {
        abort_unless($storeProduct->store_id === $store->id, Response::HTTP_NOT_FOUND);
    }
}
