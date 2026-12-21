<?php

namespace App\Services;

use App\Enums\FulfillmentMethod;
use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\UnavailableOrderProductException;
use App\Exceptions\UnavailableOrderStoreException;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\User;
use App\ValueObjects\InventoryQuantity;
use App\ValueObjects\Money;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  array<int, array{product_id: int, quantity: string}>  $requestedItems
     */
    public function placeOrder(
        Store $store,
        User $customer,
        FulfillmentMethod $fulfillmentMethod,
        ?string $deliveryAddress,
        array $requestedItems,
    ): Order {
        return DB::transaction(function () use ($store, $customer, $fulfillmentMethod, $deliveryAddress, $requestedItems): Order {
            $store = Store::query()->findOrFail($store->id);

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
                'total' => $subtotal->toDecimal(),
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

            return $order->load(['items', 'statusHistories.actor']);
        });
    }
}
