<?php

namespace App\Enums;

/** Mesa: servido à mesa, paga no fim. Balcão: levanta ao balcão. */
enum ServiceMode: string
{
    case Mesa = 'mesa';
    case Balcao = 'balcao';
}
