<?php

namespace App\Mail;

/** O período grátis acabou sem cartão: suspensão. */
class TrialEnded extends QMenuMail
{
    public function __construct(public \App\Models\Restaurant $restaurant) {}

    protected function eyebrow(): ?string
    {
        return 'Período grátis';
    }

    protected function title(): string
    {
        return 'O período grátis acabou';
    }

    protected function paragraphs(): array
    {
        return [
            'O período grátis de '.$this->restaurant->name.' terminou. O menu continua visível, mas os pedidos e pagamentos pela QMenu estão desligados.',
            'Adicione um cartão para voltar a ligar tudo. Nada foi apagado.',
        ];
    }
}
