<?php

namespace App\Livewire\Backend;

use App\Models\Armoire;
use App\Models\Courrier;
use App\Models\DossierClassement;
use App\Models\DossierClassementHistorique;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

// Vue « Armoires » : les armoires du bureau dessinées étagère par étagère, pour retrouver un dossier et ses fichiers.
// Chaque armoire appartient à une personne, qui seule la voit (demande du 2026-12-03) ; qui gère tous les dossiers
// (administrateur, directeur) peut afficher celles d'une autre personne pour l'aider ou en créer pour elle.
// Le nom d'un dossier auquel la personne n'a pas accès n'est jamais montré : seule sa place apparaît occupée.
#[Title('Armoires')]
class Armoires extends Component
{
    #[Url]
    public string $recherche = '';

    #[Url]
    public ?int $dossierId = null;

    // Armoire ouverte, choisie dans la liste.
    #[Url]
    public ?int $ouverte = null;

    // Personne dont on affiche les armoires : soi-même, ou une autre pour qui gère tous les dossiers.
    #[Url]
    public ?int $personne = null;

    // ===== Fenêtre d'une armoire =====
    public ?int $armoireId = null;

    public string $nom = '';

    public string $salle = '';

    public string $nombreEtageres = '5';

    public string $nombreColonnes = '1';

    // ===== Fenêtre « Ranger un dossier » =====
    public ?int $armoireCibleId = null;

    public ?int $etagereCible = null;

    public int $colonneCible = 1;

    public ?int $dossierARangerId = null;

    public string $support = 'classeur';

    public string $nouveauDossier = '';

    // Vide : garde la couleur du dossier, ou celle habituelle de sa forme.
    public string $couleur = '';

    // ===== « Ranger » depuis le dossier choisi =====
    public string $armoireChoisie = '';

    public string $etagereChoisie = '1';

    public string $colonneChoisie = '1';

    public function mount(): void
    {
        $this->authorize('viewAny', DossierClassement::class);

        // Un lien vers un dossier ouvre aussi son armoire.
        $this->ouverte ??= $this->selection?->armoire_id;
    }

    #[Computed]
    public function armoireOuverte(): ?Armoire
    {
        return $this->armoires->firstWhere('id', $this->ouverte) ?? $this->armoires->first();
    }

    public function ouvrir(int $id): void
    {
        $this->ouverte = $this->armoireVisible($id)->id;
        $this->fermer();
        unset($this->armoireOuverte);
    }

    // Voit et range dans les armoires des autres : seulement qui gère tous les dossiers.
    #[Computed]
    public function peutGerer(): bool
    {
        return Auth::user()->hasPrivilege('dossiers_classement.gerer_tout');
    }

    // Comme dans les logiciels de classement : qui peut créer des dossiers peut aussi créer son armoire.
    #[Computed]
    public function peutCreer(): bool
    {
        return $this->peutGerer || Auth::user()->hasPrivilege('dossiers_classement.armoires') || Auth::user()->can('create', DossierClassement::class);
    }

    public function peutModifier(Armoire $armoire): bool
    {
        return $this->peutGerer || ($this->peutCreer && $armoire->utilisateur_id === Auth::id());
    }

    // Propriétaire des armoires affichées.
    #[Computed]
    public function proprietaireId(): int
    {
        return $this->peutGerer && $this->personne ? $this->personne : Auth::id();
    }

    #[Computed]
    public function proprietaire(): ?User
    {
        return User::find($this->proprietaireId);
    }

    /** @return Collection<int, User> personnes dont on peut afficher les armoires (pour qui gère tous les dossiers) */
    #[Computed]
    public function personnes(): Collection
    {
        return $this->peutGerer ? User::where('actif', true)->orderBy('name')->get(['id', 'name']) : collect();
    }

