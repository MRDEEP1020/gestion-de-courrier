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

// Prévient un utilisateur rattaché à une entité de l'organigramme, désigné responsable, ou désigné représentant du chef absent.
class OrganisationRattachementNotification extends Notification implements ShouldQueue
{
    use NotificationTempsReel, Queueable;

    // Abandonne sans échec si le courrier, le dossier ou la personne n'existe plus.
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public OrganizationUnit $unite,
        // Indique s'il est rattaché, désigné responsable, désigné représentant ou si sa représentation prend fin.
        public string $action,
        // Indique l'auteur de l'action, facultatif pour les anciennes notifications en file.
        public ?User $envoyePar = null,
        // Précise la période de représentation et le chef remplacé.
        public ?string $precision = null,
    ) {}

    public function via(object $notifiable): array
    {
        return app(NotificationPreferenceService::class)->canaux($notifiable, 'organisation');
    }

    private function libelle(): string
    {
        return match ($this->action) {
            'responsable' => __('Vous avez été désigné responsable de :nom', ['nom' => $this->unite->name]),
            'representant' => __('Vous représentez le chef de :nom pendant son absence', ['nom' => $this->unite->name]),
            'representation_terminee' => __('Votre représentation à la tête de :nom est terminée', ['nom' => $this->unite->name]),
            default => __('Vous avez été rattaché à :nom', ['nom' => $this->unite->name]),
        };
    }

    private function etiquette(): string
    {
        return match ($this->action) {
            'responsable' => __('Responsable désigné'),
            'representant' => __('Représentant désigné'),
            'representation_terminee' => __('Représentation terminée'),
            default => __('Nouveau rattachement'),
        };
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'libelle' => $this->libelle(),
            'sous_libelle' => $this->precision,
            'lien' => $this->lienCible($notifiable),
            'icone' => match ($this->action) {
                'responsable' => 'star',
                'representant', 'representation_terminee' => 'user-group',
                default => 'building-office-2',
            },
            'couleur' => 'blue',
            'envoye_par' => $this->envoyePar?->name,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MessageGec)
            ->etiquette($this->etiquette())
            ->apercu($this->libelle().'.')
            ->subject(__('[GEC] :libelle', ['libelle' => $this->libelle()]))
            ->greeting(__('Bonjour :nom,', ['nom' => $notifiable->name]))
            ->line($this->libelle().'.')
            ->when($this->action === 'representant', fn (MessageGec $message) => $message
                ->line(__('Jusqu\'à la fin de la période, vous acceptez, refusez et affectez les courriers de cette entité avec les droits du chef, et vous recevez ses notifications.')))
            ->details(array_filter([__('Unité') => $this->unite->name, __('Période') => $this->precision]))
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
