<?php

namespace App\Mail;

use App\Models\DemoRequest;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;

/** Aviso à QMenu: chegou um pedido de apresentação. */
class DemoRequestReceived extends QMenuMail
{
    public function __construct(public DemoRequest $demo) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title(), replyTo: [new Address($this->demo->email, $this->demo->name)]);
    }

    protected function eyebrow(): ?string
    {
        return 'Pedido de apresentação';
    }

    protected function title(): string
    {
        return "Novo pedido de apresentação: {$this->demo->restaurant}";
    }

    protected function paragraphs(): array
    {
        $d = $this->demo;

        return array_values(array_filter([
            "**{$d->name}** pediu uma apresentação para **{$d->restaurant}** ({$d->city}).",
            "Email: {$d->email} · Telemóvel: {$d->phone} · Mesas: {$d->tablesLabel()}",
            $d->message ? "Mensagem: {$d->message}" : null,
            'Responda a este email para falar diretamente com a pessoa.',
        ]));
    }

    protected function button(): ?array
    {
        return ['Abrir pedidos', url('/admin/pedidos')];
    }
}
