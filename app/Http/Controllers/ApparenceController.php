<?php

namespace App\Http\Controllers;

use App\Livewire\Settings\Appearance;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

// Enregistre sur le compte le mode clair ou sombre choisi avec le bouton de la barre du haut.
class ApparenceController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $choix = $request->validate(['apparence' => ['required', Rule::in(Appearance::APPARENCES)]]);

        $request->user()->forceFill($choix)->save();

        return response()->noContent();
    }
}
