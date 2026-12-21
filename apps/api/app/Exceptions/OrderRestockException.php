<?php

namespace App\Exceptions;

use DomainException;
use Throwable;

class OrderRestockException extends DomainException
{
    public function __construct(Throwable $previous)
    {
        parent::__construct('Inventory could not be restored for this order.', 0, $previous);
    }
}
