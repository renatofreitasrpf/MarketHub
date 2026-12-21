<?php

namespace App\Exceptions;

use DomainException;
use Throwable;

class CashRegisterShiftAmountException extends DomainException
{
    public function __construct(Throwable $previous)
    {
        parent::__construct('The expected cash balance exceeds the supported range.', 0, $previous);
    }
}
