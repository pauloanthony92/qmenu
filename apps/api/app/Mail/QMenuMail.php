<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Email simples da QMenu em português: título, parágrafos e um botão opcional. */
abstract class QMenuMail extends Mailable
{
    use Queueable, SerializesModels;

    abstract protected function title(): string;

    /** @return list<string> */
    abstract protected function paragraphs(): array;

    /** Rótulo pequeno por cima do título ("Mensalidade", "Convite"). */
    protected function eyebrow(): ?string
    {
        return null;
    }

    /** @return array{0: string, 1: string}|null [texto, endereço] */
    protected function button(): ?array
    {
        return [ 'Abrir a mensalidade', url('/mensalidade') ];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title());
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.qmenu', with: [
            'eyebrow' => $this->eyebrow(),
            'title' => $this->title(),
            'paragraphs' => $this->paragraphs(),
            'button' => $this->button(),
        ]);
    }
}