    public function updatedPersonne(): void
    {
        abort_unless($this->peutGerer, 403);
        $this->ouverte = null;
        $this->fermer();
        unset($this->proprietaireId, $this->proprietaire, $this->armoires, $this->armoireOuverte, $this->suggestions);
    }

    // Une armoire de la personne affichée, jamais celle d'un autre.
    private function armoireVisible(int $id): Armoire
    {
        return Armoire::where('utilisateur_id', $this->proprietaireId)->findOrFail($id);
    }

    /** @return array<string, Collection> localisations saisies à la main (« Armoire A Étage 1 ») prêtes à devenir des armoires */
    #[Computed]
    public function suggestions(): array
    {
        // Seulement sur ses propres armoires : elles se créent pour soi.
        if (! $this->peutCreer || $this->proprietaireId !== Auth::id()) {
            return [];
        }

        return $this->aRanger->filter(fn (DossierClassement $d) => self::lireLocalisation($d->reference_localisation_physique) !== null)
            ->groupBy(fn (DossierClassement $d) => self::lireLocalisation($d->reference_localisation_physique)[0])
            ->all();
    }

    /** @return array{0: string, 1: int}|null nom de l'armoire et numéro d'étagère */
    public static function lireLocalisation(?string $texte): ?array
    {
        if (! preg_match('/^\s*armoire\s+([\p{L}\p{N}-]+)(?:.*?(?:étag|etag)\p{L}*\s*(\d+))?/iu', (string) $texte, $m)) {
            return null;
        }

        return ['Armoire '.mb_strtoupper($m[1]), min(Armoire::ETAGERES_MAX, max(1, (int) ($m[2] ?? 1)))];
    }

    public function creerDepuisLocalisation(string $nom): void
    {
        abort_unless($this->peutCreer, 403);
        $dossiers = $this->suggestions[$nom] ?? null;
        abort_if($dossiers === null, 404);

        DB::transaction(function () use ($nom, $dossiers) {
            $etagere = fn (DossierClassement $d) => self::lireLocalisation($d->reference_localisation_physique)[1];
            $hauteur = max(5, $dossiers->max($etagere));
            // Deux personnes peuvent avoir chacune leur « Armoire A ».
            $armoire = Armoire::where('utilisateur_id', Auth::id())->whereRaw('LOWER(nom) = ?', [mb_strtolower($nom)])->first()
                ?? Armoire::create(['nom' => $nom, 'nombre_etageres' => $hauteur, 'cree_par_id' => Auth::id(), 'utilisateur_id' => Auth::id()]);

            $this->ouverte = $armoire->id;

            foreach ($dossiers as $dossier) {
                $this->placer($dossier, $armoire, min($etagere($dossier), $armoire->nombre_etageres), $dossier->support);
            }
        });

        unset($this->armoires, $this->aRanger, $this->suggestions, $this->armoireOuverte);
        Flux::toast(variant: 'success', text: __('Armoire créée et dossiers rangés.'));
    }

    /** @return array<int, true> dossiers que la personne peut ouvrir */
    #[Computed]
    public function accessibles(): array
    {
        $user = Auth::user();
        $requete = DossierClassement::query();

        if (! $user->hasPrivilege('dossiers_classement.gerer_tout')) {
            $requete->where(fn ($q) => $q->where('cree_par_id', $user->id)
                ->orWhere('responsable_id', $user->id)
                ->orWhereHas('utilisateursAutorises', fn ($p) => $p->where('users.id', $user->id)));
        }

        return $requete->pluck('id')->mapWithKeys(fn ($id) => [$id => true])->all();
    }

    #[Computed]
    public function armoires(): Collection
    {
        // Dossiers dans l'ordre de l'étagère (n° 1, 2, 3…) ; armoires dans l'ordre naturel de leur nom.
        return Armoire::where('utilisateur_id', $this->proprietaireId)
            ->with(['dossiers' => fn ($q) => $q->withCount('courriers')->orderByRaw('rang IS NULL')->orderBy('rang')->orderBy('id')])
            ->get()->sortBy([fn (Armoire $a, Armoire $b) => [DossierClassement::cleTri($a->nom), $a->id] <=> [DossierClassement::cleTri($b->nom), $b->id]])->values();
    }

