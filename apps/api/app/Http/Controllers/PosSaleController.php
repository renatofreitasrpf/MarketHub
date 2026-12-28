<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Exceptions\IdempotencyKeyConflictException;
use App\Exceptions\InsufficientCashTenderException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\OpenCashRegisterShiftRequiredException;
use App\Exceptions\UnavailablePosProductException;
use App\Http\Resources\PosSaleResource;
use App\Models\Store;
use App\Models\User;
use App\Services\PosSaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class PosSaleController extends Controller
{
    public function store(Request $request, Store $store, PosSaleService $sales): JsonResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'cash_received' => [
                'nullable',
                'required_if:payment_method,cash',
                'prohibited_unless:payment_method,cash',
                'string',
                'regex:/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D',
            ],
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
            'store_id' => ['prohibited'],
            'cashier_id' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'total' => ['prohibited'],
            'change_due' => ['prohibited'],
            'receipt_number' => ['prohibited'],
        ]);
        $idempotencyKey = Validator::make(
            ['idempotency_key' => $request->header('Idempotency-Key')],
            ['idempotency_key' => ['nullable', 'uuid']],
        )->validate()['idempotency_key'] ?? null;

        $cashier = $request->user();
        abort_unless($cashier instanceof User, Response::HTTP_UNAUTHORIZED);

        try {
            $sale = $sales->createSale(
                $store,
                $cashier,
                $validated['items'],
                PaymentMethod::from($validated['payment_method']),
                $validated['cash_received'] ?? null,
                $idempotencyKey,
            );
        } catch (IdempotencyKeyConflictException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'idempotency_key_conflict',
            ], Response::HTTP_CONFLICT);
        } catch (UnavailablePosProductException $exception) {
            return response()->json([
                'message' => 'A product is no longer available at this store.',
                'product_id' => $exception->productId,
            ], Response::HTTP_CONFLICT);
        } catch (OpenCashRegisterShiftRequiredException $exception) {
            return response()->json(['message' => $exception->getMessage()], Response::HTTP_CONFLICT);
        } catch (InsufficientStockException) {
            return response()->json([
                'message' => 'There is not enough stock to complete this sale.',
            ], Response::HTTP_CONFLICT);
        } catch (InsufficientCashTenderException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['cash_received' => [$exception->getMessage()]],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return PosSaleResource::make($sale)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
