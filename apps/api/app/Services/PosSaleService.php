<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\InventoryMovementType;
use App\Enums\PaymentMethod;
use App\Exceptions\InsufficientCashTenderException;
use App\Exceptions\OpenCashRegisterShiftRequiredException;
use App\Exceptions\UnavailablePosProductException;
use App\Models\CashRegisterShift;
use App\Models\PosSale;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\User;
use App\ValueObjects\InventoryQuantity;
use App\ValueObjects\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PosSaleService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly ActivityLogService $activity,
        private readonly IdempotencyService $idempotency,
    ) {}

    /**
     * @param  array<int, array{product_id: int, quantity: string}>  $requestedItems
     */
    public function createSale(
        Store $store,
        User $cashier,
        array $requestedItems,
        PaymentMethod $paymentMethod,
        ?string $cashReceived,
        ?string $idempotencyKey = null,
    ): PosSale {
        return DB::transaction(function () use (
            $store,
            $cashier,
            $requestedItems,
            $paymentMethod,
            $cashReceived,
            $idempotencyKey,
        ): PosSale {
            if ($idempotencyKey !== null) {
                $resourceId = $this->idempotency->replayOrReserve(
                    $store,
                    $cashier,
                    'pos_sale',
                    $idempotencyKey,
                    [
                        'payment_method' => $paymentMethod->value,
                        'cash_received' => $cashReceived,
                        'items' => $requestedItems,
                    ],
                );

                if ($resourceId !== null) {
                    return PosSale::query()->with('items')->findOrFail($resourceId);
                }
            }

            /** @var CashRegisterShift|null $shift */
            $shift = CashRegisterShift::query()
                ->where('store_id', $store->id)
                ->where('cashier_id', $cashier->id)
                ->whereNull('closed_at')
                ->lockForUpdate()
                ->first();

            if ($shift === null) {
                throw new OpenCashRegisterShiftRequiredException('An open cash register shift is required to record a sale.');
            }

            $productIds = array_column($requestedItems, 'product_id');
            $offers = StoreProduct::query()
                ->where('store_id', $store->id)
                ->whereIn('product_id', $productIds)
                ->where('is_active', true)
                ->whereHas('product', fn ($query) => $query
                    ->where('products.is_active', true)
                    ->whereHas('category', fn ($category) => $category->where('categories.is_active', true)))
                ->with('product')
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            $lines = [];
            $subtotal = Money::zero();

            foreach ($requestedItems as $item) {
                /** @var StoreProduct|null $offer */
                $offer = $offers->get($item['product_id']);

                if ($offer === null) {
                    throw new UnavailablePosProductException($item['product_id']);
                }

                $quantity = InventoryQuantity::from($item['quantity']);
                $lineTotal = Money::forUnitPriceAndQuantity($offer->price, $quantity->toDecimal());
                $subtotal = $subtotal->plus($lineTotal);
                $lines[] = [$offer, $quantity, $lineTotal];
            }

            $cashReceivedAmount = null;
            $changeDue = null;

            if ($paymentMethod === PaymentMethod::Cash) {
                $cashReceivedAmount = Money::fromDecimal($cashReceived ?? '');

                if ($cashReceivedAmount->isLessThan($subtotal)) {
                    throw new InsufficientCashTenderException('Cash received must cover the sale total.');
                }

                $changeDue = $cashReceivedAmount->signedDifference($subtotal);
            }

            $sale = PosSale::create([
                'cash_register_shift_id' => $shift->id,
                'store_id' => $store->id,
                'cashier_id' => $cashier->id,
                'receipt_number' => 'POS-'.strtoupper((string) Str::ulid()),
                'payment_method' => $paymentMethod,
                'currency' => 'BRL',
                'subtotal' => $subtotal->toDecimal(),
                'total' => $subtotal->toDecimal(),
                'cash_received' => $cashReceivedAmount?->toDecimal(),
                'change_due' => $changeDue,
            ]);

            foreach ($lines as [$offer, $quantity, $lineTotal]) {
                $sale->items()->create([
                    'store_product_id' => $offer->id,
                    'product_id' => $offer->product_id,
                    'product_name' => $offer->product->name,
                    'product_sku' => $offer->product->sku,
                    'unit' => $offer->product->unit,
                    'quantity' => $quantity->toDecimal(),
                    'unit_price' => $offer->price,
                    'line_total' => $lineTotal->toDecimal(),
                ]);

                $this->inventory->recordMovement(
                    $offer,
                    InventoryMovementType::Sale,
                    '-'.$quantity->toDecimal(),
                    $cashier,
                    reference: 'pos-sale:'.$sale->id,
                );
            }

            $this->activity->record(
                $store,
                $cashier,
                ActivityAction::PosSaleRecorded,
                'pos_sale',
                $sale->id,
                [
                    'receipt_number' => $sale->receipt_number,
                    'payment_method' => $paymentMethod->value,
                    'total' => $sale->total,
                    'item_count' => count($lines),
                ],
            );

            if ($idempotencyKey !== null) {
                $this->idempotency->complete(
                    $store,
                    $cashier,
                    'pos_sale',
                    $idempotencyKey,
                    $sale->id,
                );
            }

            return $sale->load('items');
        });
    }
}
