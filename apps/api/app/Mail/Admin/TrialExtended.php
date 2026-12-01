<?php

namespace App\Mail\Admin;

class TrialExtended extends AdminNotice
{
    protected function title(): string
    {
        return 'Mais dias grátis para '.$this->name;
    }

    protected function lines(): array
    {
        return [
            'A QMenu prolongou o período grátis de '.$this->name.' até '.($this->extra['until'] ?? '').'.',
            'Adicione um cartão na página Mensalidade antes dessa data para continuar sem interrupções.',
        ];
    }
}
