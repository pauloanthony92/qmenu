<?php

namespace App\Mail\Admin;

class RestaurantSuspendedByQMenu extends AdminNotice
{
    protected function title(): string
    {
        return 'A QMenu suspendeu '.$this->name;
    }

    protected function lines(): array
    {
        return [
            'Os pedidos e pagamentos pela QMenu de '.$this->name.' estão desligados. O menu continua visível para os clientes.',
            'A cobrança da mensalidade fica em pausa enquanto durar a suspensão.',
        ];
    }
}
