<?php

namespace App\Livewire\Backend;

use App\Models\Courrier;
use App\Models\DossierClassement;
use App\Models\DossierClassementHistorique;
use App\Models\Service;
use App\Models\User;
use App\Notifications\DossierPartageNotification;
use App\Services\DossierClassementService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

// Page « Dossiers & Archives » : arborescence des dossiers de classement, avec partage, déplacement et ajout de courriers.
#[Title('Dossiers & Archives')]
class DossierClassementList extends Component
{
    use WithPagination;

    // ===== Nœud sélectionné =====
    #[Url]
    public ?int $dossierId = null;

    // Vide pour un dossier réel ou la racine, « generaux » pour les non classés, « archives » pour les archivés.
    #[Url]
    public string $noeud = '';

    // Ouvre directement la fenêtre de création à la racine depuis le raccourci du menu.
    #[Url]
    public bool $creer = false;

    // ===== Fenêtre « Créer un dossier » =====
    public ?int $dossierParentPourCreationId = null;

    public string $nomDossier = '';

    public string $descriptionDossier = '';

    public ?int $serviceIdDossier = null;

    public string $referenceLocalisationDossier = '';

    // ===== Fenêtre « Renommer » =====
    public ?int $dossierEnRenommageId = null;

    public string $nomRenommage = '';

    public string $descriptionRenommage = '';

    // ===== Fenêtre « Déplacer » =====
    public ?int $dossierADeplacerId = null;

    public ?int $nouveauParentId = null;

    // ===== Fenêtre « Partager » =====
    public ?int $dossierAPartagerId = null;

    public string $recherchePartageDisponibles = '';

    public string $recherchePartageAssignes = '';

    public array $selectionPartageDisponibles = [];

    public array $selectionPartageAssignes = [];

    // ===== Fenêtre « Supprimer » =====
    public ?int $dossierASupprimerId = null;

    // ===== Fenêtre « Ajouter des courriers » =====
    public string $rechercheCourriersAAjouter = '';

    public array $courriersAAjouter = [];

    public function mount(): void
    {
        $this->authorize('viewAny', DossierClassement::class);

        // Ignore le lien vers les archives si l'utilisateur n'a pas le privilège.
        if (! $this->peutVoirNoeud($this->noeud)) {
            $this->noeud = '';
        }

        if ($this->creer && Auth::user()->can('create', DossierClassement::class)) {
            $this->ouvrirCreation(null);
        }
    }

    // Vérifie côté serveur le droit de voir les archives, en plus de masquer le lien.
    private function peutVoirNoeud(string $noeud): bool
    {
        return $noeud !== 'archives' || Auth::user()->hasPrivilege('dossiers_classement.archives');
    }

    // ===== Arborescence =====

    // Limite un utilisateur sans accès total aux dossiers qu'il a créés, dont il est responsable ou qu'on lui a partagés.
    #[Computed]
    public function tousLesDossiersAccessibles(): Collection
    {
        $user = Auth::user();

        return DossierClassement::query()
            ->when(! $user->hasPrivilege('dossiers_classement.gerer_tout'), fn ($q) => $q->where(fn ($q) => $q
                ->where('cree_par_id', $user->id)
                ->orWhere('responsable_id', $user->id)
                ->orWhereHas('utilisateursAutorises', fn ($q) => $q->where('users.id', $user->id))))
            ->withCount('courriers')
            ->orderBy('nom')
            ->get();
    }

    // Compte les documents en une seule requête plutôt qu'une par dossier affiché.
    #[Computed]
    public function arbre(): array
    {
        $dossiers = $this->tousLesDossiersAccessibles;
        $parNiveauParent = $dossiers->groupBy('parent_id');

        $construire = function ($parentId) use (&$construire, $parNiveauParent) {
            return ($parNiveauParent->get($parentId) ?? collect())
                ->map(fn ($d) => ['dossier' => $d, 'enfants' => $construire($d->id)])
                ->values()->all();
        };

        return $construire(null);
    }

    public function selectionnerDossier(?int $id): void
    {
        $this->dossierId = $id;
        $this->noeud = '';
        $this->resetPage();
    }

