<?php

namespace App\Mail\Admin;

class RestaurantReactivatedByQMenu extends AdminNotice
{
    protected function title(): string
    {
        return $this->name.' voltou a estar ativo';
    }

    protected function lines(): array
    {
        return [
            'A QMenu levantou a suspensão. Os pedidos e pagamentos de '.$this->name.' voltaram a funcionar.',
        ];
    }
}
