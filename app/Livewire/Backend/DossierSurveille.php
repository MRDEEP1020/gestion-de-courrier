<?php

namespace App\Livewire\Backend;

use App\Models\CourrierBrouillon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Dossier surveillé')]
class DossierSurveille extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()->hasPrivilege('administration.dossier_surveille'), 403);
    }

    // Liste les derniers imports du dossier surveillé pour vérifier que la configuration fonctionne.
    #[Computed]
    public function derniersImports()
    {
        return CourrierBrouillon::query()
            ->where('source', CourrierBrouillon::SOURCE_DOSSIER_SURVEILLE)
            ->with('creePar:id,name')
            ->latest()
            ->limit(5)
            ->get(['id', 'nom_original', 'ocr_statut', 'created_at', 'cree_par_id']);
    }

    public function render()
    {
        return view('frontend::dossierSurveille');
    }
}
