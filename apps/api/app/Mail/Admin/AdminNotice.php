<?php

namespace App\Mail\Admin;

use App\Mail\QMenuMail;

/** Aviso de uma ação da QMenu (super admin): título, explicação, motivo e contacto de suporte. */
abstract class AdminNotice extends QMenuMail
{
    public function __construct(public string $name, public ?string $reason = null, public array $extra = []) {}

    abstract protected function lines(): array;

    protected function eyebrow(): ?string
    {
        return 'A sua conta';
    }

    protected function paragraphs(): array
    {
        return array_values(array_filter([
            ...$this->lines(),
            $this->reason ? 'Motivo: '.$this->reason : null,
            'Dúvidas? Escreva para '.config('qmenu.support_email').'.',
        ]));
    }

    protected function button(): ?array
    {
        return null;
    }
}
