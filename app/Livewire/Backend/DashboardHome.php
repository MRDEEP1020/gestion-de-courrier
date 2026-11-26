<?php

namespace App\Livewire\Backend;

use Livewire\Component;

class DashboardHome extends Component
{
    // Affiche le tableau de bord à partir de statistiques déjà calculées en arrière-plan, jamais recalculées ici.

    public function render()
    {
        return view('frontend::dashboardHome');
    }
}
