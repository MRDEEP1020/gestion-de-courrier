<?php

namespace App\Livewire\Backend;

use App\Models\OrganizationUnit;
use App\Models\Representation;
use App\Models\Service;
use App\Models\User;
use App\Notifications\OrganisationRattachementNotification;
use App\Services\ServiceReelSynchroniseur;
use Carbon\Carbon;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

// Gère l'organigramme de l'entreprise (sites, directions, départements, services) depuis un seul composant.
#[Title('Organisation')]
class OrganisationIndex extends Component
{
    use WithPagination;

    #[Url]
    public ?int $noeudId = null;

    public string $recherche = '';

    public string $filtreType = '';

    public string $filtreStatut = '';

    // Onglet affiché pour l'entité sélectionnée.
    public string $ongletDetail = 'utilisateurs';

    // ===== Fenêtre « Ajouter/Modifier une entité » =====
    public ?int $noeudEnEditionId = null;

    public ?int $parentPourCreationId = null;

    public string $nomNoeud = '';

    public string $codeNoeud = '';

    public string $typeNoeud = OrganizationUnit::TYPE_SITE;

    public string $descriptionNoeud = '';

    public ?int $responsableIdNoeud = null;

    public ?int $servicePontNoeud = null;

    // ===== Fenêtre « Déplacer » =====
    public ?int $noeudADeplacerId = null;

    public ?int $nouveauParentId = null;

    // ===== Onglet « Utilisateurs » =====
    public ?int $utilisateurAAjouterId = null;

    public string $roleUtilisateurAAjouter = '';

    // Permet de modifier la fonction d'un membre directement dans le tableau.
    public ?int $membreFonctionEditionId = null;

    public string $fonctionEdition = '';

    // Formulaire du représentant du chef.
    public ?int $representantId = null;

    public string $representationDebut = '';

    public string $representationFin = '';

    public string $representationMotif = '';

    public function mount(): void
    {
        $this->authorize('viewAny', OrganizationUnit::class);
        $this->representationDebut = now()->format('Y-m-d');
    }

    public function updated($nom): void
    {
        if ($nom === 'recherche' || $nom === 'filtreType' || $nom === 'filtreStatut') {
            $this->resetPage();
        }
    }

    // ===== Arborescence =====

