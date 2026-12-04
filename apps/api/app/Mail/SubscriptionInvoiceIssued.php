<?php

namespace App\Mail;

/** Fatura da mensalidade emitida, com a ligação para o documento. */
class SubscriptionInvoiceIssued extends QMenuMail
{
    public function __construct(public \App\Models\SubscriptionInvoice $invoice) {}

    protected function eyebrow(): ?string
    {
        return 'Fatura';
    }

    protected function title(): string
    {
        return 'Fatura da mensalidade QMenu · '.$this->invoice->period_start->locale('pt_PT')->translatedFormat('F Y');
    }

    protected function paragraphs(): array
    {
        return [
            'Obrigado. Recebemos o pagamento da mensalidade de '.$this->invoice->restaurant->name.'.',
            'Fatura '.$this->invoice->number.': '.number_format(($this->invoice->net_cents + $this->invoice->vat_cents) / 100, 2, ',', ' ').' € (IVA incluído).',
        ];
    }

    protected function button(): ?array
    {
        return $this->invoice->url ? ['Ver a fatura', $this->invoice->url] : ['Abrir a mensalidade', url('/mensalidade')];
    }
}
