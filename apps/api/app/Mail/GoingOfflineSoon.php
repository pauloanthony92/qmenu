<?php

namespace App\Mail;

/** O site sai do ar dentro de 7 dias. */
class GoingOfflineSoon extends QMenuMail
{
    public function __construct(public \App\Models\Restaurant $restaurant) {}

    protected function eyebrow(): ?string
    {
        return 'Mensalidade';
    }

    protected function title(): string
    {
        return 'O seu menu sai do ar dentro de 7 dias';
    }

    protected function paragraphs(): array
    {
        return [
            'A mensalidade de '.$this->restaurant->name.' continua por pagar. Dentro de 7 dias, o endereço do menu passa a mostrar "Este menu já não está disponível."',
            'Nada é apagado: ao pagar, o site volta tal como estava.',
        ];
    }
}
