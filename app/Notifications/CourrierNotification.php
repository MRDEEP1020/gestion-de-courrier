<?php

namespace App\Notifications;

use App\Concerns\NotificationTempsReel;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\User;
use App\Notifications\Messages\MessageGec;
use App\Services\LienConnexion;
use App\Services\NotificationPreferenceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Notifie les événements du circuit qui concernent quelqu'un d'autre que l'acteur, avec une seule classe pour tous.
class CourrierNotification extends Notification implements ShouldQueue
{
    use NotificationTempsReel, Queueable;

    // Abandonne sans échec si le courrier, le dossier ou la personne n'existe plus.
    public bool $deleteWhenMissingModels = true;

    // Donne les libellés adressés au destinataire, par action.
    private const LIBELLES = [
        'affectation' => 'Un courrier vous a été affecté : :ref',
        // Prévient l'agent de l'acceptation ou du refus du transfert par le service.
        'transfert' => 'Un courrier a été transféré à votre service - à accepter : :ref',
        'transfert_accepte' => 'Votre courrier a été accepté par le service - remettez l\'original papier contre signature de la décharge : :ref',
        // Prévient le chef et l'accueil que quelqu'un de l'entité a reçu l'original et signé la décharge.
        'decharge_signee' => 'La décharge du courrier :ref a été signée à la réception de l\'original',
        'transfert_refuse' => 'Votre courrier a été refusé par le service - à réorienter : :ref',
        'transmission' => 'Un courrier a été transmis à votre service - à affecter : :ref',
        'reaffectation_nouveau' => 'Un courrier vous a été réaffecté : :ref',
        'reaffectation_ancien' => 'Le courrier :ref ne vous est plus affecté',
        'soumis_validation' => 'Une réponse attend votre validation : :ref',
        'validation_acceptee' => 'Votre réponse a été validée : :ref',
        'validation_refusee' => 'Votre réponse a été renvoyée pour correction : :ref',
        'envoye_signature_dg' => 'Un courrier attend votre signature : :ref',
        'signe_dg_cloture' => 'La DG a signé et clôturé le courrier : :ref',
        'signe_dg_tresorerie' => 'Un courrier de décaissement attend la trésorerie : :ref',
        'traite_tresorerie' => 'La trésorerie a traité le courrier : :ref',
        // Notifie le fil de commentaires de la fiche.
        'commentaire' => 'Nouveau commentaire sur le courrier :ref',
        // Notifie le service de suivi, le détail étant dans le commentaire.
        'suivi' => 'Suivi du courrier :ref : :etape',
        'mise_en_attente' => 'Le courrier :ref est mis en attente d\'information',
        'reprise' => 'Le traitement du courrier :ref a repris',
        // Notifie la relance manuelle.
        'relance' => 'Relance : le courrier :ref attend votre traitement',
        'rejet' => 'Le courrier :ref a été rejeté',
        'decharge_emise' => 'Un original vous a été confié (décharge) : :ref',
        'decharge_rendue' => 'L\'original du courrier :ref a été rendu',
    ];

    // Donne le titre court de la notification système (push) ; la phrase complète reste dans la cloche et l'e-mail.
    private const TITRES_PUSH = [
        'affectation' => 'Courrier affecté',
        'transfert' => 'Courrier à accepter',
        'transfert_accepte' => 'Transfert accepté',
        'decharge_signee' => 'Décharge signée',
        'transfert_refuse' => 'Transfert refusé',
        'transmission' => 'Courrier à affecter',
        'reaffectation_nouveau' => 'Courrier réaffecté',
        'reaffectation_ancien' => 'Courrier retiré',
        'soumis_validation' => 'Réponse à valider',
        'validation_acceptee' => 'Réponse validée',
        'validation_refusee' => 'Réponse à corriger',
        'envoye_signature_dg' => 'Signature attendue',
        'signe_dg_cloture' => 'Signé et clôturé',
        'signe_dg_tresorerie' => 'Décaissement à traiter',
        'traite_tresorerie' => 'Traité par la trésorerie',
        'commentaire' => 'Nouveau commentaire',
        'suivi' => 'Suivi du courrier',
        'mise_en_attente' => 'Courrier en attente',
        'reprise' => 'Traitement repris',
        'relance' => 'Relance',
        'rejet' => 'Courrier rejeté',
        'decharge_emise' => 'Original confié',
        'decharge_rendue' => 'Original rendu',
    ];

