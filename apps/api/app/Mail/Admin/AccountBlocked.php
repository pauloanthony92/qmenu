<?php

namespace App\Mail\Admin;

class AccountBlocked extends AdminNotice
{
    protected function title(): string
    {
        return 'A sua conta QMenu foi bloqueada';
    }

    protected function lines(): array
    {
        return [
            'A conta de '.$this->name.' na QMenu foi bloqueada e já não consegue entrar no painel.',
        ];
    }
}
