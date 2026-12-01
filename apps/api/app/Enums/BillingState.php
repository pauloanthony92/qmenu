<?php

namespace App\Enums;

/** Estado da mensalidade de um restaurante. */
enum BillingState: string
{
    case Exempt = 'exempt';       // demonstração: nunca paga
    case Trial = 'trial';         // 14 dias grátis
    case Active = 'active';       // paga
    case PastDue = 'past_due';    // pagamento falhado, ainda a funcionar (até 7 dias)
    case Suspended = 'suspended'; // sem pedidos; menu visível
    case Offline = 'offline';     // suspenso há 30 dias: site fora do ar
}
