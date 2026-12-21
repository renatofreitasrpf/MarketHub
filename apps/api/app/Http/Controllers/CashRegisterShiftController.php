<?php

namespace App\Http\Controllers;

use App\Exceptions\CashRegisterShiftAlreadyClosedException;
use App\Exceptions\CashRegisterShiftAlreadyOpenException;
use App\Exceptions\CashRegisterShiftAmountException;
use App\Http\Resources\CashRegisterShiftResource;
use App\Models\CashRegisterShift;
use App\Models\Store;
use App\Models\User;
use App\Services\CashRegisterShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class CashRegisterShiftController extends Controller
{
    public function current(
        Request $request,
        Store $store,
        CashRegisterShiftService $shifts,
    ): JsonResponse|CashRegisterShiftResource {
        $cashier = $request->user();
        abort_unless($cashier instanceof User, Response::HTTP_UNAUTHORIZED);

        $shift = $shifts->current($store, $cashier);

        return $shift === null
            ? response()->json(['data' => null])
            : new CashRegisterShiftResource($shift);
    }

    public function open(
        Request $request,
        Store $store,
        CashRegisterShiftService $shifts,
    ): JsonResponse {
        $validated = $request->validate([
            'opening_cash' => [
                'required',
                'string',
                'regex:/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D',
            ],
            'store_id' => ['prohibited'],
            'cashier_id' => ['prohibited'],
            'closing_cash' => ['prohibited'],
        ]);

        $cashier = $request->user();
        abort_unless($cashier instanceof User, Response::HTTP_UNAUTHORIZED);

        try {
            $shift = $shifts->open($store, $cashier, $validated['opening_cash']);
        } catch (CashRegisterShiftAlreadyOpenException $exception) {
            return response()->json(['message' => $exception->getMessage()], Response::HTTP_CONFLICT);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['opening_cash' => [$exception->getMessage()]],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return CashRegisterShiftResource::make($shift)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function close(
        Request $request,
        Store $store,
        CashRegisterShift $shift,
        CashRegisterShiftService $shifts,
    ): JsonResponse {
        $validated = $request->validate([
            'closing_cash' => [
                'required',
                'string',
                'regex:/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D',
            ],
            'store_id' => ['prohibited'],
            'cashier_id' => ['prohibited'],
            'expected_cash' => ['prohibited'],
            'cash_difference' => ['prohibited'],
        ]);

        $cashier = $request->user();
        abort_unless($cashier instanceof User, Response::HTTP_UNAUTHORIZED);

        try {
            $closedShift = $shifts->close(
                $store,
                $shift->id,
                $cashier,
                $validated['closing_cash'],
            );
        } catch (CashRegisterShiftAlreadyClosedException $exception) {
            return response()->json(['message' => $exception->getMessage()], Response::HTTP_CONFLICT);
        } catch (CashRegisterShiftAmountException $exception) {
            return response()->json(['message' => $exception->getMessage()], Response::HTTP_CONFLICT);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['closing_cash' => [$exception->getMessage()]],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return CashRegisterShiftResource::make($closedShift)
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }
}
