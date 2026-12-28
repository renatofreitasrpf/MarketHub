<?php

namespace App\Http\Controllers;

use App\Enums\FulfillmentMethod;
use App\Exceptions\IdempotencyKeyConflictException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\UnavailableOrderProductException;
use App\Exceptions\UnavailableOrderStoreException;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Store;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class OrderController extends Controller
{
    public function store(Request $request, Store $store, OrderService $orders): JsonResponse
    {
        $validated = $request->validate([
            'fulfillment_method' => ['required', Rule::enum(FulfillmentMethod::class)],
            'delivery_address' => [
                'nullable',
                'required_if:fulfillment_method,delivery',
                'prohibited_unless:fulfillment_method,delivery',
                'string',
                'min:10',
                'max:1000',
            ],
            'coupon_code' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:product_id,quantity'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => [
                'required',
                'string',
                'regex:/^(?=.*[1-9])(?:0|[1-9][0-9]{0,4})(?:\\.[0-9]{1,3})?$/D',
            ],
            'items.*.price' => ['prohibited'],
            'items.*.unit_price' => ['prohibited'],
            'items.*.line_total' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'delivery_fee' => ['prohibited'],
            'total' => ['prohibited'],
            'coupon_percent' => ['prohibited'],
            'discount_amount' => ['prohibited'],
            'coupon_minimum_amount' => ['prohibited'],
            'store_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'currency' => ['prohibited'],
            'payment_method' => ['prohibited'],
            'payment_status' => ['prohibited'],
            'status' => ['prohibited'],
        ]);
        $idempotencyKey = Validator::make(
            ['idempotency_key' => $request->header('Idempotency-Key')],
            ['idempotency_key' => ['nullable', 'uuid']],
        )->validate()['idempotency_key'] ?? null;

        try {
            $order = $orders->placeOrder(
                $store,
                $request->user(),
                FulfillmentMethod::from($validated['fulfillment_method']),
                $validated['delivery_address'] ?? null,
                $validated['items'],
                $validated['coupon_code'] ?? null,
                $idempotencyKey,
            );
        } catch (IdempotencyKeyConflictException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'idempotency_key_conflict',
            ], 409);
        } catch (UnavailableOrderProductException $exception) {
            return response()->json([
                'message' => 'A product is no longer available at this store.',
                'product_id' => $exception->productId,
            ], 409);
        } catch (UnavailableOrderStoreException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (InsufficientStockException) {
            return response()->json([
                'message' => 'There is not enough stock to complete this order.',
            ], 409);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        return (new OrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->with(['items', 'statusHistories.actor'])
            ->latest()
            ->paginate($validated['per_page'] ?? 20);

        return OrderResource::collection($orders)->response();
    }

    public function show(Request $request, Order $order): OrderResource|JsonResponse
    {
        if ($order->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        return new OrderResource($order->load(['items', 'statusHistories.actor']));
    }
}
