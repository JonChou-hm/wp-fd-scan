<?php

declare(strict_types=1);

namespace MullaPayments\Vendor\Mulla\Enums;

enum Currency: string
{
    case RWF = 'RWF';
    case USD = 'USD';
    case UGX = 'UGX';
    case KES = 'KES';
    case TZS = 'TZS';
    case BIF = 'BIF';
}