    // Dossiers sans place que la personne a le droit de ranger.
    #[Computed]
    public function aRanger(): Collection
    {
        return DossierClassement::trierParNom(DossierClassement::whereNull('armoire_id')->whereIn('id', array_keys($this->accessibles))->get())
            ->filter(fn (DossierClassement $d) => Auth::user()->can('update', $d))->values();
    }

    // Dossiers trouvés par leur nom ou par un courrier qu'ils contiennent.
    #[Computed]
    public function resultats(): Collection
    {
        $texte = trim($this->recherche);

        if (mb_strlen($texte) < 2) {
            return collect();
        }

        $motif = '%'.addcslashes($texte, '%_\\').'%';
        $parCourrier = Courrier::query()->visiblePar(Auth::user())
            ->whereNotNull('dossier_classement_id')
            ->where(fn ($q) => $q->where('numero_reference', 'like', $motif)->orWhere('objet', 'like', $motif)
                ->orWhere('expediteur_nom', 'like', $motif)->orWhere('expediteur_organisation', 'like', $motif))
            ->latest('courriers.id')->limit(30)->get(['courriers.id', 'numero_reference', 'objet', 'dossier_classement_id']);

        return DossierClassement::trierParNom(DossierClassement::with('armoire')->whereIn('id', array_keys($this->accessibles))
            ->where(fn ($q) => $q->where('nom', 'like', $motif)->orWhereIn('id', $parCourrier->pluck('dossier_classement_id')))
            ->limit(30)->get())
            ->map(fn (DossierClassement $d) => ['dossier' => $d, 'courriers' => $parCourrier->where('dossier_classement_id', $d->id)->take(3)]);
    }

    #[Computed]
    public function selection(): ?DossierClassement
    {
        return $this->dossierId !== null && isset($this->accessibles[$this->dossierId])
            ? DossierClassement::with(['armoire', 'parent', 'responsable'])->find($this->dossierId)
            : null;
    }

    #[Computed]
    public function fichiers(): Collection
    {
        return $this->selection === null ? collect() : Courrier::query()->visiblePar(Auth::user())
            ->where('dossier_classement_id', $this->selection->id)
            ->withCount('piecesJointes')->latest('courriers.id')->limit(100)->get();
    }

    public function choisir(int $id): void
    {
        abort_unless(isset($this->accessibles[$id]), 403);
        $this->dossierId = $id;
        unset($this->selection, $this->fichiers, $this->armoireOuverte);
        $this->ouverte = $this->selection?->armoire_id ?? $this->ouverte;
    }

    public function fermer(): void
    {
        $this->dossierId = null;
        unset($this->selection, $this->fichiers);
    }

    // ===== Armoires =====

    public function ouvrirArmoire(?int $id = null): void
    {
        $armoire = $id ? $this->armoireVisible($id) : null;
        abort_unless($armoire ? $this->peutModifier($armoire) : $this->peutCreer, 403);

        $this->armoireId = $armoire?->id;
        $this->nom = (string) $armoire?->nom;
        $this->salle = (string) $armoire?->salle;
        $this->nombreEtageres = (string) ($armoire?->nombre_etageres ?? 5);
        $this->nombreColonnes = (string) ($armoire?->nombre_colonnes ?? 1);
        $this->resetValidation();

        Flux::modal('armoire')->show();
    }

