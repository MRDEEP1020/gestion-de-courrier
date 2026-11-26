<?php

namespace App\Livewire\Backend;

use App\Models\Privilege;
use App\Models\Profil;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

// Page de gestion des profils et des privilèges qui leur sont attribués.
#[Title('Profils')]
class ProfilList extends Component
{
    public string $recherche = '';

    public string $nouveauProfilNom = '';

    // Retient le profil dont la fenêtre de permissions est ouverte.
    public ?int $profilEnEditionId = null;

    public string $modulePermissionSelectionne = 'courriers';

    public string $recherchePermission = '';

    public function mount(): void
    {
        $this->authorize('gerer', Privilege::class);
    }

    // Charge tous les profils d'un coup, il y en a peu.
    #[Computed]
    public function profils()
    {
        $recherche = trim($this->recherche);

        return Profil::query()
            ->withCount('users')
            ->with('privileges:id,type')
            ->when($recherche !== '', fn ($q) => $q->where('nom', 'like', "%{$recherche}%"))
            ->orderBy('nom')
            ->get();
    }

    // ===== Nouveau profil =====

    public function ouvrirCreation(): void
    {
        $this->authorize('creerProfil', Privilege::class);

        $this->reset('nouveauProfilNom');
        $this->resetValidation();

        Flux::modal('profil-form')->show();
    }

    public function creerProfil(): void
    {
        // Exige le privilège de création de profil en plus de celui de gestion des privilèges.
        $this->authorize('creerProfil', Privilege::class);

        $data = $this->validate([
            'nouveauProfilNom' => ['required', 'string', 'max:100', Rule::unique('profils', 'nom')],
        ], [], ['nouveauProfilNom' => __('nom du profil')]);

        $profil = Profil::create(['nom' => $data['nouveauProfilNom']]);

        $this->reset('nouveauProfilNom');
        unset($this->profils);

        Flux::modal('profil-form')->close();
        Flux::toast(variant: 'success', text: __('Profil créé.'));

        // Ouvre directement les permissions du nouveau profil, qui n'a aucun droit au départ.
        $this->ouvrirPermissions($profil->id);
    }

    // ===== Fenêtre de gestion des permissions =====

    public function ouvrirPermissions(int $id): void
    {
        $this->authorize('gerer', Privilege::class);

        $this->profilEnEditionId = Profil::findOrFail($id)->id;
        $this->modulePermissionSelectionne = 'courriers';
        $this->recherchePermission = '';

        Flux::modal('profil-permissions')->show();
    }

    #[Computed]
    public function profilEnEdition(): ?Profil
    {
        return $this->profilEnEditionId
            ? Profil::withCount('users')->with('privileges:id')->find($this->profilEnEditionId)
            : null;
    }

    #[Computed]
    public function permissionsCatalogue()
    {
        return Privilege::orderBy('nom')->get();
    }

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

    #[Computed]
    public function resumePermissions(): array
    {
        $profil = $this->profilEnEdition;

        if (! $profil) {
            return ['modulesActifs' => 0, 'modulesTotal' => 0, 'lecture' => 0, 'ecriture' => 0, 'administratif' => 0];
        }

        $assignes = $this->permissionsCatalogue->whereIn('id', $profil->privileges->pluck('id'));

        return [
            'modulesActifs' => $assignes->map(fn (Privilege $p) => $p->moduleCle())->unique()->count(),
            'modulesTotal' => $this->modules->count(),
            'lecture' => $assignes->where('type', 'lecture')->count(),
            'ecriture' => $assignes->where('type', 'ecriture')->count(),
            'administratif' => $assignes->where('type', 'administratif')->count(),
        ];
    }

    public function basculerPermission(int $privilegeId): void
    {
        $profil = $this->profilAutorise();

        if ($profil->privileges->pluck('id')->contains($privilegeId)) {
            $profil->privileges()->detach($privilegeId);
        } else {
            $profil->privileges()->syncWithoutDetaching([Privilege::findOrFail($privilegeId)->id]);
        }

        unset($this->profilEnEdition, $this->profils);
    }

    // Coche ou décoche toutes les permissions du module affiché.
    public function toutSelectionnerModule(): void
    {
        $this->profilAutorise()->privileges()->syncWithoutDetaching($this->permissionsDuModule->pluck('id'));

        unset($this->profilEnEdition, $this->profils);
    }

    public function toutDeselectionnerModule(): void
    {
        $this->profilAutorise()->privileges()->detach($this->permissionsDuModule->pluck('id'));

        unset($this->profilEnEdition, $this->profils);
    }

    // Revérifie le droit de l'utilisateur à chaque action.
    private function profilAutorise(): Profil
    {
        $this->authorize('gerer', Privilege::class);

        return Profil::with('privileges:id')->findOrFail($this->profilEnEditionId);
    }

    public function render()
    {
        return view('frontend::profilList');
    }
}
