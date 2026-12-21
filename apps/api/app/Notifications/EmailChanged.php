<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Vai para o endereço antigo depois da troca, para a pessoa saber se não foi ela. */
class EmailChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $name, public string $newEmail)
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
            ->subject('O e-mail da sua conta no FaveSpace mudou')
            ->greeting('Olá, '.$this->name.'!')
            ->line('O e-mail da sua conta no FaveSpace agora é '.self::masked($this->newEmail).'. Este endereço não recebe mais os avisos da conta.')
            ->line('Se não foi você, troque a senha pelo "Esqueci a senha" com o novo endereço, ou fale com a gente respondendo este e-mail.');
    }

    /** "vi***@gmail.com": o suficiente para reconhecer, sem entregar o endereço inteiro. */
    public static function masked(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).'***@'.$domain;
    }
}