    public function selectionnerNoeud(string $noeud): void
    {
        if (! $this->peutVoirNoeud($noeud)) {
            return;
        }

        $this->dossierId = null;
        $this->noeud = $noeud;
        $this->resetPage();
    }

    // ===== Panneau « Détails du dossier » =====

    #[Computed]
    public function dossierSelectionne(): ?DossierClassement
    {
        if ($this->dossierId === null) {
            return null;
        }

        $dossier = DossierClassement::with(['responsable', 'creePar'])->find($this->dossierId);

        // Revérifie le droit d'accès, car l'identifiant peut venir du navigateur.
        return ($dossier !== null && Auth::user()->can('view', $dossier)) ? $dossier : null;
    }

    // ===== Contenu du dossier =====

    private function portee(): Builder
    {
        return Courrier::query()->visiblePar(Auth::user());
    }

    // Compte tous les courriers du périmètre, classés ou non, pour que le chiffre corresponde aux lignes affichées.
    #[Computed]
    public function totalTousLesCourriers(): int
    {
        return $this->portee()->count();
    }

    #[Computed]
    public function courriersDuNoeud()
    {
        if ($this->dossierId !== null && $this->dossierSelectionne === null) {
            // Retombe sur la racine si la sélection est invalide ou non autorisée.
            $this->dossierId = null;
        }

        return $this->portee()
            // Les courriers non classés.
            ->when($this->noeud === 'generaux', fn ($q) => $q->whereNull('dossier_classement_id'))
            // Les archives.
            ->when($this->noeud === 'archives', fn ($q) => $q->where('statut', 'archive'))
            // Le contenu du dossier ouvert pour un dossier précis.
            ->when($this->noeud === '' && $this->dossierId !== null, fn ($q) => $q->where('dossier_classement_id', $this->dossierId))
            // Tous les courriers du périmètre quand rien n'est sélectionné.
            ->with('service')
            ->latest('date_mouvement')
            ->paginate(10);
    }


    #[Computed]
    public function services()
    {
        $user = Auth::user();

        return Service::query()
            ->where('actif', true)
            ->when($user->service_id, function ($query, $serviceId) {
                // Limite la liste au service de l'utilisateur connecté.
                return $query->where('id', $serviceId);
            })
            ->orderBy('nom')
            ->get(['id', 'nom']);
    }


    // ===== Créer un dossier =====

    public function ouvrirCreation(?int $parentId = null): void
    {
        $parent = $parentId ? DossierClassement::findOrFail($parentId) : null;
        $this->authorize('create', [DossierClassement::class, $parent]);

        $this->reset(['nomDossier', 'descriptionDossier', 'serviceIdDossier', 'referenceLocalisationDossier']);
        $this->dossierParentPourCreationId = $parentId;
        $this->resetValidation();

        Flux::modal('dossier-creation')->show();
    }

    public function creerDossier(): void
    {
        $parent = $this->dossierParentPourCreationId ? DossierClassement::findOrFail($this->dossierParentPourCreationId) : null;
        $this->authorize('create', [DossierClassement::class, $parent]);

        $this->validate([
            'nomDossier' => ['required', 'string', 'max:255'],
            'descriptionDossier' => ['nullable', 'string'],
            'referenceLocalisationDossier' => ['nullable', 'string', 'max:255'],
        ], [], [
            'nomDossier' => __('nom'),
        ]);

        $dossier = DB::transaction(function () use ($parent) {
            $dossier = DossierClassement::create([
                'nom' => $this->nomDossier,
                'description' => $this->descriptionDossier ?: null,
                'parent_id' => $parent?->id,
                'service_id' => $this->serviceIdDossier ?: Auth::user()->service_id,
                'responsable_id' => Auth::id(),
                'cree_par_id' => Auth::id(),
                'reference_localisation_physique' => $this->referenceLocalisationDossier ?: null,
            ]);

            DossierClassementHistorique::create([
                'dossier_classement_id' => $dossier->id,
                'auteur_id' => Auth::id(),
                'action' => 'creation',
                'commentaire' => null,
            ]);

            return $dossier;
        });

        Flux::modal('dossier-creation')->close();
        $this->selectionnerDossier($dossier->id);
        unset($this->tousLesDossiersAccessibles, $this->arbre);
        Flux::toast(variant: 'success', text: __('Dossier créé.'));
    }

