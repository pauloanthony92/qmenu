<?php

namespace App\Mail;

/** O pagamento da mensalidade falhou. */
class PaymentFailed extends QMenuMail
{
    public function __construct(public \App\Models\Restaurant $restaurant) {}

    protected function eyebrow(): ?string
    {
        return 'Mensalidade';
    }

    protected function title(): string
    {
        return 'O pagamento da mensalidade falhou';
    }

    protected function paragraphs(): array
    {
        return [
            'Não foi possível cobrar a mensalidade de '.$this->restaurant->name.'. O Stripe vai tentar de novo nos próximos dias.',
            'Para evitar a suspensão dos pedidos, confirme ou troque o cartão na página Mensalidade. Se não ficar resolvido em 7 dias, os pedidos e pagamentos pela QMenu desligam-se (o menu continua visível).',
        ];
    }
}
