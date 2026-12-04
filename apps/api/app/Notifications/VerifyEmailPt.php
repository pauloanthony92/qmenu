<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Email de confirmação da conta, em português.
 * Vai pela fila: uma falha do serviço de email nunca parte o registo (a fila tenta de novo).
 */
class VerifyEmailPt extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirme o seu email na QMenu')
            ->greeting('Confirme o seu email')
            ->line('Confirme o seu email para poder publicar o menu do seu restaurante.')
            ->action('Confirmar email', $url)
            ->line('Se não criou uma conta na QMenu, ignore este email.')
            ->salutation('A equipa QMenu');
    }
}
