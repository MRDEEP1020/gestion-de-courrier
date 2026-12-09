<?php

namespace App\Models;

use App\Jobs\PreparerApercuJob;
use App\Jobs\ScellerFichierJob;
use App\Services\ApercuSecurise;
use App\Services\SlaCalculatorService;
use App\Services\WorkflowService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Courrier extends Model
{
    use SoftDeletes;

    // Donne une valeur par défaut en mémoire, car la création ne relit pas celle de la base.
    protected $attributes = [
        'confidentialite' => 1,
        'confidentiel_direct' => false,
    ];

    // Recalcule la date limite à chaque changement de l'une de ses sources, et réarme les alertes.
    protected static function booted(): void
    {
        static::saving(function (Courrier $courrier) {
            if (! $courrier->exists || $courrier->isDirty(['echeance', 'sla_jours', 'type_document', 'date_mouvement'])) {
                $courrier->date_limite = SlaCalculatorService::calculerDateLimite(
                    $courrier->echeance,
                    $courrier->sla_jours,
                    $courrier->type_document,
                    $courrier->date_mouvement,
                );
            }
        });

        // Réarme les alertes par une requête directe, car une instance déjà chargée ne verrait pas le changement.
        static::saved(function (Courrier $courrier) {
            if ($courrier->wasChanged('date_limite')) {
                $reinitialisation = ['alerte_risque_le' => null, 'alerte_retard_le' => null, 'alerte_escalade_le' => null];
                static::query()->whereKey($courrier->getKey())->update($reinitialisation);
                $courrier->setRawAttributes(array_merge($courrier->getAttributes(), $reinitialisation), true);
            }
        });

        // Scelle l'empreinte du fichier et prépare l'aperçu sécurisé dès qu'un fichier arrive, pas pour un simple déplacement.
        static::created(function (Courrier $courrier) {
            if (config('services.archivage.scellement_auto') && $courrier->fichier_path) {
                ScellerFichierJob::dispatch(EmpreinteFichier::TYPE_COURRIER, $courrier->id)->afterCommit();
            }

            if (config('services.archivage.apercu_auto') && $courrier->fichier_path) {
                PreparerApercuJob::dispatch(ApercuSecurise::TYPE_COURRIER, $courrier->id)->afterCommit();
            }
        });

        static::updated(function (Courrier $courrier) {
            if ($courrier->fichier_path && $courrier->documentRemplace && config('services.archivage.apercu_auto')) {
                app(ApercuSecurise::class)->invalider(ApercuSecurise::TYPE_COURRIER, $courrier->id);
                PreparerApercuJob::dispatch(ApercuSecurise::TYPE_COURRIER, $courrier->id)->afterCommit();
            }

            if (! config('services.archivage.scellement_auto')) {
                return;
            }

            // Recalcule l'empreinte après une nouvelle numérisation, même au même chemin.
            if ($courrier->fichier_path && ($courrier->wasChanged('fichier_path') || $courrier->documentRemplace)) {
                ScellerFichierJob::dispatch(EmpreinteFichier::TYPE_COURRIER, $courrier->id, $courrier->documentRemplace)->afterCommit();
            }

            if ($courrier->fichier_pdfa_path && $courrier->wasChanged('fichier_pdfa_path')) {
                ScellerFichierJob::dispatch(EmpreinteFichier::TYPE_COURRIER_PDFA, $courrier->id)->afterCommit();
            }
        });
    }

    // Indique qu'un nouveau fichier remplace l'ancien, pour recalculer l'empreinte et l'aperçu.
    public bool $documentRemplace = false;

    // Garde les courriers actifs dont l'échéance est dépassée, avec la même règle que le chronomètre affiché.
    public function scopeEnRetard(Builder $query): Builder
    {
        return $query
            ->whereIn('statut', WorkflowService::statutsActifs())
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereNotNull('chrono_fin_le')->where('chrono_fin_le', '<', now()))
                ->orWhere(fn ($q) => $q->whereNull('chrono_fin_le')->whereDate('date_limite', '<', today())));
    }

    // Même règle que scopeEnRetard, pour un courrier déjà chargé : actif et échéance dépassée.
    public function estEnRetard(): bool
    {
        if (! in_array($this->statut, WorkflowService::statutsActifs(), true)) {
            return false;
        }

        return $this->chrono_fin_le !== null
            ? \Illuminate\Support\Carbon::parse($this->chrono_fin_le)->isPast()
            : ($this->date_limite !== null && \Illuminate\Support\Carbon::parse($this->date_limite)->lt(today()));
    }

    // Échéance affichée dans les rapports : la fin du chronomètre, sinon la date limite.
    public function echeanceAffichee(): ?string
    {
        $date = $this->chrono_fin_le ?? $this->date_limite;

        return $date === null ? null : \Illuminate\Support\Carbon::parse($date)->format('d/m/Y');
    }

    // Garde les courriers acceptés par le service mais pas encore affectés, pour la carte « À affecter ».
    public function scopeAAffecter(Builder $query): Builder
    {
        return $query->where('statut', 'enregistre');
    }

    // Garde les courriers entrants enregistrés par un utilisateur, d'après l'historique.
    public function scopeEnregistresPar(Builder $query, User $user): Builder
    {
        return $query
            ->visiblePar($user)
            ->where('sens', 'entrant')
            ->whereHas('historiques', fn ($q) => $q->where('action', 'creation')->where('auteur_id', $user->id));
    }

    // Garde les courriers d'un onglet de « Mes courriers », l'onglet « acceptes » suivant le dernier transfert accepté.
    public function scopeOngletMesCourriers(Builder $query, string $onglet): Builder
    {
        return $onglet === 'acceptes'
            ? $query->whereHas('dernierTransfert', fn ($q) => $q->where('statut', TransfertService::ACCEPTE))
            : $query->where('statut', $onglet);
    }

    // Niveau de confidentialité entier de 1 à 5, comparé directement à celui de l'utilisateur.
    protected $fillable = [
        'numero_reference',
        // Scan d'origine, rangé sur le poste de numérisation.
        'brouillon_origine_id',
        'numero_tampon_detecte',
        'reference_externe',
        'sens',
        'date_mouvement',
        'echeance',
        'date_limite',
        'chrono_debut_le',
        'chrono_fin_le',
        'chrono_arrete_le',
        'alerte_risque_le',
        'alerte_retard_le',
        'alerte_escalade_le',
        'sla_jours',
        'expediteur_nom',
        'expediteur_fonction',
        'expediteur_organisation',
        'expediteur_telephone',
        'expediteur_email',
        'expediteur_adresse',
        'expediteur_rc',
        'expediteur_niu',
        'destinataire',
        'note_interne',
        'dossier_reference',
        'objet',
        'type_document',
        'sous_type_sinistre',
        'mode_reception',
        'type_traitement',
        'service_id',
        'direction_origine_id',
        'service_responsable_id',
        'dossier_classement_id',
        'statut',
        'priorite',
        'confidentialite',
        'confidentiel_direct',
        'fichier_path',
        'texte_ocr',
        'ocr_statut',
        'ocr_confiance',
        'ocr_traite_le',
        'classement_statut',
        'type_document_propose',
        'service_propose_id',
        'destinataire_transfert_id',
        'classement_regle_id',
        'classement_propose_le',
        'classement_analyse_le',
        // Conformité de l'archivage.
        'fichier_pdfa_path',
        'archive_le',
        'conserver_jusqua',
        'prolongation_annees',
        'gel_juridique',
    ];

    protected function casts(): array
    {
        return [
            'archive_le' => 'datetime',
            'conserver_jusqua' => 'date',
            'prolongation_annees' => 'integer',
            'gel_juridique' => 'boolean',
            // Date et heure de réception (2026-12-04) ; les délais partent toujours du début de cette journée.
            'date_mouvement' => 'datetime',
            'echeance' => 'date',
            'date_limite' => 'date',
            'chrono_debut_le' => 'datetime',
            'chrono_fin_le' => 'datetime',
            'chrono_arrete_le' => 'datetime',
            'alerte_risque_le' => 'datetime',
            'alerte_retard_le' => 'datetime',
            'alerte_escalade_le' => 'datetime',
            'confidentialite' => 'integer',
            'confidentiel_direct' => 'boolean',
            'ocr_traite_le' => 'datetime',
            'classement_propose_le' => 'datetime',
            'classement_analyse_le' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    // Direction d'origine du courrier, distincte du service qui le traite.
    public function directionOrigine(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'direction_origine_id');
    }

    // Service responsable du courrier, distinct du service qui le traite actuellement.
    public function serviceResponsable(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_responsable_id');
    }

    // Proposition du système, distincte de la valeur validée.
    public function servicePropose(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_propose_id');
    }

    // Dossier de classement du courrier, vide s'il n'est pas classé.
    public function dossierClassement(): BelongsTo
    {
        return $this->belongsTo(DossierClassement::class);
    }

    // Personne choisie par la réceptionniste pour le transfert, vide si le courrier n'a jamais été transféré.
    public function destinataireTransfert(): BelongsTo
    {
        return $this->belongsTo(User::class, 'destinataire_transfert_id');
    }

    public function regleClassement(): BelongsTo
    {
        return $this->belongsTo(RegleClassement::class, 'classement_regle_id');
    }

    // Étiquettes secondaires, venant d'une règle, de l'OCR ou saisies à la main.
    public function motsCles(): BelongsToMany
    {
        return $this->belongsToMany(MotCle::class, 'courrier_mot_cle')
            ->withPivot('source')
            ->orderBy('libelle');
    }

    // Services qui suivent le courrier après l'avoir transmis.
    public function suivis(): HasMany
    {
        return $this->hasMany(CourrierSuivi::class);
    }

    /** @return list<int> responsables des services de suivi ET personnes qui font le suivi */
    public function idsResponsablesSuivi(): array
    {
        $suivis = $this->suivis()->get(['service_id', 'user_id']);

        // Évite des requêtes répétées, car la vérification des droits passe ici à chaque fois.
        if ($suivis->isEmpty()) {
            return [];
        }

        return array_values(array_unique(array_merge(
            Service::whereIn('id', $suivis->pluck('service_id'))->whereNotNull('responsable_id')->pluck('responsable_id')->all(),
            $suivis->pluck('user_id')->filter()->all(),
        )));
    }

    // Historique du courrier, départagé par identifiant car plusieurs entrées arrivent dans la même seconde.
    public function historiques(): HasMany
    {
        return $this->hasMany(CourrierHistorique::class)->latest('created_at')->latest('id');
    }

    // Journal des affectations, la plus récente en tête.
    public function affectations(): HasMany
    {
        return $this->hasMany(Affectation::class)->latest('created_at');
    }

    // Affectation en cours, utilisable dans les requêtes.
    public function affectationCourante(): HasOne
    {
        return $this->hasOne(Affectation::class)->latestOfMany();
    }

    // Pièces jointes.
    public function piecesJointes(): HasMany
    {
        return $this->hasMany(PieceJointe::class)->latest('created_at');
    }

    // Historique des emprunts de l'original, la plus récente en tête.
    public function decharges(): HasMany
    {
        return $this->hasMany(Decharge::class)->latest('emprunte_le');
    }

    // Décharge en cours, un original ne pouvant être emprunté qu'une fois à la fois.
    public function dechargeActive(): HasOne
    {
        return $this->hasOne(Decharge::class)->whereNull('rendu_le')->latestOfMany('emprunte_le');
    }

    // Transferts vers un service, le plus récent en tête.
    public function transferts(): HasMany
    {
        return $this->hasMany(TransfertService::class)->latest('id');
    }

    // Transfert en cours ou dernier transfert décidé.
    public function dernierTransfert(): HasOne
    {
        return $this->hasOne(TransfertService::class)->latestOfMany();
    }

    // Indique que la remise et la signature de l'original sont faites, ou qu'il n'y a rien à attendre.
    public function dechargeTerminee(): bool
    {
        $transfert = $this->dernierTransfert;

        if ($transfert === null || ! $transfert->estAccepte()) {
            return true;
        }

        return $transfert->original_remis_le !== null && $transfert->reception_signee_le !== null;
    }

    // Indique que l'original a été remis au service, ou qu'il n'y a rien à remettre.
    public function originalRemis(): bool
    {
        $transfert = $this->dernierTransfert;

        return $transfert === null || ! $transfert->estAccepte() || $transfert->original_remis_le !== null;
    }

    // Donne le texte OCR seulement s'il est lisible, pour qu'il n'alimente pas le classement.
    public function texteOcrExploitable(): ?string
    {
        return $this->ocr_statut === 'reussi' ? $this->texte_ocr : null;
    }

    // Donne l'extension d'origine du fichier, pour choisir le bon aperçu.
    public function estUnDocumentPdf(): bool
    {
        return $this->fichier_path !== null
            && Str::lower(pathinfo($this->fichier_path, PATHINFO_EXTENSION)) === 'pdf';
    }

    // Donne l'auteur de la création d'après l'historique.
    public function estCreeParUtilisateur(User $user): bool
    {
        return $this->historiques()
            ->where('action', 'creation')
            ->where('auteur_id', $user->id)
            ->exists();
    }

    // Indique si l'utilisateur est directement impliqué dans ce courrier, ce qui ne lui donne aucun accès à lui seul.
    public function impliqueUtilisateur(User $user): bool
    {
        return $this->destinataire_transfert_id === $user->id
            // Inclut le représentant désigné pendant l'absence du chef.
            || ($this->service?->estDirigePar($user) ?? false)
            // Inclut le responsable d'une entité au-dessus, qui suit aussi ce courrier.
            || ($this->service_id !== null && in_array($this->service_id, $user->idsServicesSupervises(), true))
            || ($this->service_id !== null && in_array($this->service_id, $user->idsServicesSupervisesEnRepresentation(), true))
            || $this->affectationCourante?->user_id === $user->id
            // Inclut la personne qui a signé la décharge.
            || $this->dernierTransfert?->reception_signee_par_id === $user->id
            || $this->estCreeParUtilisateur($user);
    }

    // « 04/12/2026 à 10:30 » ; la date seule pour un ancien courrier enregistré sans heure (00:00).
    public function dateReceptionAffichee(): string
    {
        if ($this->date_mouvement === null) {
            return '-';
        }

        return $this->date_mouvement->format('H:i') === '00:00'
            ? $this->date_mouvement->format('d/m/Y')
            : $this->date_mouvement->format('d/m/Y').' '.__('à').' '.$this->date_mouvement->format('H:i');
    }

    // Donne l'échéance du chronomètre, fixée par le responsable ou à la fin de la date limite.
    public function chronoDebut(): ?CarbonInterface
    {
        return $this->chrono_debut_le ?? $this->date_mouvement?->copy()->startOfDay();
    }

    public function chronoFin(): ?CarbonInterface
    {
        return $this->chrono_fin_le ?? $this->date_limite?->copy()->endOfDay();
    }

    // Indique si le service du courrier a déjà été validé, d'après l'historique.
    public function estTransferePar(User $user): bool
    {
        return $this->destinataire_transfert_id === $user->id
            || $this->historiques()->where('action', 'service_valide_dga')->where('auteur_id', $user->id)->exists();
    }

    // Donne le segment de service du chemin de stockage, avec un dossier d'attente avant l'acceptation du transfert.
    public const SEGMENT_SERVICE_EN_ATTENTE = '_en_attente';

    // Donne le libellé de chaque statut, utilisé partout.
    public const LIBELLES_STATUT = [
        'en_attente_de_transfert' => 'En attente de transfert',
        'en_cours_de_transfert' => 'En attente d\'acceptation',
        'enregistre' => 'Accepté - à affecter',
        'affecte' => 'Affecté',
        'en_traitement' => 'En traitement',
        'en_validation' => 'En validation',
        'en_attente_information' => 'En attente d\'information',
        // Circuits Signature DG et Trésorerie.
        'en_attente_signature_dg' => 'En attente de signature DG',
        'en_attente_tresorerie' => 'En attente de traitement (trésorerie)',
        'traite' => 'Traité',
        'archive' => 'Archivé',
        'rejete' => 'Rejeté',
    ];

    public static function libelleStatut(?string $statut): string
    {
        return isset(self::LIBELLES_STATUT[$statut])
            ? __(self::LIBELLES_STATUT[$statut])
            : str_replace('_', ' ', (string) $statut);
    }

    public function segmentClassement(): string
    {
        return $this->service?->code ?? self::SEGMENT_SERVICE_EN_ATTENTE;
    }

    // Restreint un utilisateur qui a un périmètre aux courriers de son service, sans toucher à ceux qui n'ont pas de service.
    public function estDansLePerimetreDe(User $user): bool
    {
        $perimetre = $user->organizationUnitsPerimetre;

        if ($perimetre->isEmpty() || $this->service_id === null) {
            return true;
        }

        return in_array($this->service_id, OrganizationUnit::idsServicesReelsSousArbre($perimetre), true);
    }

    // Limite les courriers à ce que l'utilisateur peut voir, selon ses privilèges, de la même façon que la règle d'accès.
    public function scopeVisiblePar(Builder $query, User $user, bool $avecTransfertsTraites = true): Builder
    {
        return $query
            ->where('confidentialite', '<=', $user->niveauConfidentialiteEffectif())
            ->unless($user->hasPrivilege('courriers.voir_tout'), fn ($q) => $q->where(function ($q) use ($user, $avecTransfertsTraites) {
                $q->whereRaw('1 = 0');

                if ($user->hasPrivilege('courriers.voir_service')) {
                    $q->orWhereHas('service', fn ($q) => $q->where('responsable_id', $user->id));

                    // Inclut les services qui suivent le courrier qu'ils ont transmis.
                    $q->orWhereHas('suivis.service', fn ($q) => $q->where('responsable_id', $user->id));

                    // Inclut les services des unités placées sous une entité qu'il dirige, en lecture seule.
                    if (! empty($servicesSupervises = $user->idsServicesSupervises())) {
                        $q->orWhereIn('service_id', $servicesSupervises);
                    }
                }

                // Inclut l'entité dont l'utilisateur remplace le chef absent, et les unités placées sous elle.
                if (! empty($servicesRepresentes = $user->idsServicesSupervisesEnRepresentation())) {
                    $q->orWhereIn('service_id', $servicesRepresentes);
                }

                // Inclut les courriers dont l'utilisateur a signé la décharge.
                $q->orWhereHas('dernierTransfert', fn ($q) => $q->where('reception_signee_par_id', $user->id));

                if ($user->hasPrivilege('courriers.voir_propre')) {
                    $q->orWhereHas('historiques', fn ($q) => $q->where('action', 'creation')->where('auteur_id', $user->id));
                }

                if ($user->hasPrivilege('courriers.voir_affecte')) {
                    $q->orWhereHas('affectationCourante', fn ($q) => $q->where('user_id', $user->id));
                    // Inclut le suivi par la personne qui a orienté le courrier.
                    $q->orWhereHas('suivis', fn ($q) => $q->where('user_id', $user->id));
                }

                // Laisse au responsable du service la vue sur un courrier transféré.

                // Inclut un pli confidentiel envoyé directement à l'utilisateur.
                if ($user->hasPrivilege('courriers.voir_confidentiel_recu')) {
                    $q->orWhere(fn ($q) => $q->where('confidentiel_direct', true)->where('destinataire_transfert_id', $user->id));
                }

                // Inclut les courriers que cette personne a transférés.
                if ($avecTransfertsTraites && $user->hasPrivilege('courriers.voir_transferes')) {
                    $q->orWhere('destinataire_transfert_id', $user->id)
                        ->orWhereHas('historiques', fn ($q) => $q->where('action', 'service_valide_dga')->where('auteur_id', $user->id));
                }
            }))
            // Applique l'accès par dossier, sauf pour qui a tous les accès ou pour les acteurs du courrier.
            ->when(! $user->hasPrivilege('dossiers_classement.gerer_tout'), fn ($q) => $q->where(fn ($q) => $q
                ->whereNull('dossier_classement_id')
                ->orWhere('destinataire_transfert_id', $user->id)
                ->orWhereHas('service', fn ($q) => $q->where('responsable_id', $user->id))
                ->when(! empty($user->idsServicesSupervises()), fn ($q) => $q->orWhereIn('service_id', $user->idsServicesSupervises()))
                ->when(! empty($user->idsServicesRepresentes()), fn ($q) => $q->orWhereIn('service_id', $user->idsServicesRepresentes()))
                ->when(! empty($user->idsServicesSupervisesEnRepresentation()), fn ($q) => $q->orWhereIn('service_id', $user->idsServicesSupervisesEnRepresentation()))
                ->orWhereHas('dernierTransfert', fn ($q) => $q->where('reception_signee_par_id', $user->id))
                ->orWhereHas('affectationCourante', fn ($q) => $q->where('user_id', $user->id))
                ->orWhereHas('historiques', fn ($q) => $q->where('action', 'creation')->where('auteur_id', $user->id))
                ->orWhereHas('dossierClassement', fn ($q) => $q
                    ->where('cree_par_id', $user->id)
                    ->orWhere('responsable_id', $user->id)
                    ->orWhereHas('utilisateursAutorises', fn ($q) => $q->where('users.id', $user->id)))))
            // Applique le périmètre organisationnel seulement aux courriers qui ont un service.
            ->when($user->organizationUnitsPerimetre->isNotEmpty(), fn ($q) => $q
                ->where(fn ($q) => $q
                    ->whereNull('service_id')
                    ->orWhereIn('service_id', OrganizationUnit::idsServicesReelsSousArbre($user->organizationUnitsPerimetre))));
    }
}
