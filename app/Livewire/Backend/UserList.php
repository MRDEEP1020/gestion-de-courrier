<?php

namespace App\Livewire\Backend;

use App\Models\OrganizationUnit;
use App\Models\Privilege;
use App\Models\Profil;
use App\Models\Service;
use App\Models\User;
use App\Notifications\CompteUtilisateurNotification;
use App\Services\AvatarService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

// Page « Utilisateurs & Accès » : tableau des utilisateurs avec des fenêtres pour ajouter, modifier et gérer les permissions.
#[Title('Utilisateurs & Accès')]
class UserList extends Component
{
    use WithFileUploads, WithPagination;

    // ===== Table =====
    public string $recherche = '';

    // Filtre par département de l'organigramme.
    public ?int $departementFiltreId = null;

    // Permet d'ouvrir la page depuis le lien « Voir les utilisateurs » des profils.
    #[Url]
    public ?int $profilFiltreId = null;

    public string $statutFiltre = '';

    public ?int $confidentialiteFiltreId = null;

    public string $colonneTri = 'name';

    public string $sensTri = 'asc';

    // ===== Fenêtre « Ajouter un utilisateur » =====
    public string $ajoutNom = '';

    public string $ajoutPrenom = '';

    public string $ajoutEmail = '';

    public string $ajoutTelephone = '';

    public string $ajoutPoste = '';

    // Choisit le service par une cascade site, département, service, dont on déduit le service réel de l'utilisateur.
    public ?int $ajoutSiteSelectionneId = null;

    // Niveau Direction facultatif, comme le site.
    public ?int $ajoutDirectionSelectionneeId = null;

    public ?int $ajoutDepartementSelectionneId = null;

    public ?int $ajoutUniteSelectionneeId = null;

    public ?int $ajoutProfilId = null;

    public int $ajoutNiveauConfidentialite = 1;

    public bool $ajoutActif = true;

    public $ajoutPhoto = null;

    // ===== Fenêtre « Modifier l'utilisateur » =====
    public ?int $utilisateurEditionId = null;

    // Nom et prénom sont séparés à l'affichage puis recombinés à l'enregistrement.
    public string $editionNom = '';

    public string $editionPrenom = '';

    public string $editionEmail = '';

    public string $editionTelephone = '';

    public string $editionPoste = '';

    // Même cascade que pour l'ajout, avec ses propres propriétés.
    public ?int $editionSiteSelectionneId = null;

    // Niveau Direction facultatif, comme le site.
    public ?int $editionDirectionSelectionneeId = null;

    public ?int $editionDepartementSelectionneId = null;

    public ?int $editionUniteSelectionneeId = null;

    // Garde la cascade telle qu'elle était à l'ouverture, pour savoir si l'administrateur l'a modifiée.
    public array $editionCascadeInitiale = [];

    public ?int $editionProfilId = null;

    public int $editionNiveauConfidentialite = 1;

    public bool $editionActif = true;

    public $editionPhoto = null;

    // ===== Fenêtre « Gestion des permissions » =====
    public string $modulePermissionSelectionne = 'courriers';

    public string $recherchePermission = '';

    // ===== Onglet « Destinataires de transfert » =====
    public string $rechercheDestinatairesDisponibles = '';

    public string $rechercheDestinatairesAssignes = '';

    public array $selectionDestinatairesDisponibles = [];

    public array $selectionDestinatairesAssignes = [];

    // Même principe pour les services, car un pli confidentiel peut être adressé à tout un service.
    public string $rechercheServicesDisponibles = '';

    public string $rechercheServicesAssignes = '';

    public array $selectionServicesDisponibles = [];

    public array $selectionServicesAssignes = [];

    // ===== Onglet « Périmètre d'accès » =====
    public string $recherchePerimetreDisponibles = '';

    public string $recherchePerimetreAssignes = '';

    public array $selectionPerimetreDisponibles = [];

    public array $selectionPerimetreAssignes = [];

    // Deux niveaux de droit : gérer les utilisateurs (accès à la page) et gérer les privilèges (créer un compte, changer profil, périmètre et permissions).
    public function mount(): void
    {
        $this->authorize('gererUtilisateurs', Privilege::class);

        // Ouvre directement la fenêtre du compte demandé dans le lien, après avoir revérifié les droits.
        if ($id = request()->integer('modifier')) {
            $this->ouvrirEdition($id);
        }
    }

    // Protège un compte qui détient le privilège de gérer les privilèges, pour qu'on ne puisse pas le prendre en changeant son email.
    public function peutGererCompte(User $cible): bool
    {
        if (Auth::user()->can('gerer', Privilege::class)) {
            return true;
        }

        return $cible->profil?->nom !== 'Administrateur' && ! $cible->hasPrivilege('privileges.gerer');
    }

