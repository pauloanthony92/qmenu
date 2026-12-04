<?php

namespace App\Mail;

use App\Models\Invitation;

/** Convite para criar conta na QMenu, com um link único. */
class InvitationMail extends QMenuMail
{
    public function __construct(public string $link) {}

    protected function eyebrow(): ?string
    {
        return 'Convite';
    }

    protected function title(): string
    {
        return 'O seu convite para a QMenu';
    }

    protected function paragraphs(): array
    {
        return [
            'Obrigado pela conversa. Já pode criar a sua conta na QMenu e pôr o menu do seu restaurante online.',
            'O link abaixo é só para si e funciona durante '.Invitation::VALID_DAYS.' dias. Depois de criar a conta, tem 14 dias grátis para experimentar.',
        ];
    }

    protected function button(): ?array
    {
        return ['Criar a minha conta', $this->link];
    }
}
