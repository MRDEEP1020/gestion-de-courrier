<?php

namespace App\Notifications;

use App\Concerns\NotificationTempsReel;
use App\Services\NotificationPreferenceService;
use App\Models\User;
use App\Notifications\Messages\MessageGec;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Prévient un utilisateur que son compte a été modifié, activé ou désactivé.
class CompteUtilisateurNotification extends Notification implements ShouldQueue
{
    use NotificationTempsReel, Queueable;

    // Abandonne sans échec si le courrier, le dossier ou la personne n'existe plus.
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        // Indique si le compte est modifié, activé ou désactivé.
        public string $action,
        // Voir la notification des courriers pour le contexte.
        public ?User $envoyePar = null,
    ) {}

    public function via(object $notifiable): array
    {
        return app(NotificationPreferenceService::class)->canaux($notifiable, 'comptes');
    }

    private function libelle(): string
    {
        return match ($this->action) {
            'active' => __('Votre compte a été réactivé'),
            'desactive' => __('Votre compte a été désactivé'),
            default => __('Votre compte a été modifié (profil, droits ou service)'),
        };
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'libelle' => $this->libelle(),
            'sous_libelle' => null,
            'lien' => route('profile.edit'),
            'icone' => match ($this->action) {
                'active' => 'check-circle',
                'desactive' => 'no-symbol',
                default => 'user-circle',
            },
            'couleur' => match ($this->action) {
                'active' => 'success',
                'desactive' => 'danger',
                default => 'blue',
            },
            'envoye_par' => $this->envoyePar?->name,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MessageGec)
            ->etiquette(__('Votre compte GEC'), match ($this->action) { 'active' => 'succes', 'desactive' => 'danger', default => 'info' })
            ->apercu($this->libelle().'.')
            ->subject(__('[GEC] :libelle', ['libelle' => $this->libelle()]))
            ->greeting(__('Bonjour :nom,', ['nom' => $notifiable->name]))
            ->line($this->libelle());

        // Compte désactivé : aucun bouton, la personne ne peut plus se connecter.
        if ($this->action === 'desactive') {
            return $message->line(__('Vous ne pouvez plus vous connecter à GEC. Pour toute question, contactez l\'administrateur de la plateforme.'));
        }

        // Lien simple : la connexion habituelle est demandée (seuls les courriers ont un accès limité sans connexion).
        return $message->action(__('Voir mon compte'), route('profile.edit'));
    }
}
