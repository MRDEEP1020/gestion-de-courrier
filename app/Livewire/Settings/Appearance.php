<?php

namespace App\Livewire\Settings;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

// Enregistre l'apparence choisie sur le compte, pour qu'elle suive l'utilisateur d'un poste à l'autre.
#[Title('Appearance settings')]
class Appearance extends Component
{
    public const APPARENCES = ['light', 'dark', 'system'];

    public string $apparence = 'light';

    public function mount(): void
    {
        $this->apparence = Auth::user()->apparence ?? 'light';
    }

    public function updatedApparence(string $valeur): void
    {
        $this->validate(['apparence' => ['required', Rule::in(self::APPARENCES)]]);

        Auth::user()->forceFill(['apparence' => $valeur])->save();

        // Applique l'apparence tout de suite dans la page.
        $this->dispatch('apparence-changee', apparence: $valeur);
    }
}
