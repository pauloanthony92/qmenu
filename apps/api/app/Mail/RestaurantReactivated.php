<?php

namespace App\Mail;

/** Pagamento recebido depois de uma suspensão: tudo volta a funcionar. */
class RestaurantReactivated extends QMenuMail
{
    public function __construct(public \App\Models\Restaurant $restaurant) {}

    protected function eyebrow(): ?string
    {
        return 'Mensalidade';
    }

    protected function title(): string
    {
        return 'O seu restaurante está de novo ativo na QMenu';
    }

    protected function paragraphs(): array
    {
        return [
            'Recebemos o pagamento. Os pedidos e pagamentos de '.$this->restaurant->name.' voltaram a funcionar e o site está no ar.',
        ];
    }
}
