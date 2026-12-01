<?php

namespace App\Mail\Admin;

class RestaurantUnexempted extends AdminNotice
{
    protected function title(): string
    {
        return 'Fim da isenção da mensalidade de '.$this->name;
    }

    protected function lines(): array
    {
        return [
            'A isenção da mensalidade de '.$this->name.' terminou. Para continuar a receber pedidos, adicione um cartão na página Mensalidade.',
        ];
    }
}
