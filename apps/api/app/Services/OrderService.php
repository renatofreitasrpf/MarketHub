<?php

namespace App\Services;

use App\Enums\FulfillmentMethod;
use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\UnavailableOrderProductException;
use App\Exceptions\UnavailableOrderStoreException;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\User;
use App\ValueObjects\InventoryQuantity;
use App\ValueObjects\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly IdempotencyService $idempotency,
    ) {}

    /**
     * @param  array<int, array{product_id: int, quantity: string}>  $requestedItems
     */
    public function placeOrder(
        Store $store,
        User $customer,
        FulfillmentMethod $fulfillmentMethod,
        ?string $deliveryAddress,
        array $requestedItems,
        ?string $couponCode = null,
        ?string $idempotencyKey = null,
    ): Order {
        $normalizedCouponCode = $couponCode === null ? null : strtoupper(trim($couponCode));

        return DB::transaction(function () use (
            $store,
            $customer,
            $fulfillmentMethod,
            $deliveryAddress,
            $requestedItems,
            $normalizedCouponCode,
            $idempotencyKey,
        ): Order {
            $store = Store::query()->findOrFail($store->id);

            if ($idempotencyKey !== null) {
                $resourceId = $this->idempotency->replayOrReserve(
                    $store,
                    $customer,
                    'online_order',
                    $idempotencyKey,
                    [
                        'fulfillment_method' => $fulfillmentMethod->value,
                        'delivery_address' => $deliveryAddress,
                        'items' => $requestedItems,
                        'coupon_code' => $normalizedCouponCode,
                    ],
                );

                if ($resourceId !== null) {
                    return Order::query()
                        ->with(['items', 'statusHistories.actor'])
                        ->findOrFail($resourceId);
                }
            }

            if (! $store->is_active) {
                throw new UnavailableOrderStoreException('This store is not accepting orders.');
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
                    throw new UnavailableOrderProductException($item['product_id']);
                }

                $quantity = InventoryQuantity::from($item['quantity']);
                $lineTotal = Money::forUnitPriceAndQuantity($offer->price, $quantity->toDecimal());
                $subtotal = $subtotal->plus($lineTotal);
                $lines[] = [$offer, $quantity, $lineTotal];
            }

            $coupon = null;
            $discount = Money::zero();

            if ($normalizedCouponCode !== null && $normalizedCouponCode !== '') {
                $coupon = Coupon::query()
                    ->where('code', $normalizedCouponCode)
                    ->where('is_active', true)
                    ->first();

                if ($coupon === null) {
                    throw new InvalidArgumentException('This coupon does not exist or is not active.');
                }

                $minimumAmount = Money::fromDecimal($coupon->minimum_amount);
                if ($subtotal->isLessThan($minimumAmount)) {
                    throw new InvalidArgumentException(
                        "This coupon requires a minimum subtotal of {$minimumAmount->toDecimal()}.",
                    );
                }

                $discount = $subtotal->percentage($coupon->percent);
            }

            $total = $subtotal->minus($discount);

            $order = Order::create([
                'store_id' => $store->id,
                'user_id' => $customer->id,
                'status' => OrderStatus::Confirmed,
                'fulfillment_method' => $fulfillmentMethod,
                'delivery_address' => $deliveryAddress,
                'payment_status' => PaymentStatus::Paid,
                'payment_method' => 'simulated',
                'currency' => 'BRL',
                'subtotal' => $subtotal->toDecimal(),
                'delivery_fee' => '0.00',
                'total' => $total->toDecimal(),
                'coupon_code' => $coupon?->code,
                'coupon_percent' => $coupon?->percent,
                'discount_amount' => $discount->isZero() ? null : $discount->toDecimal(),
                'coupon_minimum_amount' => $coupon?->minimum_amount,
            ]);

            $order->statusHistories()->create([
                'actor_id' => $customer->id,
                'from_status' => null,
                'to_status' => OrderStatus::Confirmed,
            ]);

            foreach ($lines as [$offer, $quantity, $lineTotal]) {
                $order->items()->create([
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
                    $customer,
                    reference: 'online-order:'.$order->id,
                );
            }

            if ($idempotencyKey !== null) {
                $this->idempotency->complete(
                    $store,
                    $customer,
                    'online_order',
                    $idempotencyKey,
                    $order->id,
                );
            }

            return $order->load(['items', 'statusHistories.actor']);
        });
    }
}
