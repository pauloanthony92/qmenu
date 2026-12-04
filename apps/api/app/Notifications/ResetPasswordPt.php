<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/** Email para definir uma nova palavra-passe, em português, com o molde da QMenu. */
class ResetPasswordPt extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    protected function buildMailMessage($url): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject('Definir uma nova palavra-passe na QMenu')
            ->greeting('Nova palavra-passe')
            ->line('Recebemos um pedido para definir uma nova palavra-passe na sua conta QMenu.')
            ->action('Definir nova palavra-passe', $url)
            ->line("Este link é válido durante {$minutes} minutos.")
            ->line('Se não foi você a pedir, ignore este email: a sua palavra-passe continua igual.')
            ->salutation('A equipa QMenu');
    }
}
