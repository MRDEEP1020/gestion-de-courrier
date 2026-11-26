<?php

namespace App\Notifications;

use App\Concerns\NotificationTempsReel;
use App\Models\Courrier;
use App\Notifications\Messages\MessageGec;
use App\Services\LienConnexion;
use App\Services\NotificationPreferenceService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Alerte avant et après le dépassement de la date limite, envoyée par la tâche d'alertes.
class CourrierEnRetardNotification extends Notification
{
    use NotificationTempsReel, Queueable;

    public function __construct(
        public Courrier $courrier,
        public bool $enRetard,
        // Indique le palier d'escalade, qui ajoute un destinataire.
        public bool $escalade = false,
    ) {}

    public function via(object $notifiable): array
    {
        return app(NotificationPreferenceService::class)->canaux($notifiable, 'alertes_sla');
    }

    // Stocke pour la cloche une enveloppe sans l'objet d'un courrier confidentiel.
    public function toDatabase(object $notifiable): array
    {
        $courrier = $this->courrier;

        return [
            'libelle' => $this->escalade
                ? __('Escalade - toujours en retard : :ref', ['ref' => $courrier->numero_reference])
                : ($this->enRetard
                    ? __(':ref est en retard', ['ref' => $courrier->numero_reference])
                    : __(':ref arrive à échéance', ['ref' => $courrier->numero_reference])),
            'sous_libelle' => $courrier->confidentialite <= 1 ? $courrier->objet : null,
            'lien' => route('courriers.show', $courrier->id),
            'icone' => $this->enRetard || $this->escalade ? 'exclamation-triangle' : 'clock',
            'couleur' => $this->enRetard || $this->escalade ? 'danger' : 'warning',
            'courrier_id' => $courrier->id,
            'numero_reference' => $courrier->numero_reference,
        ];
    }

    // Contenu de la notification système : nature de l'alerte, référence et objet, date limite.
    // Un retard ou une escalade reste à l'écran jusqu'à ce qu'on le traite.
    protected function contenuPush(): array
    {
        $courrier = $this->courrier;

        return [
            'titre' => $this->escalade
                ? __('Escalade : toujours en retard')
                : ($this->enRetard ? __('Courrier en retard') : __('Échéance proche')),
            'lignes' => [
                trim($courrier->numero_reference.' · '.($courrier->confidentialite <= 1 ? (string) $courrier->objet : __('Courrier confidentiel')), ' ·'),
                $courrier->date_limite ? __('Date limite : :date', ['date' => $courrier->date_limite->format('d/m/Y')]) : null,
            ],
            'urgent' => $this->enRetard || $this->escalade,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $courrier = $this->courrier;
        $dateLimite = $courrier->date_limite?->format('d/m/Y');

        $visible = $courrier->confidentialite <= 1;
        $urgent = $this->enRetard || $this->escalade;

        $message = (new MessageGec)
            ->etiquette($this->escalade ? __('Escalade : toujours en retard') : ($this->enRetard ? __('Courrier en retard') : __('Échéance proche')),
                $urgent ? 'danger' : 'attention')
            ->apercu(trim($courrier->numero_reference.' · '.($visible ? (string) $courrier->objet : __('Courrier confidentiel')), ' ·')
                .($dateLimite ? ' — '.__('Date limite : :date', ['date' => $dateLimite]) : ''))
            ->subject($this->escalade
                ? __('[GEC] Escalade - courrier toujours en retard : :ref', ['ref' => $courrier->numero_reference])
                : ($this->enRetard
                    ? __('[GEC] Courrier en retard : :ref', ['ref' => $courrier->numero_reference])
                    : __('[GEC] Courrier bientôt en retard : :ref', ['ref' => $courrier->numero_reference])))
            ->greeting(__('Bonjour :nom,', ['nom' => $notifiable->name]))
            ->line($this->escalade
                ? __('Le courrier :ref est toujours en retard malgré les relances précédentes - ce message vous est adressé en tant que niveau hiérarchique supérieur.', ['ref' => $courrier->numero_reference])
                : ($this->enRetard
                    ? __('Le courrier :ref a dépassé sa date limite de traitement (:date).', ['ref' => $courrier->numero_reference, 'date' => $dateLimite])
                    : __('Le courrier :ref arrive à sa date limite de traitement (:date).', ['ref' => $courrier->numero_reference, 'date' => $dateLimite])));

        // Envoie seulement la référence par e-mail, jamais l'objet d'un courrier confidentiel.
        $message->details([
            __('Référence') => $courrier->numero_reference,
            __('Objet') => $visible ? $courrier->objet : __('Courrier confidentiel'),
            __('Service') => $courrier->service?->nom,
            __('Date limite') => $dateLimite,
        ]);

        // Retard ou escalade : bouton rouge.
        if ($urgent) {
            $message->error();
        }

        $message->action(__('Ouvrir le courrier'), $this->lienExterne($notifiable));

        // Lien personnel signé (accès limité à ce seul courrier) : sa durée, et qu'il ne faut pas le transférer.
        return $notifiable instanceof \App\Models\User
            ? $message->note(__('Lien personnel, valable :h heures : merci de ne pas transférer cet e-mail.', ['h' => LienConnexion::DUREE_HEURES]))
            : $message;
    }

    // Lien du bouton de l'e-mail et du clic sur le push : sans être connecté, un accès limité à ce seul courrier.
    protected function lienExterne(object $notifiable): string
    {
        return $this->lienCourrier($notifiable, $this->courrier);
    }
}
