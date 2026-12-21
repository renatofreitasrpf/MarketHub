<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\CashRegisterMovementType;
use App\Enums\PaymentMethod;
use App\Exceptions\CashRegisterShiftAlreadyClosedException;
use App\Exceptions\CashRegisterShiftAlreadyOpenException;
use App\Exceptions\CashRegisterShiftAmountException;
use App\Exceptions\InsufficientDrawerCashException;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\PosSale;
use App\Models\Store;
use App\Models\User;
use App\ValueObjects\Money;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CashRegisterShiftService
{
    public function __construct(private readonly ActivityLogService $activity) {}

    public function current(Store $store, User $cashier): ?CashRegisterShift
    {
        return CashRegisterShift::query()
            ->where('store_id', $store->id)
            ->where('cashier_id', $cashier->id)
            ->whereNull('closed_at')
            ->latest('id')
            ->first();
    }

    public function open(Store $store, User $cashier, string $openingCash): CashRegisterShift
    {
        $openingAmount = Money::fromDecimal($openingCash);

        return DB::transaction(function () use ($store, $cashier, $openingAmount): CashRegisterShift {
            User::query()->whereKey($cashier->id)->lockForUpdate()->firstOrFail();

            $hasOpenShift = CashRegisterShift::query()
                ->where('store_id', $store->id)
                ->where('cashier_id', $cashier->id)
                ->whereNull('closed_at')
                ->exists();

            if ($hasOpenShift) {
                throw new CashRegisterShiftAlreadyOpenException('This cashier already has an open shift at this store.');
            }

            $shift = CashRegisterShift::create([
                'store_id' => $store->id,
                'cashier_id' => $cashier->id,
                'opening_cash' => $openingAmount->toDecimal(),
                'opened_at' => now(),
            ]);
            $this->activity->record(
                $store,
                $cashier,
                ActivityAction::CashRegisterShiftOpened,
                'cash_register_shift',
                $shift->id,
                ['opening_cash' => $shift->opening_cash],
            );

            return $shift;
        });
    }

    public function close(
        Store $store,
        int $shiftId,
        User $cashier,
        string $closingCash,
    ): CashRegisterShift {
        $closingAmount = Money::fromDecimal($closingCash);

        return DB::transaction(function () use ($store, $shiftId, $cashier, $closingAmount): CashRegisterShift {
            $shift = $this->lockedOwnedShift($store, $shiftId, $cashier);
            $expectedCash = $this->expectedCash($shift);

            $shift->closing_cash = $closingAmount->toDecimal();
            $shift->expected_cash = $expectedCash->toDecimal();
            $shift->cash_difference = $closingAmount->signedDifference($expectedCash);
            $shift->closed_at = now();
            $shift->save();
            $this->activity->record(
                $store,
                $cashier,
                ActivityAction::CashRegisterShiftClosed,
                'cash_register_shift',
                $shift->id,
                [
                    'closing_cash' => $shift->closing_cash,
                    'expected_cash' => $shift->expected_cash,
                    'cash_difference' => $shift->cash_difference,
                ],
            );

            return $shift;
        });
    }

    public function recordDrawerMovement(
        Store $store,
        int $shiftId,
        User $cashier,
        CashRegisterMovementType $type,
        string $amount,
        string $reason,
        ?string $reference = null,
    ): CashRegisterMovement {
        $movementAmount = Money::fromDecimal($amount);
        $reason = trim($reason);
        $reference = $reference === null ? null : trim($reference);

        if ($movementAmount->isZero()) {
            throw new InvalidArgumentException('Cash register movement amounts must be greater than zero.');
        }

        if ($reason === '') {
            throw new InvalidArgumentException('Cash register movements require a reason.');
        }

        if ($reference !== null && mb_strlen($reference) > 128) {
            throw new InvalidArgumentException('Cash register movement references may not exceed 128 characters.');
        }

        return DB::transaction(function () use (
            $store,
            $shiftId,
            $cashier,
            $type,
            $movementAmount,
            $reason,
            $reference,
        ): CashRegisterMovement {
            $shift = $this->lockedOwnedShift($store, $shiftId, $cashier);
            $expectedCash = $this->expectedCash($shift);

            if ($type === CashRegisterMovementType::CashOut && $expectedCash->isLessThan($movementAmount)) {
                throw new InsufficientDrawerCashException('Cash out cannot exceed the expected drawer balance.');
            }

            $movement = CashRegisterMovement::create([
                'cash_register_shift_id' => $shift->id,
                'actor_id' => $cashier->id,
                'type' => $type,
                'amount' => $movementAmount->toDecimal(),
                'reason' => $reason,
                'reference' => $reference === '' ? null : $reference,
            ]);
            $this->activity->record(
                $store,
                $cashier,
                ActivityAction::CashRegisterMovementRecorded,
                'cash_register_movement',
                $movement->id,
                [
                    'type' => $type->value,
                    'amount' => $movement->amount,
                ],
            );

            return $movement->load('actor');
        });
    }

    private function lockedOwnedShift(Store $store, int $shiftId, User $cashier): CashRegisterShift
    {
        $shift = CashRegisterShift::query()
            ->where('store_id', $store->id)
            ->where('cashier_id', $cashier->id)
            ->whereKey($shiftId)
            ->lockForUpdate()
            ->first();

        if ($shift === null) {
            throw (new ModelNotFoundException)->setModel(CashRegisterShift::class, [$shiftId]);
        }

        if ($shift->closed_at !== null) {
            throw new CashRegisterShiftAlreadyClosedException('This cash register shift is already closed.');
        }

        return $shift;
    }

    private function expectedCash(CashRegisterShift $shift): Money
    {
        $expectedCash = Money::fromDecimal($shift->opening_cash);
        $cashSales = PosSale::query()
            ->where('cash_register_shift_id', $shift->id)
            ->where('payment_method', PaymentMethod::Cash->value)
            ->orderBy('id')
            ->get(['total']);
        $movements = $shift->movements()->orderBy('id')->get(['type', 'amount']);

        try {
            foreach ($cashSales as $sale) {
                $expectedCash = $expectedCash->plus(Money::fromDecimal($sale->total));
            }

            foreach ($movements as $movement) {
                $amount = Money::fromDecimal($movement->amount);
                $expectedCash = $movement->type === CashRegisterMovementType::CashIn
                    ? $expectedCash->plus($amount)
                    : $expectedCash->minus($amount);
            }
        } catch (InvalidArgumentException $exception) {
            throw new CashRegisterShiftAmountException($exception);
        }

        return $expectedCash;
    }
}
