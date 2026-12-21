<?php

namespace App\Enums;

enum CashRegisterMovementType: string
{
    case CashIn = 'cash_in';
    case CashOut = 'cash_out';
}
