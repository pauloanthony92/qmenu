<?php

namespace App\Mail;

/** O período grátis está a acabar. */
class TrialEndingSoon extends QMenuMail
{
    public function __construct(public \App\Models\Restaurant $restaurant, public int $daysLeft) {}

    protected function eyebrow(): ?string
    {
        return 'Período grátis';
    }

    protected function title(): string
    {
        return $this->daysLeft <= 1 ? 'O período grátis da QMenu acaba nas próximas 24 horas' : 'Faltam '.$this->daysLeft.' dias do período grátis da QMenu';
    }

    protected function paragraphs(): array
    {
        return [
            'Para '.$this->restaurant->name.' continuar a receber pedidos e pagamentos pela QMenu, adicione um cartão. A mensalidade é de 29,99 € + IVA e só é cobrada quando o período grátis acabar.',
        ];
    }
}
