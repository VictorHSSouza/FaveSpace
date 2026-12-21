<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Vai para o endereço novo: o link confirma a troca. Até lá, o e-mail atual continua valendo. */
class ConfirmNewEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $name, public string $url)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirme seu novo e-mail no FaveSpace')
            ->greeting('Olá, '.$this->name.'!')
            ->line('Recebemos um pedido para usar este endereço na sua conta do FaveSpace.')
            ->action('Confirmar novo e-mail', $this->url)
            ->line('O link vale por '.config('auth.verification.expire', 60).' minutos. Até você confirmar, o e-mail antigo continua valendo.')
            ->line('Se não foi você quem pediu, pode ignorar este e-mail.');
    }
}