    public function enregistrerArmoire(): void
    {
        abort_unless($this->armoireId ? $this->peutModifier($this->armoireVisible($this->armoireId)) : $this->peutCreer, 403);

        $this->validate([
            'nom' => ['required', 'string', 'max:255'],
            'salle' => ['nullable', 'string', 'max:255'],
            'nombreEtageres' => ['required', 'integer', 'min:1', 'max:'.Armoire::ETAGERES_MAX],
            'nombreColonnes' => ['required', 'integer', 'min:1', 'max:'.Armoire::COLONNES_MAX],
        ], [], ['nom' => __('nom'), 'nombreEtageres' => __('nombre d\'étagères'), 'nombreColonnes' => __('nombre de compartiments')]);

        DB::transaction(function () {
            // Une nouvelle armoire appartient à la personne affichée : soi-même, ou celle qu'on aide.
            $armoire = $this->armoireId ? $this->armoireVisible($this->armoireId)
                : new Armoire(['cree_par_id' => Auth::id(), 'utilisateur_id' => $this->proprietaireId]);
            $armoire->fill(['nom' => $this->nom, 'salle' => $this->salle ?: null, 'nombre_etageres' => (int) $this->nombreEtageres, 'nombre_colonnes' => (int) $this->nombreColonnes])->save();
            $this->ouverte = $armoire->id;

            // Les dossiers des étagères retirées redeviennent « à ranger ».
            DossierClassement::where('armoire_id', $armoire->id)
                ->where(fn ($q) => $q->where('etagere', '>', $armoire->nombre_etageres)->orWhere('colonne', '>', $armoire->nombre_colonnes))
                ->update(['armoire_id' => null, 'etagere' => null, 'colonne' => 1, 'rang' => null]);
        });

        unset($this->armoires, $this->aRanger, $this->armoireOuverte);
        Flux::modal('armoire')->close();
        Flux::toast(variant: 'success', text: __('Armoire enregistrée.'));
    }

    public function supprimerArmoire(int $id): void
    {
        $armoire = $this->armoireVisible($id)->load('dossiers');
        abort_unless($this->peutModifier($armoire), 403);

        // Sans être gestionnaire, on ne vide pas une armoire où des collègues ont rangé leurs dossiers.
        if (! $this->peutGerer && $armoire->dossiers->contains(fn (DossierClassement $d) => ! Auth::user()->can('update', $d))) {
            Flux::toast(variant: 'warning', text: __('Des collègues ont rangé des dossiers dans cette armoire : demandez à un responsable de la supprimer.'));

            return;
        }

        DB::transaction(function () use ($id) {
            DossierClassement::where('armoire_id', $id)->update(['armoire_id' => null, 'etagere' => null, 'rang' => null]);
            Armoire::findOrFail($id)->delete();
        });

        $this->ouverte = null;
        unset($this->armoires, $this->aRanger, $this->selection, $this->armoireOuverte);
        Flux::toast(variant: 'success', text: __('Armoire supprimée : ses dossiers sont à ranger de nouveau.'));
    }

    // ===== Place des dossiers =====

    public function ouvrirRangement(int $armoireId, int $etagere = 1, int $colonne = 1, string $support = 'classeur'): void
    {
        $this->armoireCibleId = $armoireId;
        $this->etagereCible = $etagere;
        $this->colonneCible = $colonne;
        $this->dossierARangerId = null;
        $this->nouveauDossier = '';
        $this->couleur = '';
        $this->support = isset(DossierClassement::SUPPORTS[$support]) ? $support : 'classeur';
        $this->resetValidation();

        Flux::modal('rangement')->show();
    }

