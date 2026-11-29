<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case MbWay = 'mbway';
    case Card = 'card';
    case Wallet = 'wallet';
    case Waiter = 'waiter';
}
