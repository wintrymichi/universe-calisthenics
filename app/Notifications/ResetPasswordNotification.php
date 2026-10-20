<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // L'email non va nell'indirizzo del link: la persona la riscrive nel modulo.
        $url = route('password.reset', ['token' => $this->token]);
        $minutes = config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject('Nuova password per Universe Calisthenics')
            ->greeting('Ciao '.$notifiable->first_name.',')
            ->line('per scegliere una nuova password apri questo link. Vale '.$minutes.' minuti e si può usare una volta sola.')
            ->action('Scegli la password', $url)
            ->line('Se non l\'hai chiesto tu, ignora questa email: la password attuale resta valida.')
            ->salutation('Universe Calisthenics');
    }
}