    public function ranger(): void
    {
        $this->validate([
            'nouveauDossier' => ['nullable', 'string', 'max:255'],
            'dossierARangerId' => ['nullable', 'integer', 'required_without:nouveauDossier'],
            'support' => ['required', Rule::in(array_keys(DossierClassement::SUPPORTS))],
            'couleur' => ['nullable', Rule::in(array_keys(DossierClassement::COULEURS))],
        ], ['dossierARangerId.required_without' => __('Choisissez un dossier ou donnez un nom au nouveau.')]);

        // On ne range que dans les armoires affichées, et seulement si on peut les modifier.
        $armoire = $this->armoireVisible((int) $this->armoireCibleId);
        abort_unless($this->peutModifier($armoire), 403);
        abort_unless($this->etagereCible >= 1 && $this->etagereCible <= $armoire->nombre_etageres, 422);
        abort_unless($this->colonneCible >= 1 && $this->colonneCible <= $armoire->nombre_colonnes, 422);

        if (trim($this->nouveauDossier) !== '') {
            $this->authorize('create', DossierClassement::class);
        } else {
            $this->authorize('update', DossierClassement::findOrFail($this->dossierARangerId));
        }

        DB::transaction(function () use ($armoire) {
            $dossier = trim($this->nouveauDossier) !== '' ? $this->creerDossier(trim($this->nouveauDossier)) : DossierClassement::findOrFail($this->dossierARangerId);
            if ($this->couleur !== '') {
                $dossier->couleur = $this->couleur;
            }

            $this->placer($dossier, $armoire, $this->etagereCible, $this->support, $this->colonneCible);
        });

        unset($this->accessibles);
        Flux::modal('rangement')->close();
        Flux::toast(variant: 'success', text: __('Dossier rangé.'));
    }

    // Range le dossier affiché à droite dans l'armoire et l'étagère choisies.
    public function rangerSelection(): void
    {
        abort_if($this->selection === null, 404);
        $this->authorize('update', $this->selection);

        $this->validate([
            'armoireChoisie' => ['required', 'integer', Rule::exists('armoires', 'id')->where('utilisateur_id', $this->proprietaireId)],
            'etagereChoisie' => ['required', 'integer', 'min:1'],
            'colonneChoisie' => ['required', 'integer', 'min:1'],
        ], [], ['armoireChoisie' => __('armoire'), 'etagereChoisie' => __('étagère'), 'colonneChoisie' => __('compartiment')]);

        $armoire = $this->armoireVisible((int) $this->armoireChoisie);
        abort_unless($this->peutModifier($armoire), 403);

        if ((int) $this->etagereChoisie > $armoire->nombre_etageres) {
            $this->addError('etagereChoisie', __('Cette armoire n\'a que :n étagères.', ['n' => $armoire->nombre_etageres]));

            return;
        }

        if ((int) $this->colonneChoisie > $armoire->nombre_colonnes) {
            $this->addError('colonneChoisie', __('Cette armoire n\'a que :n compartiment(s).', ['n' => $armoire->nombre_colonnes]));

            return;
        }

        $this->placer($this->selection, $armoire, (int) $this->etagereChoisie, $this->selection->support, (int) $this->colonneChoisie);
        Flux::toast(variant: 'success', text: __('Dossier rangé.'));
    }

    // Change la couleur du classeur affiché à droite.
    public function colorer(string $couleur): void
    {
        abort_if($this->selection === null, 404);
        $this->authorize('update', $this->selection);
        abort_unless(isset(DossierClassement::COULEURS[$couleur]), 422);

        $this->selection->update(['couleur' => $couleur]);
        unset($this->armoires, $this->selection);
    }

    private function creerDossier(string $nom): DossierClassement
    {
        $dossier = DossierClassement::create([
            'nom' => $nom, 'service_id' => Auth::user()->service_id, 'responsable_id' => Auth::id(), 'cree_par_id' => Auth::id(),
        ]);

        DossierClassementHistorique::create(['dossier_classement_id' => $dossier->id, 'auteur_id' => Auth::id(), 'action' => 'creation']);

        return $dossier;
    }

    public function retirer(int $id): void
    {
        $dossier = DossierClassement::findOrFail($id);
        $this->authorize('update', $dossier);

        $this->placer($dossier, null, null, $dossier->support);
        Flux::toast(variant: 'success', text: __('Dossier retiré de l\'armoire.'));
    }

