<?php

namespace App\Mail;

/** Suspensão por falta de pagamento. */
class RestaurantSuspended extends QMenuMail
{
    public function __construct(public \App\Models\Restaurant $restaurant) {}

    protected function eyebrow(): ?string
    {
        return 'Mensalidade';
    }

    protected function title(): string
    {
        return 'Pedidos desligados por falta de pagamento';
    }

    protected function paragraphs(): array
    {
        return [
            'A mensalidade de '.$this->restaurant->name.' está por pagar. O menu continua visível, mas os pedidos e pagamentos pela QMenu estão desligados.',
            'Ao pagar, tudo volta a funcionar. Se não for regularizada em 30 dias, o site sai do ar (os dados ficam guardados).',
        ];
    }
}
