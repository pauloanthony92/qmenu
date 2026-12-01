<?php

namespace App\Mail\Admin;

class RestaurantExempted extends AdminNotice
{
    protected function title(): string
    {
        return $this->name.' está isento da mensalidade';
    }

    protected function lines(): array
    {
        return [
            'A QMenu isentou '.$this->name.' da mensalidade. Se tinha um cartão a pagar, a subscrição termina no fim do mês já pago e não volta a ser cobrada.',
        ];
    }
}