    // Place du dossier choisi sur son étagère : n° et nombre de dossiers du compartiment.
    #[Computed]
    public function placeSelection(): ?array
    {
        $dossier = $this->selection;

        if ($dossier === null || $dossier->armoire_id === null || $dossier->rang === null) {
            return null;
        }

        $total = DossierClassement::where('armoire_id', $dossier->armoire_id)->where('etagere', $dossier->etagere)->where('colonne', $dossier->colonne)->count();

        return ['rang' => (int) $dossier->rang, 'total' => $total];
    }

    // Avance (+1) ou recule (-1) le dossier choisi d'une place sur son étagère, comme on le déplace dans l'armoire.
    public function deplacer(int $sens): void
    {
        $dossier = $this->selection;
        abort_if($dossier === null || $dossier->armoire_id === null || ! in_array($sens, [-1, 1], true), 404);
        $this->authorize('update', $dossier);
        abort_unless($this->peutModifier($this->armoireVisible($dossier->armoire_id)), 403);

        DB::transaction(function () use ($dossier, $sens) {
            $voisin = DossierClassement::where('armoire_id', $dossier->armoire_id)->where('etagere', $dossier->etagere)
                ->where('colonne', $dossier->colonne)->where('rang', $dossier->rang + $sens)->first();

            if ($voisin) {
                $voisin->update(['rang' => $dossier->rang]);
                $dossier->update(['rang' => $dossier->rang + $sens]);
            }
        });

        unset($this->armoires, $this->selection, $this->placeSelection);
    }

    // Renumérote 1, 2, 3… les dossiers d'un compartiment, sans trou, dans leur ordre actuel.
    private function renumeroter(int $armoireId, int $etagere, int $colonne): void
    {
        DossierClassement::where('armoire_id', $armoireId)->where('etagere', $etagere)->where('colonne', $colonne)
            ->orderByRaw('rang IS NULL')->orderBy('rang')->orderBy('id')->get()
            ->each(function (DossierClassement $d, int $i) {
                if ((int) $d->rang !== $i + 1) {
                    $d->update(['rang' => $i + 1]);
                }
            });
    }

    private function placer(DossierClassement $dossier, ?Armoire $armoire, ?int $etagere, string $support, int $colonne = 1): void
    {
        DB::transaction(function () use ($dossier, $armoire, $etagere, $support, $colonne) {
            $ancien = $dossier->armoire_id ? [(int) $dossier->armoire_id, (int) $dossier->etagere, (int) $dossier->colonne] : null;
            $memePlace = $armoire !== null && $ancien === [$armoire->id, (int) $etagere, $colonne];

            // Un dossier qui arrive sur une étagère se met au bout, à droite ; il garde sa place s'il n'a pas bougé.
            $rang = match (true) {
                $armoire === null => null,
                $memePlace => $dossier->rang,
                default => (int) DossierClassement::where('armoire_id', $armoire->id)->where('etagere', $etagere)->where('colonne', $colonne)->max('rang') + 1,
            };

            $dossier->update(['armoire_id' => $armoire?->id, 'etagere' => $etagere, 'colonne' => $colonne, 'support' => $support, 'rang' => $rang]);
            $dossier->unsetRelation('armoire');

            // Resserre les numéros de l'étagère quittée.
            if ($ancien !== null && ! $memePlace) {
                $this->renumeroter(...$ancien);
            }

            DossierClassementHistorique::create([
                'dossier_classement_id' => $dossier->id,
                'auteur_id' => Auth::id(),
                'action' => 'rangement',
                'commentaire' => $armoire ? $dossier->emplacement() : 'Retiré de l\'armoire',
            ]);
        });

        unset($this->armoires, $this->aRanger, $this->selection, $this->resultats, $this->suggestions, $this->armoireOuverte, $this->placeSelection);
    }

    public function render()
    {
        return view('frontend::armoires');
    }
}
