<?php

namespace App\Enums;

enum PaymentProvider: string
{
    case PayU = 'payu';
    case Przelewy24 = 'przelewy24';
    case Reception = 'reception';
}
