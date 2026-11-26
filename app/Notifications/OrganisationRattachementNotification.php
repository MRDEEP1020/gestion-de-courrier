<?php

namespace App\Notifications;

use App\Concerns\NotificationTempsReel;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Notifications\Messages\MessageGec;
use App\Services\NotificationPreferenceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Prévient un utilisateur rattaché à une entité de l'organigramme, ou désigné responsable.
class OrganisationRattachementNotification extends Notification implements ShouldQueue
{
    use NotificationTempsReel, Queueable;

    // Abandonne sans échec si le courrier, le dossier ou la personne n'existe plus.
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public OrganizationUnit $unite,
        // Indique s'il est rattaché ou désigné responsable.
        public string $action,
        // Indique l'auteur de l'action, facultatif pour les anciennes notifications en file.
        public ?User $envoyePar = null,
    ) {}

    public function via(object $notifiable): array
    {
        return app(NotificationPreferenceService::class)->canaux($notifiable, 'organisation');
    }

    private function libelle(): string
    {
        return $this->action === 'responsable'
            ? __('Vous avez été désigné responsable de :nom', ['nom' => $this->unite->name])
            : __('Vous avez été rattaché à :nom', ['nom' => $this->unite->name]);
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'libelle' => $this->libelle(),
            'sous_libelle' => null,
            'lien' => $this->lienCible($notifiable),
            'icone' => $this->action === 'responsable' ? 'star' : 'building-office-2',
            'couleur' => 'blue',
            'envoye_par' => $this->envoyePar?->name,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MessageGec)
            ->etiquette($this->action === 'responsable' ? __('Responsable désigné') : __('Nouveau rattachement'))
            ->apercu($this->libelle().'.')
            ->subject(__('[GEC] :libelle', ['libelle' => $this->libelle()]))
            ->greeting(__('Bonjour :nom,', ['nom' => $notifiable->name]))
            ->line($this->libelle().'.')
            ->details([__('Unité') => $this->unite->name])
            ->action($this->peutVoirLOrganisation($notifiable) ? __('Voir l\'organisation') : __('Ouvrir GEC'),
                $this->lienCible($notifiable));
    }

    // L'unité dans l'organigramme pour qui peut ouvrir cette page ; sinon le tableau de bord, jamais une page refusée.
    private function lienCible(object $notifiable): string
    {
        return $this->peutVoirLOrganisation($notifiable)
            ? route('admin.organisation', ['noeudId' => $this->unite->id])
            : route('dashboard');
    }

    private function peutVoirLOrganisation(object $notifiable): bool
    {
        return $notifiable instanceof User && $notifiable->can('viewAny', OrganizationUnit::class);
    }
}
