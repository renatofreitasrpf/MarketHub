<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidOrderTransitionException;
use App\Exceptions\OrderRestockException;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderOperationsService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly ActivityLogService $activity,
    ) {}

    public function transition(
        Store $store,
        int $orderId,
        User $actor,
        OrderStatus $targetStatus,
        ?string $note = null,
    ): Order {
        return DB::transaction(function () use ($store, $orderId, $actor, $targetStatus, $note): Order {
            $order = Order::query()
                ->where('store_id', $store->id)
                ->whereKey($orderId)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                throw (new ModelNotFoundException)->setModel(Order::class, [$orderId]);
            }

            $fromStatus = $order->status;

            if (! in_array($targetStatus, $fromStatus->allowedTransitions(), true)) {
                throw new InvalidOrderTransitionException($fromStatus, $targetStatus);
            }

            $items = $order->items()
                ->with('storeProduct')
                ->orderBy('store_product_id')
                ->get();

            if ($targetStatus === OrderStatus::Cancelled) {
                foreach ($items as $item) {
                    try {
                        $this->inventory->recordMovement(
                            $item->storeProduct,
                            InventoryMovementType::Return,
                            $item->quantity,
                            $actor,
                            reason: $note ?: 'Order cancelled before preparation.',
                            reference: 'online-order:'.$order->id.':cancel',
                        );
                    } catch (InvalidArgumentException $exception) {
                        throw new OrderRestockException($exception);
                    }
                }

                $order->payment_status = PaymentStatus::Refunded;
            }

            $order->status = $targetStatus;
            $order->save();
            $order->statusHistories()->create([
                'actor_id' => $actor->id,
                'from_status' => $fromStatus,
                'to_status' => $targetStatus,
                'note' => filled($note) ? trim($note) : null,
            ]);
            $this->activity->record(
                $store,
                $actor,
                ActivityAction::OrderStatusUpdated,
                'order',
                $order->id,
                [
                    'from_status' => $fromStatus->value,
                    'to_status' => $targetStatus->value,
                ],
            );

            return $order->load(['items', 'statusHistories.actor']);
        });
    }
}
