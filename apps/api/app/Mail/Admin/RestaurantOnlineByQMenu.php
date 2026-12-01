<?php

namespace App\Mail\Admin;

class RestaurantOnlineByQMenu extends AdminNotice
{
    protected function title(): string
    {
        return 'O menu de '.$this->name.' voltou ao ar';
    }

    protected function lines(): array
    {
        return [
            'A QMenu repôs o menu de '.$this->name.'. Os clientes voltam a vê-lo no endereço habitual.',
        ];
    }
}
