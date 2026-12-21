<?php

namespace App\Http\Controllers;

use App\Enums\CashRegisterMovementType;
use App\Exceptions\CashRegisterShiftAlreadyClosedException;
use App\Exceptions\CashRegisterShiftAmountException;
use App\Exceptions\InsufficientDrawerCashException;
use App\Http\Resources\CashRegisterMovementResource;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\Store;
use App\Models\User;
use App\Services\CashRegisterShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class CashRegisterMovementController extends Controller
{
    public function index(
        Request $request,
        Store $store,
        CashRegisterShift $shift,
    ): AnonymousResourceCollection {
        $cashier = $request->user();
        abort_unless($cashier instanceof User, Response::HTTP_UNAUTHORIZED);
        abort_unless(
            $shift->store_id === $store->id && $shift->cashier_id === $cashier->id,
            Response::HTTP_NOT_FOUND,
        );

        $filters = $request->validate([
            'type' => ['sometimes', Rule::enum(CashRegisterMovementType::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $movements = CashRegisterMovement::query()
            ->where('cash_register_shift_id', $shift->id)
            ->with('actor:id,name')
            ->when(
                $filters['type'] ?? null,
                fn ($query, string $type) => $query->where('type', $type),
            )
            ->latest('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return CashRegisterMovementResource::collection($movements);
    }

    public function store(
        Request $request,
        Store $store,
        CashRegisterShift $shift,
        CashRegisterShiftService $shifts,
    ): JsonResponse {
        $validated = $request->validate([
            'type' => ['required', Rule::enum(CashRegisterMovementType::class)],
            'amount' => [
                'required',
                'string',
                'regex:/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D',
            ],
            'reason' => ['required', 'string', 'max:1000'],
            'reference' => ['nullable', 'string', 'max:128'],
            'cash_register_shift_id' => ['prohibited'],
            'actor_id' => ['prohibited'],
        ]);

        $cashier = $request->user();
        abort_unless($cashier instanceof User, Response::HTTP_UNAUTHORIZED);

        try {
            $movement = $shifts->recordDrawerMovement(
                $store,
                $shift->id,
                $cashier,
                CashRegisterMovementType::from($validated['type']),
                $validated['amount'],
                $validated['reason'],
                $validated['reference'] ?? null,
            );
        } catch (CashRegisterShiftAlreadyClosedException $exception) {
            return response()->json(['message' => $exception->getMessage()], Response::HTTP_CONFLICT);
        } catch (InsufficientDrawerCashException $exception) {
            return response()->json(['message' => $exception->getMessage()], Response::HTTP_CONFLICT);
        } catch (CashRegisterShiftAmountException $exception) {
            return response()->json(['message' => $exception->getMessage()], Response::HTTP_CONFLICT);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['amount' => [$exception->getMessage()]],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return CashRegisterMovementResource::make($movement)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
