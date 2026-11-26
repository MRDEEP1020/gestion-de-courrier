<?php

namespace App\Notifications;

use App\Concerns\NotificationTempsReel;
use App\Models\DossierClassement;
use App\Models\User;
use App\Notifications\Messages\MessageGec;
use App\Services\NotificationPreferenceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Prévient un utilisateur qu'un dossier de classement est partagé avec lui ou ne l'est plus.
class DossierPartageNotification extends Notification implements ShouldQueue
{
    use NotificationTempsReel, Queueable;

    // Abandonne sans échec si le courrier, le dossier ou la personne n'existe plus.
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public DossierClassement $dossier,
        // Indique si le dossier est partagé ou révoqué.
        public string $action,
        // Voir la notification des courriers pour le contexte.
        public ?User $envoyePar = null,
    ) {}

    public function via(object $notifiable): array
    {
        return app(NotificationPreferenceService::class)->canaux($notifiable, 'dossiers');
    }

    private function libelle(): string
    {
        return $this->action === 'partage'
            ? __('Le dossier « :nom » a été partagé avec vous', ['nom' => $this->dossier->nom])
            : __('L\'accès au dossier « :nom » vous a été retiré', ['nom' => $this->dossier->nom]);
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'libelle' => $this->libelle(),
            'sous_libelle' => null,
            'lien' => $this->lienCible($notifiable),
            'icone' => $this->action === 'partage' ? 'folder-plus' : 'folder-minus',
            'couleur' => $this->action === 'partage' ? 'blue' : 'neutre',
            'envoye_par' => $this->envoyePar?->name,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MessageGec)
            ->etiquette($this->action === 'partage' ? __('Dossier partagé') : __('Accès retiré'), $this->action === 'partage' ? 'info' : 'attention')
            ->apercu($this->libelle().'.')
            ->subject(__('[GEC] :libelle', ['libelle' => $this->libelle()]))
            ->greeting(__('Bonjour :nom,', ['nom' => $notifiable->name]))
            ->line($this->libelle().'.')
            ->details([__('Dossier') => $this->dossier->nom])
            ->action($this->peutVoirLesDossiers($notifiable)
                ? ($this->action === 'partage' ? __('Voir le dossier') : __('Voir mes dossiers'))
                : __('Ouvrir GEC'), $this->lienCible($notifiable));
    }

    // Dossier partagé : le dossier lui-même ; accès retiré : la liste des dossiers (celui-ci n'est plus accessible) ;
    // sans accès à la page des dossiers : le tableau de bord, jamais une page refusée.
    private function lienCible(object $notifiable): string
    {
        if (! $this->peutVoirLesDossiers($notifiable)) {
            return route('dashboard');
        }

        return $this->action === 'partage'
            ? route('dossiers-classement.index', ['noeud' => $this->dossier->id])
            : route('dossiers-classement.index');
    }

    private function peutVoirLesDossiers(object $notifiable): bool
    {
        return $notifiable instanceof User && $notifiable->can('viewAny', DossierClassement::class);
    }
}
