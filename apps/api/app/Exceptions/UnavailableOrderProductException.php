<?php

namespace App\Exceptions;

use RuntimeException;

class UnavailableOrderProductException extends RuntimeException
{
    public function __construct(public readonly int $productId)
    {
        parent::__construct("Product {$productId} is not available at this store.");
    }
}
