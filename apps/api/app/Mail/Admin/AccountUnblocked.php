<?php

namespace App\Mail\Admin;

class AccountUnblocked extends AdminNotice
{
    protected function title(): string
    {
        return 'A sua conta QMenu foi desbloqueada';
    }

    protected function lines(): array
    {
        return [
            'A conta de '.$this->name.' na QMenu voltou a ter acesso ao painel.',
        ];
    }
}
