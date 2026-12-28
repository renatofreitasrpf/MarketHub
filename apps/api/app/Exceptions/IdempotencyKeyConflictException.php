<?php

namespace App\Exceptions;

use RuntimeException;

class IdempotencyKeyConflictException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This Idempotency-Key was already used with a different request.');
    }
}