    // Onglet de la fiche à ouvrir selon l'événement. Sans entrée : « Général », où sont les boutons d'action
    // (accepter, affecter, valider, signer…) et les messages qui disent quoi faire.
    private const ONGLETS = [
        'transfert_accepte' => 'circuit',   // remettre l'original papier et imprimer la décharge
        'decharge_signee' => 'circuit',
        'commentaire' => 'commentaires',
        'suivi' => 'historique',
        'mise_en_attente' => 'historique',  // motif de la mise en attente
        'rejet' => 'historique',            // motif du rejet
        'signe_dg_cloture' => 'historique',
        'traite_tresorerie' => 'historique',
        'decharge_rendue' => 'historique',
    ];

    // Texte du bouton de l'e-mail : ce que la personne va faire en cliquant.
    private const BOUTONS = [
        'affectation' => 'Traiter le courrier',
        'transfert' => 'Accepter ou refuser le courrier',
        'transfert_accepte' => 'Voir la décharge',
        'decharge_signee' => 'Voir la décharge',
        'transfert_refuse' => 'Réorienter le courrier',
        'transmission' => 'Affecter le courrier',
        'reaffectation_nouveau' => 'Traiter le courrier',
        'reaffectation_ancien' => 'Voir mes courriers',
        'soumis_validation' => 'Valider la réponse',
        'validation_refusee' => 'Corriger la réponse',
        'envoye_signature_dg' => 'Signer le courrier',
        'signe_dg_tresorerie' => 'Traiter le décaissement',
        'commentaire' => 'Lire le commentaire',
        'suivi' => 'Voir le suivi',
        'mise_en_attente' => 'Voir le motif',
        'relance' => 'Traiter le courrier',
        'rejet' => 'Voir le motif',
    ];

    // Teinte de l'étiquette de l'e-mail (sans entrée : bleu marine, information).
    private const TONS = [
        'transfert_accepte' => 'succes',
        'decharge_signee' => 'succes',
        'validation_acceptee' => 'succes',
        'signe_dg_cloture' => 'succes',
        'traite_tresorerie' => 'succes',
        'reprise' => 'succes',
        'decharge_rendue' => 'succes',
        'reaffectation_ancien' => 'attention',
        'validation_refusee' => 'attention',
        'mise_en_attente' => 'attention',
        'transfert_refuse' => 'danger',
        'relance' => 'danger',
        'rejet' => 'danger',
    ];

    // Événements qui demandent une action : l'e-mail rappelle alors la date limite du courrier.
    private const A_TRAITER = ['affectation', 'transfert', 'transmission', 'reaffectation_nouveau', 'soumis_validation',
        'validation_refusee', 'envoye_signature_dg', 'signe_dg_tresorerie', 'relance', 'transfert_refuse'];

    public function __construct(
        public Courrier $courrier,
        // Distingue le libellé de la réaffectation pour le nouveau et l'ancien responsable.
        public string $action,
        public ?string $commentaire = null,
        // Indique l'auteur réel de l'action, facultatif pour les anciennes notifications en file.
        public ?User $envoyePar = null,
    ) {}

    public function via(object $notifiable): array
    {
        return app(NotificationPreferenceService::class)->canaux($notifiable, 'courriers');
    }

    // Donne l'action réelle pour l'icône et la couleur.
    private function actionPourAffichage(): string
    {
        return str_starts_with($this->action, 'reaffectation_') ? 'reaffectation' : $this->action;
    }

    private function libelle(): string
    {
        $gabarit = self::LIBELLES[$this->action] ?? ':ref a été mis à jour';

        return strtr($gabarit, [':ref' => $this->courrier->numero_reference, ':etape' => (string) $this->commentaire]);
    }

    public function toDatabase(object $notifiable): array
    {
        $courrier = $this->courrier;

        return [
            'libelle' => $this->libelle(),
            // Ne met jamais l'objet d'un courrier confidentiel dans la donnée affichée.
            'sous_libelle' => $courrier->confidentialite <= 1 ? $courrier->objet : null,
            'lien' => $this->lienCible($notifiable),
            'icone' => CourrierHistorique::iconePourAction($this->actionPourAffichage()),
            'couleur' => CourrierHistorique::couleurPourAction($this->actionPourAffichage()),
            'courrier_id' => $courrier->id,
            'numero_reference' => $courrier->numero_reference,
            'envoye_par' => $this->envoyePar?->name,
            // Ajoute le message de l'auteur, comme dans l'e-mail.
            'commentaire' => $this->commentaire,
        ];
    }

