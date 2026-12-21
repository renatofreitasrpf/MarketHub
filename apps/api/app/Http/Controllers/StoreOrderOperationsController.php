<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransitionException;
use App\Exceptions\OrderRestockException;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\OrderOperationsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class StoreOrderOperationsController extends Controller
{
    public function index(Request $request, Store $store): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::enum(OrderStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $orders = Order::query()
            ->where('store_id', $store->id)
            ->with('items')
            ->when(
                $filters['status'] ?? null,
                fn ($query, string $status) => $query->where('status', $status),
                fn ($query) => $query->whereIn('status', [
                    OrderStatus::Confirmed->value,
                    OrderStatus::Preparing->value,
                    OrderStatus::Ready->value,
                ]),
            )
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    public function show(Store $store, Order $order): OrderResource
    {
        $order = Order::query()
            ->where('store_id', $store->id)
            ->whereKey($order->id)
            ->with(['items', 'statusHistories.actor'])
            ->firstOrFail();

        return new OrderResource($order);
    }

    public function updateStatus(
        Request $request,
        Store $store,
        Order $order,
        OrderOperationsService $operations,
    ): JsonResponse {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'store_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'payment_status' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'total' => ['prohibited'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, Response::HTTP_UNAUTHORIZED);

        try {
            $updatedOrder = $operations->transition(
                $store,
                $order->id,
                $actor,
                OrderStatus::from($validated['status']),
                $validated['note'] ?? null,
            );
        } catch (InvalidOrderTransitionException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'current_status' => $exception->from->value,
                'requested_status' => $exception->to->value,
            ], Response::HTTP_CONFLICT);
        } catch (OrderRestockException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], Response::HTTP_CONFLICT);
        }

        return OrderResource::make($updatedOrder)
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }
}
