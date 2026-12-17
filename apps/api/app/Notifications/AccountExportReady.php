<?php

namespace App\Notifications;

use App\Models\AccountExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** E-mail de que o arquivo com os dados está pronto; o download é pelo site, com a conta aberta. */
class AccountExportReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public AccountExport $export)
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
            ->subject('Seus dados do FaveSpace estão prontos')
            ->greeting('Olá, '.$notifiable->name.'!')
            ->line('O arquivo com os seus dados do FaveSpace está pronto para baixar.')
            ->action('Baixar meus dados', rtrim((string) config('services.frontend_url'), '/').'/configuracoes/conta')
            ->line('Ele fica disponível por '.AccountExport::HOURS_AVAILABLE.' horas. Para baixar, entre na sua conta.')
            ->line('Se não foi você que pediu, troque a sua senha.');
    }
}
