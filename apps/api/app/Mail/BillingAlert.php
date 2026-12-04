<?php

namespace App\Mail;

/** Alerta para a QMenu: uma fatura própria não foi emitida. */
class BillingAlert extends QMenuMail
{
    public function __construct(public \App\Models\SubscriptionInvoice $invoice, public string $error) {}

    protected function eyebrow(): ?string
    {
        return 'Faturação';
    }

    protected function title(): string
    {
        return '[QMenu] Fatura da mensalidade por emitir · '.$this->invoice->restaurant->name;
    }

    protected function paragraphs(): array
    {
        return [
            'A fatura da mensalidade de '.$this->invoice->restaurant->name.' (NIF '.$this->invoice->restaurant->nif.', Stripe '.$this->invoice->stripe_invoice_id.') não foi emitida depois de várias tentativas.',
            'Erro: '.$this->error,
            'O restaurante pagou: emita a fatura à mão no InvoiceXpress e marque-a como emitida.',
        ];
    }

    protected function button(): ?array
    {
        return null;
    }
}
