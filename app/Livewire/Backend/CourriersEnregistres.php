<?php

namespace App\Livewire\Backend;

use App\Models\Courrier;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

// Liste en lecture seule les courriers enregistrés que l'utilisateur a le droit de voir, répartis en onglets.
#[Title('Courriers enregistrés')]
class CourriersEnregistres extends Component
{
    use WithPagination;

    // Onglet de suivi : tous les courriers entrants déjà transférés, quel que soit leur statut actuel.
    public const ONGLETS = ['en_attente_de_transfert', 'en_cours_de_transfert', 'enregistre', 'suivi'];

    private const STATUTS_AVANT_TRANSFERT = ['en_attente_de_transfert', 'en_cours_de_transfert'];

    #[Url]
    public string $onglet = 'en_attente_de_transfert';

    public function mount(): void
    {
        // Réserve la page au privilège de lecture des courriers enregistrés.
        $this->authorize('voirEnregistres', Courrier::class);

        if (! in_array($this->onglet, self::ONGLETS, true)) {
            $this->onglet = 'en_attente_de_transfert';
        }
    }

    public function changerOnglet(string $onglet): void
    {
        if (! in_array($onglet, self::ONGLETS, true)) {
            return;
        }

        $this->onglet = $onglet;
        $this->resetPage();
    }

    // Limite la liste aux courriers entrants que l'utilisateur peut voir.
    #[Computed]
    public function courriers()
    {
        $suivi = $this->onglet === 'suivi';

        return Courrier::query()
            ->visiblePar(Auth::user())
            ->where('sens', 'entrant')
            ->when(
                $suivi,
                fn ($q) => $q->whereNotIn('statut', self::STATUTS_AVANT_TRANSFERT),
                fn ($q) => $q->where('statut', $this->onglet),
            )
            // Charge à l'avance ce que l'onglet de suivi affiche en plus.
            ->with($suivi ? ['service', 'affectationCourante.collaborateur'] : ['service'])
            // Place en tête ce qui a bougé le plus récemment.
            ->when($suivi, fn ($q) => $q->latest('updated_at'), fn ($q) => $q->latest('date_mouvement'))
            ->paginate(10);
    }

    // Recharge la liste quand une notification arrive en direct.
    #[On('notifications-mises-a-jour')]
    public function actualiserEnDirect(): void {}

    public function render()
    {
        return view('frontend::courriersEnregistres');
    }
}