    // Limite le changement d'email aux comptes dont les droits ne dépassent pas les siens, pour empêcher une prise de contrôle par « Mot de passe oublié ».
    public function peutChangerEmail(User $cible): bool
    {
        $acteur = Auth::user();

        if ($acteur->can('gerer', Privilege::class)) {
            return true;
        }

        return $this->peutGererCompte($cible)
            && $cible->privilegesCles()->diff($acteur->privilegesCles())->isEmpty()
            && $cible->niveauConfidentialiteEffectif() <= $acteur->niveauConfidentialiteEffectif();
    }

    private function autoriserCompte(User $cible): void
    {
        $this->authorize('gererUtilisateurs', Privilege::class);

        abort_unless($this->peutGererCompte($cible), 403);
    }

    public function updatingRecherche(): void
    {
        $this->resetPage();
    }

    public function updatingDepartementFiltreId(): void
    {
        $this->resetPage();
    }

    // Quand un niveau de la cascade change, vide les niveaux dépendants et recalcule le service réel.
    public function updated($nom): void
    {
        if ($nom === 'ajoutSiteSelectionneId') {
            $this->reset('ajoutDirectionSelectionneeId', 'ajoutDepartementSelectionneId', 'ajoutUniteSelectionneeId');
        } elseif ($nom === 'ajoutDirectionSelectionneeId') {
            $this->reset('ajoutDepartementSelectionneId', 'ajoutUniteSelectionneeId');
        } elseif ($nom === 'ajoutDepartementSelectionneId') {
            $this->reset('ajoutUniteSelectionneeId');
        } elseif ($nom === 'editionSiteSelectionneId') {
            $this->reset('editionDirectionSelectionneeId', 'editionDepartementSelectionneId', 'editionUniteSelectionneeId');
        } elseif ($nom === 'editionDirectionSelectionneeId') {
            $this->reset('editionDepartementSelectionneId', 'editionUniteSelectionneeId');
        } elseif ($nom === 'editionDepartementSelectionneId') {
            $this->reset('editionUniteSelectionneeId');
        }
    }

    public function updatingProfilFiltreId(): void
    {
        $this->resetPage();
    }

    public function updatingStatutFiltre(): void
    {
        $this->resetPage();
    }

    public function updatingConfidentialiteFiltreId(): void
    {
        $this->resetPage();
    }

    public function reinitialiserFiltres(): void
    {
        $this->reset(['recherche', 'departementFiltreId', 'profilFiltreId', 'statutFiltre', 'confidentialiteFiltreId']);
        $this->resetPage();
    }

    public function trierPar(string $colonne): void
    {
        if ($this->colonneTri === $colonne) {
            $this->sensTri = $this->sensTri === 'asc' ? 'desc' : 'asc';
        } else {
            $this->colonneTri = $colonne;
            $this->sensTri = 'asc';
        }
    }

