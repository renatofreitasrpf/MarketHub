<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\InventoryMovement;
use App\Models\StoreInventory;
use App\Models\StoreProduct;
use App\Models\User;
use App\ValueObjects\InventoryQuantity;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InventoryService
{
    public function setLowStockThreshold(
        StoreProduct $storeProduct,
        string $threshold,
    ): StoreInventory {
        $quantity = InventoryQuantity::from($threshold);

        if ($quantity->isNegative()) {
            throw new InvalidArgumentException('Low stock thresholds may not be negative.');
        }

        return DB::transaction(function () use ($storeProduct, $quantity): StoreInventory {
            $now = now();

            DB::table('store_inventories')->insertOrIgnore([
                'store_product_id' => $storeProduct->id,
                'on_hand' => '0.000',
                'low_stock_threshold' => '0.000',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $inventory = StoreInventory::query()
                ->where('store_product_id', $storeProduct->id)
                ->lockForUpdate()
                ->firstOrFail();

            $inventory->low_stock_threshold = $quantity->toDecimal();
            $inventory->save();

            return $inventory;
        });
    }

    public function recordMovement(
        StoreProduct $storeProduct,
        InventoryMovementType $type,
        string $quantityDelta,
        ?User $actor = null,
        ?string $reason = null,
        ?string $reference = null,
    ): InventoryMovement {
        $delta = InventoryQuantity::from($quantityDelta);

        if ($delta->isZero()) {
            throw new InvalidArgumentException('Inventory movements must change the stock quantity.');
        }

        if (
            ($type->direction() > 0 && $delta->isNegative())
            || ($type->direction() < 0 && ! $delta->isNegative())
        ) {
            throw new InvalidArgumentException('The quantity delta does not match the movement type.');
        }

        $reason = $reason === null ? null : trim($reason);
        $reference = $reference === null ? null : trim($reference);

        if ($type->requiresReason() && ($reason === null || $reason === '')) {
            throw new InvalidArgumentException('This inventory movement requires a reason.');
        }

        if ($type->requiresReason() && $actor === null) {
            throw new InvalidArgumentException('This inventory movement requires an actor.');
        }

        if ($reference !== null && mb_strlen($reference) > 128) {
            throw new InvalidArgumentException('Inventory movement references may not exceed 128 characters.');
        }

        return DB::transaction(function () use ($storeProduct, $type, $delta, $actor, $reason, $reference): InventoryMovement {
            $now = now();

            DB::table('store_inventories')->insertOrIgnore([
                'store_product_id' => $storeProduct->id,
                'on_hand' => '0.000',
                'low_stock_threshold' => '0.000',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $inventory = StoreInventory::query()
                ->where('store_product_id', $storeProduct->id)
                ->lockForUpdate()
                ->firstOrFail();

            $balance = InventoryQuantity::from($inventory->on_hand)->plus($delta);

            if ($balance->isNegative()) {
                throw new InsufficientStockException('The movement would result in negative stock.');
            }

            $inventory->on_hand = $balance->toDecimal();
            $inventory->save();

            return InventoryMovement::create([
                'store_product_id' => $storeProduct->id,
                'user_id' => $actor?->getKey(),
                'type' => $type,
                'quantity_delta' => $delta->toDecimal(),
                'balance_after' => $balance->toDecimal(),
                'reference' => $reference === '' ? null : $reference,
                'reason' => $reason === '' ? null : $reason,
            ]);
        });
    }
}
