<?php

namespace App\Http\Controllers;

use App\Models\Courrier;
use App\Models\CourrierConsultation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CourrierBordereauController extends Controller
{
    // Génère en PDF le bordereau d'enregistrement du courrier, pour qui a le privilège de l'imprimer.
    public function __invoke(Courrier $courrier): Response
    {
        Gate::authorize('imprimerBordereau', $courrier);

        $courrier->loadMissing('service');

        $pdf = Pdf::loadView('pdf.bordereau', ['courrier' => $courrier])
            ->setPaper('a4');

        // Inscrit la consultation dans le journal.
        CourrierConsultation::enregistrer($courrier->id, 'impression');

        return $pdf->stream("bordereau-{$courrier->numero_reference}.pdf");
    }
}