    // Pagine toujours la liste, car elle peut contenir toute l'entreprise.
    #[Computed]
    public function utilisateurs()
    {
        // N'autorise le tri que sur une liste de colonnes connues.
        $colonnesTriables = ['name', 'email', 'derniere_connexion_le'];
        $colonne = in_array($this->colonneTri, $colonnesTriables, true) ? $this->colonneTri : 'name';

        return User::query()
            // Charge les privilèges du profil et les privilèges directs pour vérifier chaque ligne.
            ->with(['profil.privileges', 'privilegesDirectes', 'organizationUnits'])
            ->when($this->recherche !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$this->recherche}%")
                ->orWhere('email', 'like', "%{$this->recherche}%")))
            // Filtre par département selon le service, le rattachement de travail ou le fait d'en être responsable.
            ->when($this->departementFiltreId, function ($q) {
                $departement = OrganizationUnit::find($this->departementFiltreId);

                if ($departement === null) {
                    return;
                }

                $sousArbre = collect([$departement]);
                $idsServices = OrganizationUnit::idsServicesReelsSousArbre($sousArbre);
                $idsNoeuds = OrganizationUnit::idsSousArbre($sousArbre);
                $idsResponsables = OrganizationUnit::query()->whereIn('id', $idsNoeuds)->whereNotNull('responsible_user_id')->pluck('responsible_user_id');

                $q->where(fn ($q) => $q
                    ->whereIn('service_id', $idsServices)
                    ->orWhereHas('organizationUnits', fn ($q) => $q->whereIn('organization_units.id', $idsNoeuds))
                    ->orWhereIn('id', $idsResponsables));
            })
            ->when($this->profilFiltreId, fn ($q) => $q->where('profil_id', $this->profilFiltreId))
            ->when($this->statutFiltre !== '', fn ($q) => $q->where('actif', $this->statutFiltre === 'actif'))
            ->when($this->confidentialiteFiltreId, fn ($q) => $q->where('niveau_confidentialite', $this->confidentialiteFiltreId))
            ->orderBy($colonne, $this->sensTri === 'desc' ? 'desc' : 'asc')
            ->paginate(10);
    }

    // Propose les mêmes niveaux de cascade que sur la fiche d'un courrier, avec un jeu par fenêtre.
    #[Computed]
    public function sitesDisponibles()
    {
        return OrganizationUnit::query()
            ->where('type', OrganizationUnit::TYPE_SITE)
            ->where('status', OrganizationUnit::STATUT_ACTIF)
            ->orderBy('name')
            ->get();
    }

    // Niveau Direction facultatif, comme le reste de la cascade.
    #[Computed]
    public function ajoutDirectionsDisponibles()
    {
        return OrganizationUnit::enfantsActifsDe($this->ajoutSiteSelectionneId, OrganizationUnit::TYPE_DIRECTION);
    }

    #[Computed]
    public function ajoutDepartementsDisponibles()
    {
        // Inclut les services rattachés directement.
        return OrganizationUnit::niveauDepartementSous($this->ajoutDirectionSelectionneeId ?? $this->ajoutSiteSelectionneId);
    }

    #[Computed]
    public function ajoutUnitesDisponibles()
    {
        return OrganizationUnit::unitesSous($this->ajoutDepartementSelectionneId);
    }

    // Niveau Direction facultatif, comme le reste de la cascade.
    #[Computed]
    public function editionDirectionsDisponibles()
    {
        return OrganizationUnit::enfantsActifsDe($this->editionSiteSelectionneId, OrganizationUnit::TYPE_DIRECTION);
    }

    #[Computed]
    public function editionDepartementsDisponibles()
    {
        // Inclut les services rattachés directement.
        return OrganizationUnit::niveauDepartementSous($this->editionDirectionSelectionneeId ?? $this->editionSiteSelectionneId);
    }

    #[Computed]
    public function editionUnitesDisponibles()
    {
        return OrganizationUnit::unitesSous($this->editionDepartementSelectionneId);
    }

    // Liste les départements pour le filtre du tableau.
    #[Computed]
    public function departementsFiltrables()
    {
        return OrganizationUnit::query()
            ->where('type', OrganizationUnit::TYPE_DEPARTMENT)
            ->where('status', OrganizationUnit::STATUT_ACTIF)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    // Charge les entités une seule fois pour toute la page, avec leur responsable.
    #[Computed]
    public function tousLesNoeudsOrganisation(): Collection
    {
        return OrganizationUnit::query()->get(['id', 'parent_id', 'type', 'service_id', 'name', 'responsible_user_id']);
    }

    #[Computed]
    public function departementLabelParServiceId(): array
    {
        return OrganizationUnit::departementLabelParServiceId($this->tousLesNoeudsOrganisation);
    }

    // Détermine le département d'un utilisateur : d'abord s'il est responsable d'une entité, puis son rattachement de travail, puis son service.
    public function departementLabelDe(User $utilisateur): ?string
    {
        $tousLesNoeuds = $this->tousLesNoeudsOrganisation;

        $noeudResponsable = $tousLesNoeuds->firstWhere('responsible_user_id', $utilisateur->id);

        if ($noeudResponsable !== null) {
            $departement = $noeudResponsable->departementOuAncetreDepartement($tousLesNoeuds);

            if ($departement !== null) {
                return $departement->name;
            }
        }

        $membre = $utilisateur->organizationUnits->firstWhere('pivot.is_primary', true)
            ?? $utilisateur->organizationUnits->first();

        if ($membre !== null) {
            $noeudComplet = $tousLesNoeuds->firstWhere('id', $membre->id) ?? $membre;
            $departement = $noeudComplet->departementOuAncetreDepartement($tousLesNoeuds);

            if ($departement !== null) {
                return $departement->name;
            }
        }

        return $this->departementLabelParServiceId[$utilisateur->service_id] ?? null;
    }

    // Retient le niveau le plus fin choisi dans la cascade, jusqu'à la Direction générale.
    private static function noeudRetenu(?int $siteId, ?int $directionId, ?int $departementId, ?int $uniteId): ?int
    {
        return $uniteId ?: $departementId ?: $directionId ?: $siteId;
    }

    // Trouve le service réel de l'entité retenue.
    private function resoudreServiceDepuisCascade(?int $noeudId): ?int
    {
        return $noeudId ? OrganizationUnit::find($noeudId)?->service_id : null;
    }

    // Fait de l'entité choisie le rattachement principal de l'utilisateur, ou détache l'ancien si la cascade est vidée.
    private function synchroniserRattachementPrincipal(User $user, ?int $noeudId): void
    {
        $ancienPrincipal = $user->organizationUnits()->wherePivot('is_primary', true)->first();

        if ($ancienPrincipal && $ancienPrincipal->id !== $noeudId) {
            $user->organizationUnits()->detach($ancienPrincipal->id);
        }

        if ($noeudId === null) {
            return;
        }

        if ($user->organizationUnits()->where('organization_units.id', $noeudId)->exists()) {
            $user->organizationUnits()->updateExistingPivot($noeudId, ['is_primary' => true]);
        } else {
            $user->organizationUnits()->attach($noeudId, ['is_primary' => true]);
        }
    }

    // Préremplit la cascade avec la même position que la colonne « Département » du tableau.
    private function preselectionnerCascadeEdition(User $user): void
    {
        $this->reset('editionSiteSelectionneId', 'editionDirectionSelectionneeId', 'editionDepartementSelectionneId', 'editionUniteSelectionneeId');

        $membre = $user->organizationUnits->firstWhere('pivot.is_primary', true) ?? $user->organizationUnits->first();

        $courant = OrganizationUnit::where('responsible_user_id', $user->id)->first()
            ?? ($membre ? OrganizationUnit::find($membre->id) : null)
            ?? ($user->service_id ? OrganizationUnit::where('service_id', $user->service_id)->first() : null);

        $this->remplirCascadeEditionDepuis($courant);
    }

    private function cascadeEdition(): array
    {
        return [$this->editionSiteSelectionneId, $this->editionDirectionSelectionneeId, $this->editionDepartementSelectionneId, $this->editionUniteSelectionneeId];
    }

    // Remonte l'entité courante puis ses ancêtres.
    private function remplirCascadeEditionDepuis(?OrganizationUnit $courant): void
    {
        $selection = OrganizationUnit::selectionCascade($courant);

        $this->editionSiteSelectionneId = $selection['site'];
        $this->editionDirectionSelectionneeId = $selection['direction'];
        $this->editionDepartementSelectionneId = $selection['departement'];
        $this->editionUniteSelectionneeId = $selection['unite'];
    }

    #[Computed]
    public function profils()
    {
        return Profil::query()->orderBy('nom')->get(['id', 'nom']);
    }

    // ===== Ajouter un utilisateur =====
    public function ouvrirAjout(): void
    {
        $this->authorize('gerer', Privilege::class);

        $this->reset(['ajoutNom', 'ajoutPrenom', 'ajoutEmail', 'ajoutTelephone', 'ajoutPoste', 'ajoutSiteSelectionneId', 'ajoutDirectionSelectionneeId', 'ajoutDepartementSelectionneId', 'ajoutUniteSelectionneeId', 'ajoutProfilId', 'ajoutPhoto']);
        $this->ajoutNiveauConfidentialite = 1;
        $this->ajoutActif = true;
        $this->resetValidation();

        Flux::modal('user-ajout')->show();
    }

    public function ajouter(AvatarService $avatars): void
    {
        $this->authorize('gerer', Privilege::class);

        $data = $this->validate([
            'ajoutNom' => ['required', 'string', 'max:255'],
            'ajoutPrenom' => ['required', 'string', 'max:255'],
            'ajoutEmail' => ['required', 'email', 'max:255', 'unique:users,email'],
            'ajoutTelephone' => ['nullable', 'string', 'max:30'],
            'ajoutPoste' => ['nullable', 'string', 'max:255'],
            'ajoutProfilId' => ['required', 'exists:profils,id'],
            'ajoutNiveauConfidentialite' => ['required', 'integer', 'between:1,'.User::niveauConfidentialiteMax()],
            'ajoutPhoto' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:2048'],
        ], [], [
            'ajoutNom' => __('nom'),
            'ajoutPrenom' => __('prénom'),
            'ajoutEmail' => __('email'),
            'ajoutProfilId' => __('profil'),
        ]);

        // Exige une entité, revérifiée côté serveur.
        $noeudId = self::noeudRetenu($this->ajoutSiteSelectionneId, $this->ajoutDirectionSelectionneeId, $this->ajoutDepartementSelectionneId, $this->ajoutUniteSelectionneeId);

        if ($noeudId === null) {
            $this->addError('ajoutEntite', __('Choisissez la direction, le département ou le service de cet utilisateur.'));

            return;
        }

        $user = User::create([
            'name' => trim("{$data['ajoutNom']} {$data['ajoutPrenom']}"),
            'email' => $data['ajoutEmail'],
            'telephone' => $data['ajoutTelephone'] ?: null,
            'poste' => $data['ajoutPoste'] ?: null,
            'service_id' => $this->resoudreServiceDepuisCascade($noeudId),
            'profil_id' => $data['ajoutProfilId'],
            'niveau_confidentialite' => $data['ajoutNiveauConfidentialite'],
            'actif' => $this->ajoutActif,
            // Génère un mot de passe aléatoire, que l'utilisateur remplace via le lien de réinitialisation.
            'password' => Hash::make(Str::random(40)),
        ]);

        $this->synchroniserRattachementPrincipal($user, $noeudId);

        if ($this->ajoutPhoto) {
            $avatars->televerser($user, $this->ajoutPhoto);
        }

        Password::sendResetLink(['email' => $user->email]);

        unset($this->utilisateurs);
        Flux::modal('user-ajout')->close();
        Flux::toast(variant: 'success', text: __('Utilisateur créé - un email pour définir son mot de passe lui a été envoyé.'));
    }

    // ===== Modifier un utilisateur =====
    public function ouvrirEdition(int $id): void
    {
        $user = User::findOrFail($id);
        $this->autoriserCompte($user);

        // Sépare le nom au premier espace, car il n'existe pas de colonne prénom.
        $morceaux = explode(' ', $user->name, 2);

        $this->utilisateurEditionId = $user->id;
        $this->editionNom = $morceaux[0] ?? '';
        $this->editionPrenom = $morceaux[1] ?? '';
        $this->editionEmail = $user->email;
        $this->editionTelephone = $user->telephone ?? '';
        $this->editionPoste = $user->poste ?? '';
        $this->preselectionnerCascadeEdition($user);
        $this->editionCascadeInitiale = $this->cascadeEdition();
        $this->editionProfilId = $user->profil_id;
        $this->editionNiveauConfidentialite = $user->niveau_confidentialite;
        $this->editionActif = $user->actif;
        $this->editionPhoto = null;
        $this->resetValidation();
        $this->reset(['selectionDestinatairesDisponibles', 'selectionDestinatairesAssignes', 'selectionServicesDisponibles', 'selectionServicesAssignes', 'selectionPerimetreDisponibles', 'selectionPerimetreAssignes', 'recherchePerimetreDisponibles', 'recherchePerimetreAssignes']);

        Flux::modal('user-edition')->show();
    }

    public function enregistrerEdition(AvatarService $avatars): void
    {
        $user = User::findOrFail($this->utilisateurEditionId);
        $this->autoriserCompte($user);

        // Ignore le profil et le niveau de confidentialité envoyés sans le privilège de gérer les privilèges.
        if (! Auth::user()->can('gerer', Privilege::class)) {
            $this->editionProfilId = $user->profil_id;
            $this->editionNiveauConfidentialite = $user->niveau_confidentialite;
        }

        if (mb_strtolower(trim($this->editionEmail)) !== mb_strtolower($user->email) && ! $this->peutChangerEmail($user)) {
            $this->addError('editionEmail', __('Ce compte a plus de droits que le vôtre : seul un gestionnaire des privilèges peut changer son adresse email.'));

            return;
        }

        $data = $this->validate([
            'editionNom' => ['required', 'string', 'max:255'],
            'editionPrenom' => ['required', 'string', 'max:255'],
            'editionEmail' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'editionTelephone' => ['nullable', 'string', 'max:30'],
            'editionPoste' => ['nullable', 'string', 'max:255'],
            'editionProfilId' => ['required', 'exists:profils,id'],
            'editionNiveauConfidentialite' => ['required', 'integer', 'between:1,'.User::niveauConfidentialiteMax()],
            'editionPhoto' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:2048'],
        ], [], [
            'editionNom' => __('nom'),
            'editionPrenom' => __('prénom'),
            'editionEmail' => __('email'),
            'editionProfilId' => __('profil'),
        ]);

        // Exige une entité, comme à la création.
        $noeudId = self::noeudRetenu($this->editionSiteSelectionneId, $this->editionDirectionSelectionneeId, $this->editionDepartementSelectionneId, $this->editionUniteSelectionneeId);

        if ($noeudId === null) {
            $this->addError('editionEntite', __('Choisissez la direction, le département ou le service de cet utilisateur.'));

            return;
        }

        // Garde le service actuel quand la cascade n'a pas été touchée.
        $serviceResolu = $this->resoudreServiceDepuisCascade($noeudId);
        $cascadeModifiee = $this->cascadeEdition() !== $this->editionCascadeInitiale;

        if ($serviceResolu === null && ! $cascadeModifiee) {
            $serviceResolu = $user->service_id;
        }

        // Ne change pas le rattachement existant quand la cascade n'a pas été touchée.
        if ($cascadeModifiee) {
            $this->synchroniserRattachementPrincipal($user, $noeudId);
        }

        // Note ce qui a changé avant la mise à jour, pour ne notifier que les vraies modifications.
        $actifAvant = $user->actif;
        $profilAvant = $user->profil_id;
        $niveauAvant = $user->niveau_confidentialite;

        $user->update([
            'name' => trim("{$data['editionNom']} {$data['editionPrenom']}"),
            'email' => $data['editionEmail'],
            'telephone' => $data['editionTelephone'] ?: null,
            'poste' => $data['editionPoste'] ?: null,
            'service_id' => $serviceResolu,
            'profil_id' => $data['editionProfilId'],
            'niveau_confidentialite' => $data['editionNiveauConfidentialite'],
            'actif' => $this->editionActif,
        ]);

        if ($this->editionPhoto) {
            $avatars->televerser($user, $this->editionPhoto);
        }

        if ($actifAvant !== $user->actif) {
            $user->notify(new CompteUtilisateurNotification($user->actif ? 'active' : 'desactive', envoyePar: Auth::user()));
        } elseif ($profilAvant !== $user->profil_id || $niveauAvant !== $user->niveau_confidentialite || $cascadeModifiee) {
            $user->notify(new CompteUtilisateurNotification('modifie', envoyePar: Auth::user()));
        }

        unset($this->utilisateurs, $this->utilisateurEnEdition);
        Flux::modal('user-edition')->close();
        Flux::toast(variant: 'success', text: __('Utilisateur modifié.'));
    }

    // Active ou désactive un compte directement depuis le menu du tableau.
    public function basculerActif(int $id): void
    {
        $user = User::findOrFail($id);
        $this->autoriserCompte($user);

        $user->update(['actif' => ! $user->actif]);

        // Prévient l'utilisateur dont le compte est désactivé.
        $user->notify(new CompteUtilisateurNotification($user->actif ? 'active' : 'desactive', envoyePar: Auth::user()));

        unset($this->utilisateurs);
        Flux::toast(variant: 'success', text: $user->actif ? __('Compte activé.') : __('Compte désactivé.'));
    }

    public function reinitialiserMotDePasse(int $id): void
    {
        $user = User::findOrFail($id);
        $this->autoriserCompte($user);

        Password::sendResetLink(['email' => $user->email]);

        Flux::toast(variant: 'success', text: __('Email de réinitialisation envoyé.'));
    }

    // ===== Fenêtre « Gestion des permissions » =====
    public function ouvrirPermissions(int $id): void
    {
        $this->authorize('gerer', Privilege::class);

        if ($this->utilisateurEditionId !== $id) {
            $this->ouvrirEdition($id);
        }

        $this->modulePermissionSelectionne = 'courriers';
        $this->recherchePermission = '';

        Flux::modal('user-edition')->close();
        Flux::modal('user-permissions')->show();
    }

    #[Computed]
    public function utilisateurEnEdition(): ?User
    {
        return $this->utilisateurEditionId
            ? User::with(['profil.privileges', 'privilegesDirectes', 'destinatairesTransfert:id', 'organizationUnitsPerimetre:id', 'organizationUnits', 'service'])->find($this->utilisateurEditionId)
            : null;
    }

    // Charge tout le catalogue des privilèges, sans pagination car il est court.
    #[Computed]
    public function permissionsCatalogue()
    {
        return Privilege::orderBy('nom')->get();
    }

    // Liste les modules réels avec leur nombre de privilèges.
    #[Computed]
    public function modules()
    {
        return $this->permissionsCatalogue
            ->groupBy(fn (Privilege $p) => $p->moduleCle())
            ->map(fn ($privileges, $cle) => [
                'cle' => $cle,
                'label' => Privilege::MODULES[$cle]['label'] ?? $cle,
                'icon' => Privilege::MODULES[$cle]['icon'] ?? 'squares-2x2',
                'total' => $privileges->count(),
            ])
            ->sortBy('label')
            ->values();
    }

    #[Computed]
    public function permissionsDuModule()
    {
        $recherche = trim(mb_strtolower($this->recherchePermission));

        return $this->permissionsCatalogue
            ->filter(fn (Privilege $p) => $p->moduleCle() === $this->modulePermissionSelectionne)
            ->filter(fn (Privilege $p) => $recherche === '' || str_contains(mb_strtolower($p->nom), $recherche) || str_contains(mb_strtolower($p->description ?? ''), $recherche))
            ->values();
    }

    // Résume les privilèges réels de l'utilisateur, ceux de son profil et les siens.
    #[Computed]
    public function resumePermissions(): array
    {
        $utilisateur = $this->utilisateurEnEdition;

        if (! $utilisateur) {
            return ['modulesActifs' => 0, 'modulesTotal' => 0, 'lecture' => 0, 'ecriture' => 0, 'administratif' => 0];
        }

        $clesEffectives = $utilisateur->privilegesCles();
        $privilegesEffectifs = $this->permissionsCatalogue->whereIn('cle', $clesEffectives);

        return [
            'modulesActifs' => $privilegesEffectifs->map(fn (Privilege $p) => $p->moduleCle())->unique()->count(),
            'modulesTotal' => $this->modules->count(),
            'lecture' => $privilegesEffectifs->where('type', 'lecture')->count(),
            'ecriture' => $privilegesEffectifs->where('type', 'ecriture')->count(),
            'administratif' => $privilegesEffectifs->where('type', 'administratif')->count(),
        ];
    }

    // Coche ou décoche une permission directe, celles du profil se changent depuis la page des profils.
    public function basculerPermission(int $privilegeId): void
    {
        $this->authorize('gerer', Privilege::class);

        if (! $this->utilisateurEditionId) {
            return;
        }

        $utilisateur = $this->utilisateurEnEdition;
        $dejaAssignee = $utilisateur->privilegesDirectes->pluck('id')->contains($privilegeId);

        if ($dejaAssignee) {
            $utilisateur->privilegesDirectes()->detach($privilegeId);
        } else {
            $utilisateur->privilegesDirectes()->syncWithoutDetaching([$privilegeId]);
        }

        unset($this->utilisateurEnEdition);
    }

    // Coche ou décoche tout le module affiché, jamais tout le catalogue.
    public function toutSelectionnerModule(): void
    {
        $this->authorize('gerer', Privilege::class);

        if (! $this->utilisateurEditionId) {
            return;
        }

        $ids = $this->permissionsDuModule->pluck('id');
        $this->utilisateurEnEdition->privilegesDirectes()->syncWithoutDetaching($ids);

        unset($this->utilisateurEnEdition);
    }

    public function toutDeselectionnerModule(): void
    {
        $this->authorize('gerer', Privilege::class);

        if (! $this->utilisateurEditionId) {
            return;
        }

        $ids = $this->permissionsDuModule->pluck('id');
        $this->utilisateurEnEdition->privilegesDirectes()->detach($ids);

        unset($this->utilisateurEnEdition);
    }

    // ===== Onglet « Destinataires de transfert » =====
    #[Computed]
    public function destinatairesDisponibles()
    {
        $utilisateur = $this->utilisateurEnEdition;

        $utilisateurs = User::query()->orderBy('name')->get(['id', 'name', 'email'])
            ->reject(fn (User $candidat) => $candidat->id === $this->utilisateurEditionId)
            ->when($utilisateur, fn ($u) => $u->whereNotIn('id', $utilisateur->destinatairesTransfert->pluck('id')));

        return $this->filtrerUtilisateurs($utilisateurs, $this->rechercheDestinatairesDisponibles)->values();
    }

    #[Computed]
    public function destinatairesDeLutilisateurSelectionne()
    {
        $utilisateur = $this->utilisateurEnEdition;

        if (! $utilisateur) {
            return collect();
        }

        $utilisateurs = User::query()->whereIn('id', $utilisateur->destinatairesTransfert->pluck('id'))->orderBy('name')->get(['id', 'name', 'email']);

        return $this->filtrerUtilisateurs($utilisateurs, $this->rechercheDestinatairesAssignes)->values();
    }

    private function filtrerUtilisateurs($utilisateurs, string $recherche)
    {
        $recherche = trim($recherche);

        if ($recherche === '') {
            return $utilisateurs;
        }

        return $utilisateurs->filter(
            fn (User $u) => str_contains(mb_strtolower($u->name), mb_strtolower($recherche))
                || str_contains(mb_strtolower($u->email), mb_strtolower($recherche))
        );
    }

    // Réserve ce réglage au privilège de gérer les utilisateurs et revérifie le compte ciblé à chaque action.
    private function autoriserCompteEnEdition(): void
    {
        $this->authorize('gererUtilisateurs', Privilege::class);

        if ($this->utilisateurEditionId) {
            $this->autoriserCompte(User::findOrFail($this->utilisateurEditionId));
        }
    }

    public function ajouterDestinataire(int $destinataireId): void
    {
        $this->autoriserCompteEnEdition();

        if (! $this->utilisateurEditionId || $destinataireId === $this->utilisateurEditionId) {
            return;
        }

        $this->utilisateurEnEdition->destinatairesTransfert()->syncWithoutDetaching([$destinataireId]);

        unset($this->utilisateurEnEdition);
    }

    public function retirerDestinataire(int $destinataireId): void
    {
        $this->autoriserCompteEnEdition();

        if (! $this->utilisateurEditionId) {
            return;
        }

        $this->utilisateurEnEdition->destinatairesTransfert()->detach($destinataireId);

        unset($this->utilisateurEnEdition);
    }

    public function ajouterSelectionDestinataires(): void
    {
        $this->autoriserCompteEnEdition();

        $ids = collect($this->selectionDestinatairesDisponibles)->reject(fn ($id) => (int) $id === $this->utilisateurEditionId)->all();

        if (! $this->utilisateurEditionId || $ids === []) {
            return;
        }

        $this->utilisateurEnEdition->destinatairesTransfert()->syncWithoutDetaching($ids);

        $this->selectionDestinatairesDisponibles = [];
        unset($this->utilisateurEnEdition);
    }

    public function retirerSelectionDestinataires(): void
    {
        $this->autoriserCompteEnEdition();

        if (! $this->utilisateurEditionId || $this->selectionDestinatairesAssignes === []) {
            return;
        }

        $this->utilisateurEnEdition->destinatairesTransfert()->detach($this->selectionDestinatairesAssignes);

        $this->selectionDestinatairesAssignes = [];
        unset($this->utilisateurEnEdition);
    }

    // ===== Destinataires de transfert : section services =====
    #[Computed]
    public function servicesDisponibles()
    {
        $utilisateur = $this->utilisateurEnEdition;

        $services = Service::query()->orderBy('nom')->get(['id', 'nom'])
            ->when($utilisateur, fn ($s) => $s->whereNotIn('id', $utilisateur->destinatairesTransfertServices->pluck('id')));

        return $this->filtrerServices($services, $this->rechercheServicesDisponibles)->values();
    }

    #[Computed]
    public function servicesDeLutilisateurSelectionne()
    {
        $utilisateur = $this->utilisateurEnEdition;

        if (! $utilisateur) {
            return collect();
        }

        $services = Service::query()->whereIn('id', $utilisateur->destinatairesTransfertServices->pluck('id'))->orderBy('nom')->get(['id', 'nom']);

        return $this->filtrerServices($services, $this->rechercheServicesAssignes)->values();
    }

    private function filtrerServices($services, string $recherche)
    {
        $recherche = trim($recherche);

        if ($recherche === '') {
            return $services;
        }

        return $services->filter(fn (Service $s) => str_contains(mb_strtolower($s->nom), mb_strtolower($recherche)));
    }

    public function ajouterServiceDestinataire(int $serviceId): void
    {
        $this->autoriserCompteEnEdition();

        if (! $this->utilisateurEditionId) {
            return;
        }

        $this->utilisateurEnEdition->destinatairesTransfertServices()->syncWithoutDetaching([$serviceId]);

        unset($this->utilisateurEnEdition);
    }

    public function retirerServiceDestinataire(int $serviceId): void
    {
        $this->autoriserCompteEnEdition();

        if (! $this->utilisateurEditionId) {
            return;
        }

        $this->utilisateurEnEdition->destinatairesTransfertServices()->detach($serviceId);

        unset($this->utilisateurEnEdition);
    }

    public function ajouterSelectionServices(): void
    {
        $this->autoriserCompteEnEdition();

        if (! $this->utilisateurEditionId || $this->selectionServicesDisponibles === []) {
            return;
        }

        $this->utilisateurEnEdition->destinatairesTransfertServices()->syncWithoutDetaching($this->selectionServicesDisponibles);

        $this->selectionServicesDisponibles = [];
        unset($this->utilisateurEnEdition);
    }

    public function retirerSelectionServices(): void
    {
        $this->autoriserCompteEnEdition();

        if (! $this->utilisateurEditionId || $this->selectionServicesAssignes === []) {
            return;
        }

        $this->utilisateurEnEdition->destinatairesTransfertServices()->detach($this->selectionServicesAssignes);

        $this->selectionServicesAssignes = [];
        unset($this->utilisateurEnEdition);
    }

    // ===== Onglet « Périmètre d'accès » =====
    #[Computed]
    public function toutesLesUnitesOrganisationActives()
    {
        return OrganizationUnit::query()
            ->where('status', OrganizationUnit::STATUT_ACTIF)
            ->orderBy('name')
            ->get(['id', 'parent_id', 'name']);
    }

    #[Computed]
    public function perimetreDisponible()
    {
        $utilisateur = $this->utilisateurEnEdition;
        $toutes = $this->toutesLesUnitesOrganisationActives;

        $assignesIds = $utilisateur ? $utilisateur->organizationUnitsPerimetre->pluck('id') : collect();

        $unites = $toutes->reject(fn (OrganizationUnit $u) => $assignesIds->contains($u->id))
            ->map(fn (OrganizationUnit $u) => ['id' => $u->id, 'chemin' => $u->cheminComplet($toutes)]);

        return $this->filtrerUnitesOrganisation($unites, $this->recherchePerimetreDisponibles);
    }

    #[Computed]
    public function perimetreDeLutilisateurSelectionne()
    {
        $utilisateur = $this->utilisateurEnEdition;

        if (! $utilisateur) {
            return collect();
        }

        $toutes = $this->toutesLesUnitesOrganisationActives;
        $assignesIds = $utilisateur->organizationUnitsPerimetre->pluck('id');

        $unites = $toutes->filter(fn (OrganizationUnit $u) => $assignesIds->contains($u->id))
            ->map(fn (OrganizationUnit $u) => ['id' => $u->id, 'chemin' => $u->cheminComplet($toutes)]);

        return $this->filtrerUnitesOrganisation($unites, $this->recherchePerimetreAssignes);
    }

    private function filtrerUnitesOrganisation($unites, string $recherche)
    {
        $recherche = trim(mb_strtolower($recherche));

        if ($recherche === '') {
            return $unites->values();
        }

        return $unites->filter(fn (array $u) => str_contains(mb_strtolower($u['chemin']), $recherche))->values();
    }

    public function ajouterPerimetre(int $unitId): void
    {
        $this->authorize('gerer', Privilege::class);

        if (! $this->utilisateurEditionId) {
            return;
        }

        $this->utilisateurEnEdition->organizationUnitsPerimetre()->syncWithoutDetaching([$unitId]);

        unset($this->utilisateurEnEdition);
    }

    public function retirerPerimetre(int $unitId): void
    {
        $this->authorize('gerer', Privilege::class);

        if (! $this->utilisateurEditionId) {
            return;
        }

        $this->utilisateurEnEdition->organizationUnitsPerimetre()->detach($unitId);

        unset($this->utilisateurEnEdition);
    }

    public function ajouterSelectionPerimetre(): void
    {
        $this->authorize('gerer', Privilege::class);

        if (! $this->utilisateurEditionId || $this->selectionPerimetreDisponibles === []) {
            return;
        }

        $this->utilisateurEnEdition->organizationUnitsPerimetre()->syncWithoutDetaching($this->selectionPerimetreDisponibles);

        $this->selectionPerimetreDisponibles = [];
        unset($this->utilisateurEnEdition);
    }

    public function retirerSelectionPerimetre(): void
    {
        $this->authorize('gerer', Privilege::class);

        if (! $this->utilisateurEditionId || $this->selectionPerimetreAssignes === []) {
            return;
        }

        $this->utilisateurEnEdition->organizationUnitsPerimetre()->detach($this->selectionPerimetreAssignes);

        $this->selectionPerimetreAssignes = [];
        unset($this->utilisateurEnEdition);
    }

    public function render()
    {
        return view('frontend::userList');
    }
}
