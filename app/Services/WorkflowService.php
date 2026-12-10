<?php

namespace App\Services;

use App\Events\CourrierStatutChange;
use App\Jobs\ConvertirPdfaJob;
use App\Models\Affectation;
use App\Models\Courrier;
use App\Models\CourrierHistorique;
use App\Models\CourrierSuivi;
use App\Models\Decharge;
use App\Models\Service;
use App\Models\TransfertService;
use App\Models\User;
use App\Notifications\CourrierNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class WorkflowService
{
    // Décrit le circuit de traitement unique, avec les transitions autorisées entre statuts, chacune laissant une trace dans l'historique.
    private const TRANSITIONS = [
        'enregistre' => ['affecte', 'rejete'],
        'en_attente_de_transfert' => ['en_cours_de_transfert', 'rejete'],
        'en_cours_de_transfert' => ['enregistre', 'en_attente_de_transfert', 'rejete'],
        'affecte' => ['en_traitement', 'en_attente_information', 'rejete'],
        'en_traitement' => ['en_validation', 'en_attente_information', 'rejete'],
        'en_validation' => ['traite', 'en_traitement', 'en_attente_information', 'rejete', 'en_attente_signature_dg'],
        'en_attente_information' => ['en_traitement'],
        // Ajoute un chemin facultatif de signature DG, puis de trésorerie, pour les responsables qui en ont le privilège.
        'en_attente_signature_dg' => ['traite', 'en_attente_tresorerie'],
        'en_attente_tresorerie' => ['traite'],
        // Ajoute la transition automatique de « Traité » vers « Archivé ».
        'traite' => ['archive'],
    ];

    // Statuts où la personne affectée peut relancer.
    public const STATUTS_RELANCE = ['affecte', 'en_traitement', 'en_attente_information'];

    // Statuts où le service de suivi peut relancer, un courrier à affecter se relançant auprès du responsable.
    public const STATUTS_RELANCE_SUIVI = ['enregistre', 'affecte', 'en_traitement', 'en_attente_information', 'en_validation'];

    // Exclut « traité » des statuts actifs, même s'il a une transition vers l'archivage.
    public static function statutsActifs(): array
    {
        return array_diff(array_keys(self::TRANSITIONS), ['traite']);
    }

    // Calcule la charge de chaque collaborateur d'un service, pour présélectionner le moins chargé.
    public function chargeParCollaborateur(int $serviceId): Collection
    {
        return Courrier::query()
            ->whereIn('statut', self::statutsActifs())
            ->whereHas('affectationCourante.collaborateur', fn ($q) => $q->where('service_id', $serviceId))
            ->with('affectationCourante')
            ->get()
            ->groupBy(fn (Courrier $courrier) => $courrier->affectationCourante->user_id)
            ->map->count();
    }

    // Affecte pour la première fois un courrier fraîchement enregistré.
    public function affecter(Courrier $courrier, User $collaborateur, User $auteur, ?string $commentaire = null): void
    {
        $this->verifierTransition($courrier, 'affecte');

        DB::transaction(function () use ($courrier, $collaborateur, $auteur, $commentaire) {
            Affectation::create([
                'courrier_id' => $courrier->id,
                'user_id' => $collaborateur->id,
                'affecte_par_id' => $auteur->id,
                'motif_reaffectation' => null,
            ]);

            $courrier->update(['statut' => 'affecte']);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'affectation',
                'commentaire' => trim($collaborateur->name.($commentaire ? " - {$commentaire}" : '')),
            ]);
        });

        $this->diffuserChangementStatut($courrier->id, 'affecte');
        $this->notifier($collaborateur, $courrier, 'affectation', $auteur, $commentaire);
    }

    // Transfère un courrier entrant au service concerné, dont le responsable voit l'enveloppe mais pas le contenu avant d'accepter, ou l'accepte d'office pour un sinistre.
    public function transfererAuService(Courrier $courrier, Service $service, User $auteur, bool $accepteDirectement = false): TransfertService
    {
        $this->verifierTransition($courrier, 'en_cours_de_transfert');

        // Sans chef, un membre autorisé à signer peut accepter : le transfert reste possible tant qu'une personne le peut.
        if (! $service->peutRecevoirUnTransfert()) {
            throw new RuntimeException("Transfert impossible : le service « {$service->nom} » n'a ni responsable ni membre pouvant accepter.");
        }

        $transfert = DB::transaction(function () use ($courrier, $service, $auteur) {
            $this->memoriserSuivi($courrier, $service);

            $courrier->update([
                'statut' => 'en_cours_de_transfert',
                'service_id' => $service->id,
            ]);

            $transfert = TransfertService::create([
                'courrier_id' => $courrier->id,
                'service_id' => $service->id,
                'transfere_par_id' => $auteur->id,
            ]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'transfert',
                'commentaire' => "Transféré au service {$service->nom}",
            ]);

            return $transfert;
        });

        if ($accepteDirectement) {
            return $this->accepterTransfert($courrier, $auteur, automatique: true);
        }

        $this->diffuserChangementStatut($courrier->id, 'en_cours_de_transfert');
        // Prévient le chef et, pendant son absence, son représentant ; sans chef, les membres autorisés à accepter et signer.
        $this->notifier($service->destinatairesDeTransfert(), $courrier, 'transfert', $auteur);

        return $transfert;
    }

    // Accepte le transfert au nom du service ; la décharge est signée ensuite, à la réception de l'original papier,
    // par n'importe qui de l'entité (décharge de groupe).
    // $notifierAcceptation = false quand la signature suit dans le même geste : « Décharge signée » prévient alors déjà l'accueil.
    public function accepterTransfert(Courrier $courrier, User $auteur, bool $automatique = false, bool $notifierAcceptation = true): TransfertService
    {
        $this->verifierTransition($courrier, 'enregistre');

        $transfert = DB::transaction(function () use ($courrier, $auteur, $automatique) {
            $transfert = $this->transfertEnAttenteVerrouille($courrier);

            $courrier->update(['statut' => 'enregistre']);

            $transfert->update([
                'statut' => TransfertService::ACCEPTE,
                'decide_par_id' => $auteur->id,
                'decide_le' => now(),
                'numero_decharge' => $transfert->genererNumeroDecharge(),
            ]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'transfert_accepte',
                'commentaire' => $automatique
                    ? "Sinistre transmis directement au service {$courrier->service?->nom} (sans acceptation) - décharge {$transfert->numero_decharge}"
                    : 'Accepté par '.$this->nomAvecRepresentation($auteur, $courrier->service)." - décharge {$transfert->numero_decharge}",
            ]);

            return $transfert;
        });

        $this->diffuserChangementStatut($courrier->id, 'enregistre');

        // Déplace les fichiers hors transaction, sans annuler l'acceptation en cas d'échec.
        $courrierFrais = $courrier->fresh(['service', 'piecesJointes']);
        $this->deplacerFichiersVersService($courrierFrais);

        // Prévient le responsable du service, ou son représentant, quand un sinistre arrive directement.
        if ($automatique) {
            $this->notifier($courrierFrais->service?->chefsEffectifs(), $courrierFrais, 'transmission', $auteur);
        } elseif ($notifierAcceptation) {
            $this->prevenirAcceptation($courrierFrais, $auteur);
        }

        return $transfert;
    }

    // Prévient l'accueil qui a transféré le courrier qu'il vient d'être accepté.
    public function prevenirAcceptation(Courrier $courrier, User $auteur): void
    {
        $transfert = $courrier->dernierTransfert;

        $this->notifier($transfert?->transferePar, $courrier, 'transfert_accepte', $auteur);
    }

    // Refuse le transfert avec un motif : le courrier retourne à l'accueil pour être réorienté.
    public function refuserTransfert(Courrier $courrier, User $auteur, string $motif): TransfertService
    {
        $this->verifierTransition($courrier, 'en_attente_de_transfert');

        $transfert = DB::transaction(function () use ($courrier, $auteur, $motif) {
            $transfert = $this->transfertEnAttenteVerrouille($courrier);

            $courrier->update([
                'statut' => 'en_attente_de_transfert',
                'service_id' => null,
            ]);

            $transfert->update([
                'statut' => TransfertService::REFUSE,
                'decide_par_id' => $auteur->id,
                'decide_le' => now(),
                'motif_refus' => $motif,
            ]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'transfert_refuse',
                'commentaire' => 'Refusé par '.$this->nomAvecRepresentation($auteur, $transfert->service)." (service {$transfert->service?->nom}) - motif : {$motif}",
            ]);

            return $transfert;
        });

        $this->diffuserChangementStatut($courrier->id, 'en_attente_de_transfert');
        $this->notifier($transfert->transferePar, $courrier, 'transfert_refuse', $auteur, $motif);

        return $transfert;
    }

    // Note la remise de l'original papier au service, ce qui débloque sa signature.
    public function marquerOriginalRemis(Courrier $courrier, User $auteur): TransfertService
    {
        $transfert = DB::transaction(function () use ($courrier, $auteur) {
            $transfert = TransfertService::where('courrier_id', $courrier->id)
                ->where('statut', TransfertService::ACCEPTE)
                ->whereNull('original_remis_le')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($transfert === null) {
                throw new RuntimeException('Aucun transfert accepté en attente de remise de l\'original.');
            }

            $transfert->update([
                'original_remis_le' => now(),
                'original_remis_par_id' => $auteur->id,
            ]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'original_remis',
                'commentaire' => "Original papier remis au service {$transfert->service?->nom} (décharge {$transfert->numero_decharge})",
            ]);

            return $transfert;
        });

        $this->diffuserChangementStatut($courrier->id, $courrier->statut);

        return $transfert;
    }

    // Enregistre la signature de la décharge par la personne de l'entité qui reçoit l'original papier : la première
    // signature verrouille la décharge (ligne bloquée pendant l'écriture), et vaut remise de l'original.
    public function signerReceptionOriginal(Courrier $courrier, User $auteur): TransfertService
    {
        $transfert = DB::transaction(function () use ($courrier, $auteur) {
            $transfert = TransfertService::where('courrier_id', $courrier->id)
                ->where('statut', TransfertService::ACCEPTE)
                ->whereNull('reception_signee_le')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($transfert === null) {
                throw new RuntimeException('La décharge de ce courrier est déjà signée.');
            }

            $signeLe = now();

            $transfert->update(array_filter([
                'reception_signee_le' => $signeLe,
                'reception_signee_par_id' => $auteur->id,
                // L'original passe de main en main au moment de la signature : plus de confirmation séparée par l'accueil.
                'original_remis_le' => $transfert->original_remis_le === null ? $signeLe : null,
            ]));

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'reception_original_signee',
                'commentaire' => 'Décharge signée par '.$this->nomAvecRepresentation($auteur, $transfert->service)
                    ." à la réception de l'original papier (décharge {$transfert->numero_decharge})",
            ]);

            return $transfert;
        });

        // Rafraîchit les fiches ouvertes ailleurs.
        $this->diffuserChangementStatut($courrier->id, $courrier->statut);

        // Prévient le chef (ou son représentant), qui peut maintenant affecter, et l'accueil qui a transféré le courrier.
        $courrierFrais = $courrier->fresh(['service']);
        $this->notifier(
            collect($transfert->service?->chefsEffectifs() ?? [])->push($transfert->transferePar),
            $courrierFrais,
            'decharge_signee',
            $auteur,
        );

        return $transfert;
    }

    // Donne le nom de l'auteur, précisé « représentant de … » quand il agit à la place du chef absent de l'entité.
    private function nomAvecRepresentation(User $auteur, ?Service $service): string
    {
        if ($service === null || $service->responsable_id === $auteur->id || ! in_array($service->id, $auteur->idsServicesRepresentes(), true)) {
            return $auteur->name;
        }

        return $service->responsable
            ? "{$auteur->name}, représentant de {$service->responsable->name}"
            : "{$auteur->name}, représentant du chef";
    }

    // Transmet un courrier accepté à une unité placée sous l'entité, qui le reçoit à affecter, et déplace ses fichiers.
    public function transmettreAUnite(Courrier $courrier, Service $cible, User $auteur): void
    {
        if ($courrier->statut !== 'enregistre') {
            throw new RuntimeException("Transmission impossible depuis le statut « {$courrier->statut} ».");
        }

        if ($cible->id === $courrier->service_id || $cible->responsable_id === null) {
            throw new RuntimeException("Transmission impossible vers le service « {$cible->nom} ».");
        }

        $origine = $courrier->service?->nom;

        DB::transaction(function () use ($courrier, $cible, $auteur, $origine) {
            $this->memoriserSuivi($courrier, $cible);
            $courrier->update(['service_id' => $cible->id]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'transmission',
                'commentaire' => trim(($origine ? "Transmis par {$origine} " : 'Transmis ')."au service {$cible->nom}"),
            ]);
        });

        // Rafraîchit les fiches ouvertes ailleurs, pour le nouveau responsable.
        $this->diffuserChangementStatut($courrier->id, 'enregistre');

        $courrierFrais = $courrier->fresh(['service', 'piecesJointes']);
        $this->deplacerFichiersVersService($courrierFrais);
        $this->notifier($cible->chefsEffectifs(), $courrierFrais, 'transmission', $auteur);
    }

    private function transfertEnAttenteVerrouille(Courrier $courrier): TransfertService
    {
        $transfert = TransfertService::where('courrier_id', $courrier->id)
            ->where('statut', TransfertService::EN_ATTENTE)
            ->latest('id')
            ->lockForUpdate()
            ->first();

        if ($transfert === null) {
            throw new RuntimeException("Aucun transfert en attente de décision pour le courrier {$courrier->numero_reference}.");
        }

        return $transfert;
    }

    // Déplace vers le dossier du service les fichiers rangés sous un autre segment.
    private function deplacerFichiersVersService(Courrier $courrier): void
    {
        $segment = $courrier->segmentClassement();

        if ($segment === Courrier::SEGMENT_SERVICE_EN_ATTENTE) {
            return;
        }

        if ($courrier->fichier_path !== null && ($nouveauChemin = self::cheminSousSegment($courrier->fichier_path, $segment)) !== null) {
            if ($this->deplacerFichier($courrier->fichier_path, $nouveauChemin)) {
                $courrier->update(['fichier_path' => $nouveauChemin]);
            }
        }

        foreach ($courrier->piecesJointes as $pieceJointe) {
            $nouveauChemin = self::cheminSousSegment($pieceJointe->fichier_path, $segment);

            if ($nouveauChemin !== null && $this->deplacerFichier($pieceJointe->fichier_path, $nouveauChemin)) {
                $pieceJointe->update(['fichier_path' => $nouveauChemin]);
            }
        }
    }

    // Calcule le chemin du fichier sous le nouveau segment, ou rien s'il y est déjà ou ne suit pas le schéma.
    private static function cheminSousSegment(string $chemin, string $segment): ?string
    {
        $parties = explode('/', $chemin, 4);

        if (count($parties) !== 4 || $parties[0] !== 'courriers' || $parties[2] === $segment) {
            return null;
        }

        $parties[2] = $segment;

        return implode('/', $parties);
    }

    // Renvoie vrai seulement si le fichier a bien été déplacé.
    private function deplacerFichier(string $ancien, string $nouveau): bool
    {
        try {
            if (! Storage::disk('s3')->exists($ancien)) {
                // Se recale sur la destination quand le fichier y est déjà, au lieu de pointer dans le vide.
                return Storage::disk('s3')->exists($nouveau);
            }

            Storage::disk('s3')->move($ancien, $nouveau);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        // Déplace la copie de secours sans bloquer, séparément du fichier principal.
        try {
            if (filled(config('filesystems.disks.s3_backup.bucket')) && Storage::disk('s3_backup')->exists($ancien)) {
                Storage::disk('s3_backup')->move($ancien, $nouveau);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return true;
    }

    // Réaffecte le courrier avec un motif, sans changer le statut, en ajoutant une ligne à l'historique des affectations.
    public function reaffecter(Courrier $courrier, User $nouveauCollaborateur, User $auteur, string $motif): void
    {
        if (! in_array($courrier->statut, ['affecte', 'en_traitement', 'en_validation', 'en_attente_information'], true)) {
            throw new RuntimeException("Réaffectation impossible depuis le statut « {$courrier->statut} ».");
        }

        $ancienCollaborateur = $courrier->affectationCourante?->collaborateur;

        DB::transaction(function () use ($courrier, $nouveauCollaborateur, $auteur, $motif) {
            Affectation::create([
                'courrier_id' => $courrier->id,
                'user_id' => $nouveauCollaborateur->id,
                'affecte_par_id' => $auteur->id,
                'motif_reaffectation' => $motif,
            ]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'reaffectation',
                'commentaire' => "{$nouveauCollaborateur->name} - motif : {$motif}",
            ]);
        });

        $this->notifier($nouveauCollaborateur, $courrier, 'reaffectation_nouveau', $auteur, $motif);
        // Ne notifie qu'une fois quand la même personne est des deux côtés.
        if ($ancienCollaborateur && $ancienCollaborateur->id !== $nouveauCollaborateur->id) {
            $this->notifier($ancienCollaborateur, $courrier, 'reaffectation_ancien', $auteur, $motif);
        }
    }

    // Fait commencer le traitement par le collaborateur affecté.
    public function demarrerTraitement(Courrier $courrier, User $auteur): void
    {
        $this->transitionnerSimple($courrier, 'en_traitement', $auteur, 'traitement_demarre');
    }

    // Soumet la réponse du collaborateur à la validation d'un supérieur.
    public function soumettrePourValidation(Courrier $courrier, User $auteur, ?string $commentaire = null): void
    {
        $this->transitionnerSimple($courrier, 'en_validation', $auteur, 'soumis_validation', $commentaire, $courrier->service?->chefsEffectifs());
    }

    // Valide et clôture le courrier.
    public function valider(Courrier $courrier, User $auteur, ?string $commentaire = null): void
    {
        $this->transitionnerSimple($courrier, 'traite', $auteur, 'validation_acceptee', $commentaire, $courrier->affectationCourante?->collaborateur);
    }

    // Renvoie le courrier en traitement pour correction, avec un motif obligatoire.
    public function renvoyerPourCorrection(Courrier $courrier, User $auteur, string $motif): void
    {
        $this->transitionnerSimple($courrier, 'en_traitement', $auteur, 'validation_refusee', $motif, $courrier->affectationCourante?->collaborateur);
    }

    // Envoie le courrier en signature DG au lieu de le clôturer, pour les responsables qui en ont le privilège.
    public function envoyerPourSignatureDg(Courrier $courrier, User $auteur, ?string $commentaire = null): void
    {
        $this->transitionnerSimple($courrier, 'en_attente_signature_dg', $auteur, 'envoye_signature_dg', $commentaire, $this->utilisateursAvecPrivilege('courriers.dga_signer'));
    }

    // Fait signer et clôturer directement par la DG.
    public function signerEtCloturer(Courrier $courrier, User $auteur, ?string $commentaire = null): void
    {
        $this->transitionnerSimple($courrier, 'traite', $auteur, 'signe_dg_cloture', $commentaire, $this->auteurDeLaDerniereAction($courrier, 'envoye_signature_dg'));
    }

    // Fait signer par la DG puis transmet à la trésorerie, pour un décaissement.
    public function signerEtEnvoyerTresorerie(Courrier $courrier, User $auteur, ?string $commentaire = null): void
    {
        $this->transitionnerSimple($courrier, 'en_attente_tresorerie', $auteur, 'signe_dg_tresorerie', $commentaire, $this->utilisateursAvecPrivilege('courriers.traiter_tresorerie'));
    }

    // Clôture à la trésorerie une fois le décaissement traité, et prévient la DG.
    public function traiterParTresorerie(Courrier $courrier, User $auteur, ?string $commentaire = null): void
    {
        $this->transitionnerSimple($courrier, 'traite', $auteur, 'traite_tresorerie', $commentaire, $this->auteurDeLaDerniereAction($courrier, 'signe_dg_tresorerie'));
    }

    // Met en attente d'information, avec un motif obligatoire.
    public function mettreEnAttente(Courrier $courrier, User $auteur, string $motif): void
    {
        $this->transitionnerSimple($courrier, 'en_attente_information', $auteur, 'mise_en_attente', $motif, $this->autrePartie($courrier, $auteur));
    }

    public function reprendre(Courrier $courrier, User $auteur): void
    {
        $this->transitionnerSimple($courrier, 'en_traitement', $auteur, 'reprise', null, $this->autrePartie($courrier, $auteur));
    }

    // Désigne la personne visée par une relance : la personne affectée, ou le responsable tant que le courrier est à affecter ou en validation.
    public function destinataireRelance(Courrier $courrier): ?User
    {
        return match ($courrier->statut) {
            'affecte', 'en_traitement', 'en_attente_information' => $courrier->affectationCourante?->collaborateur,
            'enregistre', 'en_validation' => $courrier->service?->responsable,
            default => null,
        };
    }

    // Relance à la main la personne affectée, en plus des relances automatiques, sans changer le statut.
    public function relancer(Courrier $courrier, User $auteur, ?string $message = null): User
    {
        $courrier->refresh();
        $affecte = $this->destinataireRelance($courrier);

        if ($affecte === null) {
            throw new RuntimeException("Relance impossible : courrier {$courrier->numero_reference} au statut « {$courrier->statut} » ou sans personne à relancer.");
        }

        CourrierHistorique::create([
            'courrier_id' => $courrier->id,
            'auteur_id' => $auteur->id,
            'action' => 'relance',
            'commentaire' => $message !== null && $message !== ''
                ? "Relance envoyée à {$affecte->name} - {$message}"
                : "Relance envoyée à {$affecte->name}",
        ]);

        $this->notifier($affecte, $courrier, 'relance', $auteur, $message ?: null);

        return $affecte;
    }

    // Rejette le courrier avec un motif obligatoire, pour que l'abandon soit tracé.
    public function rejeter(Courrier $courrier, User $auteur, string $motif): void
    {
        $this->transitionnerSimple($courrier, 'rejete', $auteur, 'rejet', $motif, $courrier->affectationCourante?->collaborateur);
    }

    // Retrouve le signataire DG d'une étape antérieure dans l'historique.
    private function auteurDeLaDerniereAction(Courrier $courrier, string $action): ?User
    {
        return CourrierHistorique::where('courrier_id', $courrier->id)
            ->where('action', $action)
            ->latest()
            ->first()
            ?->auteur;
    }

    // Donne l'autre personne du binôme responsable et collaborateur, sans jamais notifier l'auteur de l'action.
    private function autrePartie(Courrier $courrier, User $auteur): Collection
    {
        return collect([$courrier->service?->responsable, $courrier->service?->representantActif(), $courrier->affectationCourante?->collaborateur])
            ->filter()
            ->reject(fn (User $u) => $u->id === $auteur->id)
            ->unique('id')
            ->values();
    }

    // Fixe le délai de traitement : le chronomètre repart maintenant et la date limite suit sa fin.
    public function fixerDelai(Courrier $courrier, int $minutes, User $auteur, ?string $motif = null): void
    {
        if (! in_array($courrier->statut, self::statutsActifs(), true)) {
            throw new RuntimeException("Délai non modifiable depuis le statut « {$courrier->statut} ».");
        }

        $modification = $courrier->chrono_fin_le !== null;
        $fin = now()->addMinutes($minutes);

        DB::transaction(function () use ($courrier, $fin, $auteur, $motif, $modification, $minutes) {
            $courrier->update([
                'chrono_debut_le' => $courrier->chrono_debut_le ?? now(),
                'chrono_fin_le' => $fin,
                'echeance' => $fin->toDateString(),
            ]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => $modification ? 'delai_modifie' : 'delai_fixe',
                'commentaire' => trim(self::libelleDuree($minutes).' - échéance le '.$fin->format('d/m/Y H:i').($motif ? " - motif : {$motif}" : '')),
            ]);
        });
    }

    public static function libelleDuree(int $minutes): string
    {
        return $minutes % (24 * 60) === 0
            ? trans_choice(':n jour|:n jours', intdiv($minutes, 24 * 60), ['n' => intdiv($minutes, 24 * 60)])
            : trans_choice(':n heure|:n heures', intdiv($minutes, 60), ['n' => intdiv($minutes, 60)]);
    }

    // Permet au destinataire d'un pli confidentiel de le marquer remis et de le clôturer, hors des transitions normales.
    public function cloturerConfidentiel(Courrier $courrier, User $auteur): void
    {
        if (! $courrier->confidentiel_direct || $courrier->statut !== 'enregistre') {
            throw new RuntimeException("Clôture impossible : courrier non confidentiel ou statut « {$courrier->statut} ».");
        }

        DB::transaction(function () use ($courrier, $auteur) {
            $courrier->update(['statut' => 'traite', 'chrono_arrete_le' => now()]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'confidentiel_remis',
                'commentaire' => 'Pli confidentiel marqué comme remis par son destinataire.',
            ]);
        });

        $this->diffuserChangementStatut($courrier->id, 'traite');
    }

    // Reçoit les personnes à notifier pour cette transition, ou rien s'il n'y a personne.
    private function transitionnerSimple(Courrier $courrier, string $statutSuivant, User $auteur, string $action, ?string $commentaire = null, User|Collection|null $destinataires = null): void
    {
        $this->verifierTransition($courrier, $statutSuivant);

        DB::transaction(function () use ($courrier, $statutSuivant, $auteur, $action, $commentaire) {
            // Fige le chronomètre à la clôture, pour garder le temps réellement passé.
            $courrier->update(array_merge(
                ['statut' => $statutSuivant],
                in_array($statutSuivant, ['traite', 'rejete'], true) ? ['chrono_arrete_le' => now()] : [],
            ));

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => $action,
                'commentaire' => $commentaire,
            ]);
        });

        $this->diffuserChangementStatut($courrier->id, $statutSuivant);
        $this->notifier($destinataires, $courrier, $action, $auteur, $commentaire);
    }

    // Ne notifie jamais l'auteur de sa propre action, et garde le suiveur d'un service de suivi informé.
    private function memoriserSuivi(Courrier $courrier, Service $nouveauService, ?User $suiveur = null): void
    {
        $origine = $courrier->service;

        if ($origine !== null && $origine->suivi_transmissions && $origine->id !== $nouveauService->id) {
            CourrierSuivi::updateOrCreate(
                ['courrier_id' => $courrier->id, 'service_id' => $origine->id],
                $suiveur ? ['user_id' => $suiveur->id] : [],
            );
        }
    }

    // Oriente le courrier vers le service concerné, où il arrive à affecter, la personne qui l'a orienté en restant le suiveur.
    public function orienterVersService(Courrier $courrier, Service $cible, User $auteur): void
    {
        if (! in_array($courrier->statut, ['affecte', 'en_traitement'], true)) {
            throw new RuntimeException("Orientation impossible depuis le statut « {$courrier->statut} ».");
        }

        if ($cible->id === $courrier->service_id || ! $cible->actif || $cible->responsable_id === null) {
            throw new RuntimeException("Orientation impossible vers le service « {$cible->nom} ».");
        }

        $origine = $courrier->service?->nom;

        DB::transaction(function () use ($courrier, $cible, $auteur, $origine) {
            $this->memoriserSuivi($courrier, $cible, $auteur);

            $courrier->update(['statut' => 'enregistre', 'service_id' => $cible->id]);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $auteur->id,
                'action' => 'transmission',
                'commentaire' => trim("Orienté par {$auteur->name}".($origine ? " ({$origine})" : '')." vers le service {$cible->nom}"),
            ]);
        });

        $this->diffuserChangementStatut($courrier->id, 'enregistre');

        $courrierFrais = $courrier->fresh(['service', 'piecesJointes']);
        $this->deplacerFichiersVersService($courrierFrais);
        $this->notifier($cible->chefsEffectifs(), $courrierFrais, 'transmission', $auteur);
    }

    // Prévient aussi les services de suivi à chaque étape.
    private function notifierSuivi(Courrier $courrier, string $action, ?User $auteur, Collection $dejaPrevenus): void
    {
        if ($action === 'suivi') {
            return;
        }

        $suiveurs = User::whereIn('id', $courrier->idsResponsablesSuivi())->get()
            ->reject(fn (User $u) => $auteur?->id === $u->id || $dejaPrevenus->contains('id', $u->id));

        if ($suiveurs->isEmpty()) {
            return;
        }

        try {
            $etape = (new CourrierHistorique(['action' => $action]))->libelle();
            Notification::send($suiveurs, new CourrierNotification($courrier, 'suivi', $etape, $auteur));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function notifier(User|Collection|null $destinataires, Courrier $courrier, string $action, ?User $auteur = null, ?string $commentaire = null): void
    {
        $this->notifierSuivi($courrier, $action, $auteur, match (true) {
            $destinataires === null => collect(),
            $destinataires instanceof User => collect([$destinataires]),
            default => $destinataires,
        });

        $destinataires = match (true) {
            $destinataires === null => collect(),
            $destinataires instanceof User => collect([$destinataires]),
            default => $destinataires,
        };

        // Ne notifie pas le responsable qui traite lui-même le courrier de ses propres actions.
        $destinataires = $destinataires
            ->filter()
            ->reject(fn (User $user) => $auteur !== null && $user->id === $auteur->id)
            ->unique('id')
            ->values();

        if ($destinataires->isEmpty()) {
            return;
        }

        try {
            Notification::send($destinataires, new CourrierNotification($courrier, $action, $commentaire, $auteur));
        } catch (Throwable $e) {
            report($e);
        }
    }

    // Prévient tout utilisateur qui a le privilège concerné, pour les étapes sans destinataire unique.
    private function utilisateursAvecPrivilege(string $cle): Collection
    {
        return User::query()->get()->filter(fn (User $u) => $u->hasPrivilege($cle))->values();
    }

    // Archive automatiquement un courrier traité, sans auteur humain ni autorisation, depuis la tâche d'archivage.
    public function archiverAutomatiquement(Courrier $courrier): void
    {
        $this->verifierTransition($courrier, 'archive');

        DB::transaction(function () use ($courrier) {
            // Note la date d'archivage et l'échéance de conservation.
            $courrier->update(['statut' => 'archive', 'archive_le' => now()]);
            app(ConservationService::class)->appliquer($courrier);

            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => null,
                'action' => 'archivage_automatique',
                'commentaire' => 'Archivé automatiquement (courrier traité).',
            ]);
        });

        $this->diffuserChangementStatut($courrier->id, 'archive');

        // Lance la copie d'archive PDF/A en arrière-plan.
        if (config('services.archivage.pdfa_auto')) {
            ConvertirPdfaJob::dispatch($courrier->id)->afterCommit();
        }
    }

    // Émet une décharge quand quelqu'un emprunte l'original d'un courrier archivé, sans changer son statut ni prêter deux fois le même original.
    public function emettreDecharge(Courrier $courrier, User $emprunteur, User $emisPar, ?string $motif = null): Decharge
    {
        if ($courrier->statut !== 'archive') {
            throw new RuntimeException("Décharge impossible : le courrier n'est pas archivé (statut « {$courrier->statut} »).");
        }

        if (Decharge::where('courrier_id', $courrier->id)->whereNull('rendu_le')->exists()) {
            throw new RuntimeException('Décharge impossible : l\'original est déjà emprunté et non rendu.');
        }

        $decharge = DB::transaction(function () use ($courrier, $emprunteur, $emisPar, $motif) {
            $decharge = Decharge::create([
                'courrier_id' => $courrier->id,
                'emprunteur_id' => $emprunteur->id,
                'emis_par_id' => $emisPar->id,
                'lieu_rangement' => $courrier->dossierClassement?->emplacement(),
                'motif' => $motif,
                'emprunte_le' => now(),
            ]);

            // Trace la décharge émise dans l'historique du courrier.
            CourrierHistorique::create([
                'courrier_id' => $courrier->id,
                'auteur_id' => $emisPar->id,
                'action' => 'decharge_emise',
                'commentaire' => "Décharge {$decharge->numero_reference} émise - original emprunté par {$emprunteur->name}.",
            ]);

            return $decharge;
        });

        $this->notifier($emprunteur, $courrier, 'decharge_emise', $emisPar);

        return $decharge;
    }

    public function marquerDechargeRendue(Decharge $decharge, User $auteur): void
    {
        if ($decharge->estRendue()) {
            throw new RuntimeException('Cette décharge est déjà marquée comme rendue.');
        }

        DB::transaction(function () use ($decharge, $auteur) {
            $decharge->update(['rendu_le' => now()]);

            CourrierHistorique::create([
                'courrier_id' => $decharge->courrier_id,
                'auteur_id' => $auteur->id,
                'action' => 'decharge_rendue',
                'commentaire' => "Décharge {$decharge->numero_reference} - original rendu.",
            ]);
        });

        $this->notifier($decharge->emisPar, $decharge->courrier, 'decharge_rendue', $auteur);
    }

    // Diffuse le changement de statut au mieux, pour qu'une coupure du temps réel ne fasse pas échouer la transition déjà enregistrée.
    private function diffuserChangementStatut(int $courrierId, string $statut): void
    {
        try {
            CourrierStatutChange::dispatch($courrierId, $statut);
        } catch (Throwable $e) {
            report($e);
        }
    }

    // Refuse un statut qui saute une étape obligatoire, sans faire confiance à la vue.
    private function verifierTransition(Courrier $courrier, string $statutSuivant): void
    {
        $autorises = self::TRANSITIONS[$courrier->statut] ?? [];

        if (! in_array($statutSuivant, $autorises, true)) {
            throw new RuntimeException("Transition « {$courrier->statut} » → « {$statutSuivant} » non autorisée.");
        }
    }
}
