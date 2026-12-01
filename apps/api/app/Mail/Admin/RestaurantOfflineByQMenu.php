<?php

namespace App\Mail\Admin;

class RestaurantOfflineByQMenu extends AdminNotice
{
    protected function title(): string
    {
        return 'A QMenu tirou do ar o menu de '.$this->name;
    }

    protected function lines(): array
    {
        return [
            'O endereço do menu de '.$this->name.' mostra agora "Este menu já não está disponível." e os pedidos estão desligados. Pode continuar a usar o painel para corrigir o que for preciso.',
        ];
    }
}
