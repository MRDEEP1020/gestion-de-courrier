<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use App\Notifications\Messages\MessageGec;
use Illuminate\Notifications\Messages\MailMessage;

// Envoie l'e-mail de réinitialisation en file d'attente, en français, avec un lien construit sur l'adresse de l'application.
class ReinitialisationMotDePasseNotification extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    // File prioritaire, comme les autres notifications (voir NotificationTempsReel::viaQueues).
    public function viaQueues(): array
    {
        return ['mail' => 'notifications'];
    }

    // Même présentation que les autres e-mails de GEC (logo NSIA, « Bonjour … », bouton), au lieu du texte anglais de Laravel.
    public function toMail($notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MessageGec)
            ->etiquette(__('Sécurité du compte'))
            ->apercu(__('Choisissez un nouveau mot de passe pour votre compte GEC (lien valable :n minutes).', ['n' => $minutes]))
            ->subject(__('[GEC] Réinitialisation de votre mot de passe'))
            ->greeting(__('Bonjour :nom,', ['nom' => $notifiable->name]))
            ->line(__('Une réinitialisation du mot de passe de votre compte GEC a été demandée.'))
            ->action(__('Choisir un nouveau mot de passe'), $this->resetUrl($notifiable))
            ->line(__('Ce lien est valable :n minutes et ne sert qu\'une fois.', ['n' => $minutes]))
            ->line(__('Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet e-mail : votre mot de passe reste inchangé.'));
    }

    protected function resetUrl($notifiable): string
    {
        return rtrim((string) config('app.url'), '/').route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false);
    }
}