    // ===== Renommer un dossier =====

    public function ouvrirRenommage(int $id): void
    {
        $dossier = DossierClassement::findOrFail($id);
        $this->authorize('update', $dossier);

        $this->dossierEnRenommageId = $id;
        $this->nomRenommage = $dossier->nom;
        $this->descriptionRenommage = $dossier->description ?? '';
        $this->resetValidation();

        Flux::modal('dossier-renommage')->show();
    }

    public function renommerDossier(): void
    {
        $dossier = DossierClassement::findOrFail($this->dossierEnRenommageId);
        $this->authorize('update', $dossier);

        $this->validate([
            'nomRenommage' => ['required', 'string', 'max:255'],
            'descriptionRenommage' => ['nullable', 'string'],
        ], [], [
            'nomRenommage' => __('nom'),
        ]);

        $dossier->update([
            'nom' => $this->nomRenommage,
            'description' => $this->descriptionRenommage ?: null,
        ]);

        DossierClassementHistorique::create([
            'dossier_classement_id' => $dossier->id,
            'auteur_id' => Auth::id(),
            'action' => 'renommage',
            'commentaire' => $dossier->nom,
        ]);

        Flux::modal('dossier-renommage')->close();
        unset($this->tousLesDossiersAccessibles, $this->arbre, $this->dossierSelectionne);
        Flux::toast(variant: 'success', text: __('Dossier renommé.'));
    }

    // ===== Déplacer un dossier =====

    public function ouvrirDeplacement(int $id): void
    {
        $dossier = DossierClassement::findOrFail($id);
        $this->authorize('update', $dossier);

        $this->dossierADeplacerId = $id;
        $this->nouveauParentId = $dossier->parent_id;

        Flux::modal('dossier-deplacement')->show();
    }

    public function deplacerDossier(): void
    {
        $dossier = DossierClassement::findOrFail($this->dossierADeplacerId);
        $nouveauParent = $this->nouveauParentId ? DossierClassement::findOrFail($this->nouveauParentId) : null;

        $this->authorize('deplacer', [$dossier, $nouveauParent]);

        if ($nouveauParent && ($nouveauParent->id === $dossier->id
            || $dossier->estDescendantDe($nouveauParent->id, $this->tousLesDossiersAccessibles))) {
            Flux::toast(variant: 'danger', text: __('Déplacement impossible : ce dossier ne peut pas devenir son propre sous-dossier.'));

            return;
        }

        $dossier->update(['parent_id' => $nouveauParent?->id]);

        DossierClassementHistorique::create([
            'dossier_classement_id' => $dossier->id,
            'auteur_id' => Auth::id(),
            'action' => 'deplacement',
            'commentaire' => $nouveauParent?->nom ?? __('Racine'),
        ]);

        Flux::modal('dossier-deplacement')->close();
        unset($this->tousLesDossiersAccessibles, $this->arbre, $this->dossierSelectionne);
        Flux::toast(variant: 'success', text: __('Dossier déplacé.'));
    }

    // ===== Partager un dossier =====

    // Verification du droit de partager, car l'identifiant du dossier peut être modifié par le navigateur.
    #[Computed]
    public function dossierAPartager(): ?DossierClassement
    {
        if ($this->dossierAPartagerId === null) {
            return null;
        }

        $dossier = DossierClassement::with('utilisateursAutorises:id,name,email')->find($this->dossierAPartagerId);

        return ($dossier !== null && Auth::user()->can('partager', $dossier)) ? $dossier : null;
    }

    // Ne liste aucun utilisateur tant qu'aucun dossier n'est sélectionné, pour ne pas exposer leurs noms et emails.
    #[Computed]
    public function partageDisponibles()
    {
        $dossier = $this->dossierAPartager;

        if ($dossier === null) {
            return collect();
        }

        $utilisateurs = User::query()->orderBy('name')->get(['id', 'name', 'email'])
            ->reject(fn (User $candidat) => $candidat->id === $dossier->cree_par_id)
            ->whereNotIn('id', $dossier->utilisateursAutorises->pluck('id'));

        return $this->filtrerUtilisateurs($utilisateurs, $this->recherchePartageDisponibles)->values();
    }