    // Montre tout l'arbre à quiconque peut ouvrir la page.
    #[Computed]
    public function tousLesNoeuds(): Collection
    {
        return OrganizationUnit::query()
            ->withCount(['enfants', 'utilisateurs'])
            ->with(['responsable:id,name', 'service' => fn ($q) => $q->withCount('courriers')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function arbre(): array
    {
        $noeuds = $this->tousLesNoeuds;
        $parNiveauParent = $noeuds->groupBy('parent_id');

        $construire = function ($parentId) use (&$construire, $parNiveauParent) {
            return ($parNiveauParent->get($parentId) ?? collect())
                ->map(fn ($n) => ['noeud' => $n, 'enfants' => $construire($n->id)])
                ->values()->all();
        };

        return $construire(null);
    }

    // Cherche dans les entités et les utilisateurs rattachés, en indiquant le chemin de chaque résultat.
    #[Computed]
    public function resultatsRecherche(): Collection
    {
        if (trim($this->recherche) === '') {
            return collect();
        }

        $tousLesNoeuds = $this->tousLesNoeuds;
        $recherche = mb_strtolower($this->recherche);

        return $tousLesNoeuds
            ->filter(function (OrganizationUnit $noeud) use ($recherche) {
                if (str_contains(mb_strtolower($noeud->name), $recherche)
                    || str_contains(mb_strtolower($noeud->code ?? ''), $recherche)
                    || str_contains(mb_strtolower($noeud->description ?? ''), $recherche)) {
                    return true;
                }

                return $noeud->utilisateurs->contains(fn (User $u) => str_contains(mb_strtolower($u->name), $recherche));
            })
            ->when($this->filtreType !== '', fn ($c) => $c->where('type', $this->filtreType))
            ->when($this->filtreStatut !== '', fn ($c) => $c->where('status', $this->filtreStatut))
            ->map(fn (OrganizationUnit $noeud) => ['noeud' => $noeud, 'chemin' => $noeud->cheminComplet($tousLesNoeuds)])
            ->values();
    }

    public function selectionnerNoeud(?int $id): void
    {
        $this->noeudId = $id;
        $this->ongletDetail = 'utilisateurs';
        $this->annulerFonction();
        $this->reset('representantId', 'representationFin', 'representationMotif');
        $this->representationDebut = now()->format('Y-m-d');
        $this->resetValidation();
        $this->resetPage();
    }

    #[Computed]
    public function noeudSelectionne(): ?OrganizationUnit
    {
        if ($this->noeudId === null) {
            return null;
        }

        return OrganizationUnit::with(['responsable', 'service'])->find($this->noeudId);
    }

    // ===== Onglet « Utilisateurs » =====

    #[Computed]
    public function utilisateursDuNoeud()
    {
        if ($this->noeudSelectionne === null) {
            return null;
        }

        return $this->noeudSelectionne->utilisateurs()->orderBy('name')->paginate(10);
    }

    #[Computed]
    public function utilisateursDisponiblesPourAjout()
    {
        $noeud = $this->noeudSelectionne;

        if ($noeud === null) {
            return collect();
        }

        return User::query()->whereDoesntHave('organizationUnits', fn ($q) => $q->where('organization_unit_id', $noeud->id))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function ajouterUtilisateur(): void
    {
        $noeud = $this->noeudSelectionne;
        $this->authorize('manageUsers', $noeud);

        if (! $this->utilisateurAAjouterId) {
            $this->addError('utilisateurAAjouterId', __('Choisissez un utilisateur.'));

            return;
        }

        $noeud->utilisateurs()->syncWithoutDetaching([
            $this->utilisateurAAjouterId => ['role_in_unit' => $this->roleUtilisateurAAjouter ?: null],
        ]);

        // Prévient l'utilisateur rattaché.
        User::find($this->utilisateurAAjouterId)
            ?->notify(new OrganisationRattachementNotification($noeud, 'rattache', envoyePar: auth()->user()));

        $this->reset('utilisateurAAjouterId', 'roleUtilisateurAAjouter');
        unset($this->utilisateursDuNoeud, $this->utilisateursDisponiblesPourAjout, $this->tousLesNoeuds, $this->arbre, $this->noeudSelectionne);
        Flux::toast(variant: 'success', text: __('Utilisateur rattaché.'));
    }

    // Corrige la fonction d'un membre après son rattachement, en vérifiant qu'il appartient bien à l'entité.
    public function modifierFonction(int $userId): void
    {
        $noeud = $this->noeudSelectionne;
        $this->authorize('manageUsers', $noeud);

        $membre = $noeud->utilisateurs()->where('users.id', $userId)->firstOrFail();

        $this->membreFonctionEditionId = $membre->id;
        $this->fonctionEdition = (string) $membre->pivot->role_in_unit;
        $this->resetValidation('fonctionEdition');
    }

    public function enregistrerFonction(): void
    {
        $noeud = $this->noeudSelectionne;
        $this->authorize('manageUsers', $noeud);

        $this->validate(['fonctionEdition' => ['nullable', 'string', 'max:255']], [], ['fonctionEdition' => __('fonction')]);

        abort_unless($this->membreFonctionEditionId && $noeud->utilisateurs()->where('users.id', $this->membreFonctionEditionId)->exists(), 404);

        $noeud->utilisateurs()->updateExistingPivot($this->membreFonctionEditionId, ['role_in_unit' => trim($this->fonctionEdition) ?: null]);

        $this->annulerFonction();
        unset($this->utilisateursDuNoeud);
        Flux::toast(variant: 'success', text: __('Fonction mise à jour.'));
    }

    public function annulerFonction(): void
    {
        $this->reset('membreFonctionEditionId', 'fonctionEdition');
    }

    public function retirerUtilisateur(int $userId): void
    {
        $noeud = $this->noeudSelectionne;
        $this->authorize('manageUsers', $noeud);

        $noeud->utilisateurs()->detach($userId);

        unset($this->utilisateursDuNoeud, $this->utilisateursDisponiblesPourAjout, $this->tousLesNoeuds, $this->arbre, $this->noeudSelectionne);
        Flux::toast(variant: 'success', text: __('Utilisateur retiré de l\'unité.'));
    }

    public function definirCommeResponsable(int $userId, ServiceReelSynchroniseur $synchroniseur): void
    {
        $noeud = $this->noeudSelectionne;
        $this->authorize('update', $noeud);

        $avant = $noeud->only(['name', 'responsible_user_id']);
        $noeud->update(['responsible_user_id' => $userId]);

        // Fait suivre le responsable du service réel, qui reçoit les courriers et les alertes de délai.
        $synchroniseur->synchroniser($noeud, $avant);

        // Prévient le nouveau responsable.
        if ($avant['responsible_user_id'] !== $userId) {
            User::find($userId)?->notify(new OrganisationRattachementNotification($noeud, 'responsable', envoyePar: auth()->user()));
        }

        unset($this->tousLesNoeuds, $this->arbre, $this->noeudSelectionne);
        Flux::toast(variant: 'success', text: __('Responsable défini.'));
    }

    // ===== Représentant du chef absent (congé, mission) =====

    /** @return Collection<int, Representation> */
    #[Computed]
    public function representations(): Collection
    {
        $serviceId = $this->noeudSelectionne?->service_id;

        if ($serviceId === null) {
            return collect();
        }

        return Representation::with(['representant:id,name', 'titulaire:id,name', 'creePar:id,name', 'terminePar:id,name'])
            ->where('service_id', $serviceId)
            ->latest('debut_le')
            ->latest('id')
            ->limit(20)
            ->get();
    }

    #[Computed]
    public function representantsPotentiels(): Collection
    {
        return User::query()->where('actif', true)->orderBy('name')->get(['id', 'name']);
    }

    // Désigne le représentant du chef : il prend la relève dès le début choisi, jusqu'à la fin prévue ou jusqu'à ce qu'on y mette fin.
    public function definirRepresentant(): void
    {
        $noeud = $this->noeudSelectionne;
        abort_if($noeud === null, 404);
        $this->authorize('gererRepresentants', $noeud);

        $this->validate([
            'representantId' => ['required', 'integer', Rule::exists('users', 'id')->where('actif', true)],
            'representationDebut' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'representationFin' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:representationDebut'],
            'representationMotif' => ['nullable', 'string', 'max:255'],
        ], [], [
            'representantId' => __('représentant'),
            'representationDebut' => __('début'),
            'representationFin' => __('fin'),
            'representationMotif' => __('motif'),
        ]);

        $service = $noeud->service;
        $titulaireId = $service?->responsable_id;

        if ($titulaireId !== null && (int) $this->representantId === $titulaireId) {
            $this->addError('representantId', __('Choisissez une autre personne que le titulaire.'));

            return;
        }

        $debut = Carbon::createFromFormat('!Y-m-d', $this->representationDebut);
        // Commence tout de suite quand le début est aujourd'hui ; sinon au matin du jour choisi.
        $debut = $debut->isToday() ? now() : $debut->startOfDay();
        // Garde le dernier jour inclus.
        $fin = filled($this->representationFin) ? Carbon::createFromFormat('!Y-m-d', $this->representationFin)->endOfDay() : null;

        $representation = DB::transaction(function () use ($service, $titulaireId, $debut, $fin) {
            // Remplace la représentation en cours ou programmée : une seule à la fois par entité.
            Representation::where('service_id', $service->id)->nonTerminees()->lockForUpdate()->get()
                ->each(fn (Representation $ancienne) => $ancienne->update(['termine_le' => now(), 'termine_par_id' => auth()->id()]));

            return Representation::create([
                'service_id' => $service->id,
                'titulaire_id' => $titulaireId,
                'representant_id' => (int) $this->representantId,
                'debut_le' => $debut,
                'fin_le' => $fin,
                'motif' => trim($this->representationMotif) ?: null,
                'cree_par_id' => auth()->id(),
            ]);
        });

        $representation->representant?->notify(new OrganisationRattachementNotification(
            $noeud,
            'representant',
            envoyePar: auth()->user(),
            precision: $this->periodeRepresentation($representation),
        ));

        $this->reset('representantId', 'representationFin', 'representationMotif');
        $this->representationDebut = now()->format('Y-m-d');
        unset($this->representations);
        Flux::toast(variant: 'success', text: $representation->estActive()
            ? __(':nom représente maintenant le chef de l\'entité.', ['nom' => $representation->representant?->name])
            : __('Représentation programmée à partir du :date.', ['date' => $representation->debut_le->format('d/m/Y')]));
    }

    // Arrête la représentation avant la fin prévue, au retour du chef.
    public function terminerRepresentation(int $id): void
    {
        $noeud = $this->noeudSelectionne;
        abort_if($noeud === null, 404);
        $this->authorize('gererRepresentants', $noeud);

        $representation = Representation::where('service_id', $noeud->service_id)->nonTerminees()->findOrFail($id);
        $representation->update(['termine_le' => now(), 'termine_par_id' => auth()->id()]);

        $representation->representant?->notify(new OrganisationRattachementNotification(
            $noeud,
            'representation_terminee',
            envoyePar: auth()->user(),
            precision: $this->periodeRepresentation($representation),
        ));

        unset($this->representations);
        Flux::toast(variant: 'success', text: __('Représentation terminée : le chef reprend seul la direction de l\'entité.'));
    }

    private function periodeRepresentation(Representation $representation): string
    {
        $titulaire = $representation->titulaire?->name;
        $periode = $representation->finEffective()
            ? __('du :debut au :fin', ['debut' => $representation->debut_le->format('d/m/Y'), 'fin' => $representation->finEffective()->format('d/m/Y')])
            : __('à partir du :debut, jusqu\'à nouvel ordre', ['debut' => $representation->debut_le->format('d/m/Y')]);

        return $titulaire ? __(':periode, en l\'absence de :nom', ['periode' => $periode, 'nom' => $titulaire]) : $periode;
    }

    // ===== Créer / Modifier =====

    // Le type de l'entité découle toujours de son contexte, il n'est jamais choisi librement.
    private function modalPourType(string $type): string
    {
        return match ($type) {
            OrganizationUnit::TYPE_DIRECTION => 'organisation-form-direction',
            OrganizationUnit::TYPE_DEPARTMENT => 'organisation-form-department',
            OrganizationUnit::TYPE_SERVICE => 'organisation-form-service',
            OrganizationUnit::TYPE_SUB_SERVICE => 'organisation-form-sub-service',
            default => 'organisation-form-site',
        };
    }

    // Propose par défaut le type d'enfant qui correspond au parent, avec un bouton à part pour ajouter un département directement sous un site.
    public function ouvrirCreation(?int $parentId = null, ?string $typeForce = null): void
    {
        $parent = $parentId ? OrganizationUnit::findOrFail($parentId) : null;
        $this->authorize('create', [OrganizationUnit::class, $parent]);

        $this->reset(['noeudEnEditionId', 'nomNoeud', 'codeNoeud', 'descriptionNoeud', 'responsableIdNoeud', 'servicePontNoeud']);
        $this->typeNoeud = $typeForce ?? $parent?->typeEnfantPropose() ?? OrganizationUnit::TYPE_SITE;
        $this->parentPourCreationId = $parentId;
        $this->resetValidation();

        Flux::modal($this->modalPourType($this->typeNoeud))->show();
    }

    public function ouvrirModification(int $id): void
    {
        $noeud = OrganizationUnit::findOrFail($id);
        $this->authorize('update', $noeud);

        $this->noeudEnEditionId = $id;
        $this->parentPourCreationId = $noeud->parent_id;
        $this->nomNoeud = $noeud->name;
        $this->codeNoeud = $noeud->code ?? '';
        $this->typeNoeud = $noeud->type;
        $this->descriptionNoeud = $noeud->description ?? '';
        $this->responsableIdNoeud = $noeud->responsible_user_id;
        $this->servicePontNoeud = $noeud->service_id;
        $this->resetValidation();

        Flux::modal($this->modalPourType($this->typeNoeud))->show();
    }

    public function enregistrerNoeud(ServiceReelSynchroniseur $synchroniseur): void
    {
        $noeud = $this->noeudEnEditionId ? OrganizationUnit::findOrFail($this->noeudEnEditionId) : null;
        $parent = $this->parentPourCreationId ? OrganizationUnit::findOrFail($this->parentPourCreationId) : null;

        $this->authorize($noeud ? 'update' : 'create', $noeud ?? [OrganizationUnit::class, $parent]);

        // Refuse les relations incohérentes, côté serveur et pas seulement dans l'interface.
        $typesValides = OrganizationUnit::ORDRE_TYPES;
        $indexParent = $parent ? array_search($parent->type, $typesValides, true) : -1;

        $data = $this->validate([
            'nomNoeud' => ['required', 'string', 'max:255'],
            'codeNoeud' => ['nullable', 'string', 'max:30', 'unique:organization_units,code,'.($noeud?->id ?: 'NULL')],
            'typeNoeud' => ['required', 'in:'.implode(',', $typesValides)],
            'descriptionNoeud' => ['nullable', 'string'],
            'responsableIdNoeud' => ['nullable', 'integer', 'exists:users,id'],
            'servicePontNoeud' => ['nullable', 'integer', 'exists:services,id'],
        ]);

        if (array_search($data['typeNoeud'], $typesValides, true) <= $indexParent) {
            $this->addError('typeNoeud', __('Ce type n\'est pas cohérent avec l\'entité parente sélectionnée.'));

            return;
        }

        $attributs = [
            'name' => $data['nomNoeud'],
            'code' => $data['codeNoeud'] ?: null,
            'type' => $data['typeNoeud'],
            'parent_id' => $parent?->id,
            'description' => $data['descriptionNoeud'] ?: null,
            'responsible_user_id' => $data['responsableIdNoeud'] ?: null,
            'service_id' => $data['servicePontNoeud'] ?: null,
        ];

        $avant = $noeud?->only(['name', 'responsible_user_id']);

        $noeud ? $noeud->update($attributs) : $noeud = OrganizationUnit::create($attributs);

        // Crée ou relie le service réel pour le routage des courriers, et lui reporte nom, responsable et statut.
        $synchroniseur->synchroniser($noeud, $avant);

        Flux::modal($this->modalPourType($data['typeNoeud']))->close();
        $this->selectionnerNoeud($noeud->id);
        unset($this->tousLesNoeuds, $this->arbre);
        Flux::toast(variant: 'success', text: __('Entité enregistrée.'));
    }

    // ===== Déplacer =====

    public function ouvrirDeplacement(int $id): void
    {
        $noeud = OrganizationUnit::findOrFail($id);
        $this->authorize('update', $noeud);

        $this->noeudADeplacerId = $id;
        $this->nouveauParentId = $noeud->parent_id;

        Flux::modal('organisation-deplacement')->show();
    }

    public function deplacerNoeud(): void
    {
        $noeud = OrganizationUnit::findOrFail($this->noeudADeplacerId);
        $nouveauParent = $this->nouveauParentId ? OrganizationUnit::findOrFail($this->nouveauParentId) : null;

        $this->authorize('deplacer', [$noeud, $nouveauParent]);

        if ($nouveauParent && ($nouveauParent->id === $noeud->id
            || $noeud->estDescendantDe($nouveauParent->id, $this->tousLesNoeuds))) {
            Flux::toast(variant: 'danger', text: __('Déplacement impossible : cette entité ne peut pas devenir sa propre sous-entité.'));

            return;
        }

        $noeud->update(['parent_id' => $nouveauParent?->id]);

        Flux::modal('organisation-deplacement')->close();
        unset($this->tousLesNoeuds, $this->arbre, $this->noeudSelectionne);
        Flux::toast(variant: 'success', text: __('Entité déplacée.'));
    }

    // ===== Activer / Désactiver =====

    public function basculerStatut(int $id, ServiceReelSynchroniseur $synchroniseur): void
    {
        $noeud = OrganizationUnit::findOrFail($id);
        $this->authorize('deactivate', $noeud);

        $noeud->update(['status' => $noeud->estActif() ? OrganizationUnit::STATUT_INACTIF : OrganizationUnit::STATUT_ACTIF]);

        // Désactive le service réel seulement si aucune autre entité active ne l'utilise.
        $synchroniseur->synchroniser($noeud, $noeud->only(['name', 'responsible_user_id']));

        unset($this->tousLesNoeuds, $this->arbre, $this->noeudSelectionne);
        Flux::toast(variant: 'success', text: $noeud->estActif() ? __('Entité activée.') : __('Entité désactivée.'));
    }

    #[Computed]
    public function responsablesPotentiels()
    {
        return User::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function servicesReels()
    {
        return Service::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom']);
    }

    public function render()
    {
        return view('frontend::organisationIndex');
    }
}