    // Contenu de la notification système : titre court, référence et objet, auteur, puis commentaire.
    // Pour un courrier confidentiel, ni l'objet ni le commentaire ne s'affichent à l'écran.
    protected function contenuPush(): array
    {
        $courrier = $this->courrier;
        $visible = $courrier->confidentialite <= 1;
        $titre = __(self::TITRES_PUSH[$this->action] ?? 'Courrier mis à jour');

        // Le suivi porte son étape dans le commentaire : elle complète le titre.
        if ($this->action === 'suivi' && filled($this->commentaire)) {
            $titre .= ' : '.$this->commentaire;
        }

        return [
            'titre' => $titre,
            'lignes' => [
                trim($courrier->numero_reference.' · '.($visible ? (string) $courrier->objet : __('Courrier confidentiel')), ' ·'),
                $this->envoyePar ? __('Par :nom', ['nom' => $this->envoyePar->name]) : null,
                $visible && filled($this->commentaire) && $this->action !== 'suivi'
                    ? '« '.\Illuminate\Support\Str::limit($this->commentaire, 90).' »'
                    : null,
            ],
            'urgent' => $this->action === 'relance',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $courrier = $this->courrier;
        // Applique la même protection que pour la donnée stockée : jamais l'objet ni l'expéditeur d'un courrier confidentiel.
        $visible = $courrier->confidentialite <= 1;
        $expediteur = trim(($courrier->expediteur_nom ?? '').($courrier->expediteur_organisation ? ' ('.$courrier->expediteur_organisation.')' : ''));

        $message = (new MessageGec)
            ->subject(__('[GEC] :libelle', ['libelle' => $this->libelle()]))
            ->etiquette(__(self::TITRES_PUSH[$this->action] ?? 'Courrier mis à jour'), self::TONS[$this->action] ?? 'info')
            ->apercu($this->libelle().($visible && filled($courrier->objet) ? ' — '.$courrier->objet : ''))
            ->greeting(__('Bonjour :nom,', ['nom' => $notifiable->name]))
            ->line($this->libelle().'.')
            ->details([
                __('Référence') => $courrier->numero_reference,
                __('Objet') => $visible ? $courrier->objet : __('Courrier confidentiel'),
                __('Expéditeur') => $visible && $courrier->sens === 'entrant' ? $expediteur : null,
                __('Date limite') => in_array($this->action, self::A_TRAITER, true) ? $courrier->date_limite?->format('d/m/Y') : null,
                __('Envoyé par') => $this->envoyePar?->name,
                ($this->action === 'suivi' ? __('Étape') : __('Commentaire')) => $this->commentaire,
            ])
            ->action(__(self::BOUTONS[$this->action] ?? 'Ouvrir le courrier'), $this->lienExterne($notifiable));

        // Lien personnel signé (accès limité à ce seul courrier) : sa durée, et qu'il ne faut pas le transférer.
        if ($this->action !== 'reaffectation_ancien' && $notifiable instanceof User) {
            $message->note(__('Lien personnel, valable :h heures : merci de ne pas transférer cet e-mail.', ['h' => LienConnexion::DUREE_HEURES]));
        }

        return $message;
    }

    // Lien du bouton de l'e-mail et du clic sur le push : sans être connecté, un accès limité à ce seul courrier,
    // sur l'onglet utile ; quand le courrier ne lui est plus affecté, un lien simple vers sa liste (connexion habituelle).
    protected function lienExterne(object $notifiable): string
    {
        return $this->action === 'reaffectation_ancien'
            ? $this->lienCible($notifiable)
            : $this->lienCourrier($notifiable, $this->courrier, self::ONGLETS[$this->action] ?? null);
    }

    // Page où la personne doit aller (e-mail, push et cloche) : la fiche, sur l'onglet utile à l'événement.
    private function lienCible(object $notifiable): string
    {
        // Le courrier ne lui est plus affecté : elle n'y a peut-être plus accès, on ouvre sa liste.
        if ($this->action === 'reaffectation_ancien') {
            return $notifiable instanceof User && $notifiable->can('voirMesCourriers', Courrier::class)
                ? route('courriers.mes-courriers')
                : route('dashboard');
        }

        return route('courriers.show', array_filter([
            'courrierId' => $this->courrier->id,
            'onglet' => self::ONGLETS[$this->action] ?? null,
        ]));
    }
}