    #[Computed]
    public function partageAssignes()
    {
        $dossier = $this->dossierAPartager;

        if (! $dossier) {
            return collect();
        }

        $utilisateurs = User::query()->whereIn('id', $dossier->utilisateursAutorises->pluck('id'))->orderBy('name')->get(['id', 'name', 'email']);

        return $this->filtrerUtilisateurs($utilisateurs, $this->recherchePartageAssignes)->values();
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

    public function ouvrirPartage(int $id): void
    {
        $dossier = DossierClassement::findOrFail($id);
        $this->authorize('partager', $dossier);

        $this->dossierAPartagerId = $id;
        $this->reset(['recherchePartageDisponibles', 'recherchePartageAssignes', 'selectionPartageDisponibles', 'selectionPartageAssignes']);

        Flux::modal('dossier-partage')->show();
    }

    // Renvoie null si le dossier est introuvable ou non autorisé.
    public function ajouterPartage(int $userId): void
    {
        $dossier = $this->dossierAPartager;

        if ($dossier === null) {
            return;
        }

        $dossier->utilisateursAutorises()->syncWithoutDetaching([$userId]);

        DossierClassementHistorique::create([
            'dossier_classement_id' => $dossier->id,
            'auteur_id' => Auth::id(),
            'action' => 'partage_ajoute',
            'commentaire' => User::find($userId)?->name,
        ]);

        // Prevenir l'utilisateur avec qui le dossier est partagé.
        User::find($userId)?->notify(new DossierPartageNotification($dossier, 'partage', envoyePar: Auth::user()));

        unset($this->dossierAPartager);
    }

    public function retirerPartage(int $userId): void
    {
        $dossier = $this->dossierAPartager;

        if ($dossier === null) {
            return;
        }

        $dossier->utilisateursAutorises()->detach($userId);

        DossierClassementHistorique::create([
            'dossier_classement_id' => $dossier->id,
            'auteur_id' => Auth::id(),
            'action' => 'partage_retire',
            'commentaire' => User::find($userId)?->name,
        ]);

        User::find($userId)?->notify(new DossierPartageNotification($dossier, 'revoque', envoyePar: Auth::user()));

        unset($this->dossierAPartager);
    }

    public function ajouterSelectionPartage(): void
    {
        $dossier = $this->dossierAPartager;

        if ($dossier === null || $this->selectionPartageDisponibles === []) {
            return;
        }

        $dossier->utilisateursAutorises()->syncWithoutDetaching($this->selectionPartageDisponibles);
        Notification::send(User::query()->whereIn('id', $this->selectionPartageDisponibles)->get(), new DossierPartageNotification($dossier, 'partage', envoyePar: Auth::user()));
        $this->selectionPartageDisponibles = [];
        unset($this->dossierAPartager);
    }

    public function retirerSelectionPartage(): void
    {
        $dossier = $this->dossierAPartager;

        if ($dossier === null || $this->selectionPartageAssignes === []) {
            return;
        }

        $dossier->utilisateursAutorises()->detach($this->selectionPartageAssignes);
        Notification::send(User::query()->whereIn('id', $this->selectionPartageAssignes)->get(), new DossierPartageNotification($dossier, 'revoque', envoyePar: Auth::user()));
        $this->selectionPartageAssignes = [];
        unset($this->dossierAPartager);
    }

    // ===== Ajouter des courriers existants au dossier ouvert =====

    // Ne propose aucun courrier tant que la recherche est vide, avec sa propre pagination pour ne pas gêner le tableau central.
    #[Computed]
    public function courriersDisponiblesPourAjout()
    {
        // Ne cherche rien si aucun dossier valide n'est sélectionné.
        if ($this->dossierSelectionne === null) {
            return $this->portee()->whereRaw('1 = 0')->paginate(10, ['*'], 'courriersAAjouterPage');
        }

        $query = $this->portee()
            ->where(fn ($q) => $q->whereNull('dossier_classement_id')->orWhere('dossier_classement_id', '!=', $this->dossierId));

        // Applique les filtres seulement si l'utilisateur a saisi quelque chose.
        if (trim($this->rechercheCourriersAAjouter) !== '') {
            $recherche = $this->rechercheCourriersAAjouter;
            $query->where(fn ($q) => $q
                ->where('numero_reference', 'like', "%{$recherche}%")
                ->orWhere('objet', 'like', "%{$recherche}%")
                ->orWhere('expediteur_nom', 'like', "%{$recherche}%"));
        }

        // Renvoie toujours un paginateur pour éviter une erreur d'affichage des liens.
        return $query->orderByDesc('date_mouvement')
            ->paginate(10, ['*'], 'courriersAAjouterPage');
    }


    public function ouvrirAjoutCourriers(): void
    {
        // Revérifie le droit de classer pour chaque courrier ajouté.
        abort_unless(Auth::user()->hasPrivilege('courriers.classer'), 403);

        if ($this->dossierSelectionne === null) {
            return;
        }

        $this->reset('rechercheCourriersAAjouter', 'courriersAAjouter');
        $this->resetPage('courriersAAjouterPage');
        Flux::modal('dossier-ajout-courriers')->show();
    }

    // Revient à la première page à chaque recherche.
    public function updated($nom): void
    {
        if ($nom === 'rechercheCourriersAAjouter') {
            $this->resetPage('courriersAAjouterPage');
        }
    }

    public function ajouterCourriersSelection(DossierClassementService $service): void
    {
        $dossier = $this->dossierSelectionne;

        if ($dossier === null || $this->courriersAAjouter === []) {
            return;
        }

        $utilisateur = Auth::user();
        $ajoutes = 0;

        foreach (Courrier::query()->whereIn('id', $this->courriersAAjouter)->get() as $courrier) {
            if (! $utilisateur->can('classer', $courrier)) {
                continue;
            }

            $service->classer($courrier, $dossier, $utilisateur);
            $ajoutes++;
        }

        $this->reset('rechercheCourriersAAjouter', 'courriersAAjouter');
        unset($this->courriersDuNoeud, $this->tousLesDossiersAccessibles, $this->dossierSelectionne, $this->courriersDisponiblesPourAjout);

        Flux::modal('dossier-ajout-courriers')->close();
        Flux::toast(
            variant: $ajoutes > 0 ? 'success' : 'warning',
            text: $ajoutes > 0 ? __(':n courrier(s) ajouté(s) au dossier.', ['n' => $ajoutes]) : __('Aucun courrier sélectionné n\'a pu être ajouté.'),
        );
    }

    // Retire un courrier du dossier ouvert, en revérifiant les droits sur le courrier et sur son dossier.
    public function retirerCourrierDuDossier(int $courrierId, DossierClassementService $service): void
    {
        $courrier = Courrier::findOrFail($courrierId);
        $utilisateur = Auth::user();

        if (! $utilisateur->can('classer', $courrier)) {
            return;
        }

        if ($courrier->dossier_classement_id !== null && $utilisateur->cannot('view', $courrier->dossierClassement)) {
            return;
        }

        $service->retirer($courrier, $utilisateur);

        unset($this->courriersDuNoeud, $this->tousLesDossiersAccessibles, $this->dossierSelectionne);

        Flux::toast(variant: 'success', text: __('Courrier retiré du dossier.'));
    }

    // ===== Supprimer (refusé si le dossier n'est pas vide) =====

    public function ouvrirSuppression(int $id): void
    {
        $dossier = DossierClassement::findOrFail($id);
        $this->authorize('delete', $dossier);

        $this->dossierASupprimerId = $id;
        Flux::modal('dossier-suppression')->show();
    }

    public function supprimerDossier(): void
    {
        $dossier = DossierClassement::findOrFail($this->dossierASupprimerId);
        $this->authorize('delete', $dossier);

        if ($dossier->enfants()->exists() || $dossier->courriers()->exists()) {
            Flux::toast(variant: 'danger', text: __('Ce dossier contient des sous-dossiers ou des courriers - déplacez-les avant de le supprimer.'));

            return;
        }

        $dossier->delete(); // Suppression logique.

        Flux::modal('dossier-suppression')->close();

        if ($this->dossierId === $dossier->id) {
            $this->dossierId = null;
        }

        unset($this->tousLesDossiersAccessibles, $this->arbre);
        Flux::toast(variant: 'success', text: __('Dossier supprimé.'));
    }

    public function render()
    {
        return view('frontend::dossierClassementList');
    }
}
