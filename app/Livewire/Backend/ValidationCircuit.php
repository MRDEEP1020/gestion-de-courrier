<?php

namespace App\Livewire\Backend;

use Livewire\Component;

class ValidationCircuit extends Component
{
    // Page du circuit de validation, qui n'a pour l'instant qu'un seul circuit générique.

    public function render()
    {
        return view('frontend::validationCircuit');
    }
}
