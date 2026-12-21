<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case DebitCard = 'debit_card';
    case CreditCard = 'credit_card';
    case Pix = 'pix';
}
