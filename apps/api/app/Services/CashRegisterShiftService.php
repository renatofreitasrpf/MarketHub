<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Exceptions\CashRegisterShiftAlreadyClosedException;
use App\Exceptions\CashRegisterShiftAlreadyOpenException;
use App\Exceptions\CashRegisterShiftAmountException;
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

            return CashRegisterShift::create([
                'store_id' => $store->id,
                'cashier_id' => $cashier->id,
                'opening_cash' => $openingAmount->toDecimal(),
                'opened_at' => now(),
            ]);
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

            $expectedCash = Money::fromDecimal($shift->opening_cash);
            $cashSales = PosSale::query()
                ->where('cash_register_shift_id', $shift->id)
                ->where('payment_method', PaymentMethod::Cash->value)
                ->orderBy('id')
                ->get(['total']);

            try {
                foreach ($cashSales as $sale) {
                    $expectedCash = $expectedCash->plus(Money::fromDecimal($sale->total));
                }
            } catch (InvalidArgumentException $exception) {
                throw new CashRegisterShiftAmountException($exception);
            }

            $shift->closing_cash = $closingAmount->toDecimal();
            $shift->expected_cash = $expectedCash->toDecimal();
            $shift->cash_difference = $closingAmount->signedDifference($expectedCash);
            $shift->closed_at = now();
            $shift->save();

            return $shift;
        });
    }
}
