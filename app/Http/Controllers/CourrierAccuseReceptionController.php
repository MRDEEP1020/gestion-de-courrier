<?php

namespace App\Http\Controllers;

use App\Models\Courrier;
use App\Models\CourrierConsultation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CourrierAccuseReceptionController extends Controller
{
    // Génère l'accusé de réception d'un courrier confidentiel, volontairement minimal.
    public function __invoke(Courrier $courrier): Response
    {
        Gate::authorize('imprimerAccuseReception', $courrier);

        // Refuse un courrier qui n'est pas passé par le flux confidentiel.
        if ($courrier->confidentialite <= 1) {
            throw new NotFoundHttpException;
        }

        $auteur = $courrier->historiques()->where('action', 'creation')->first()?->auteur;

        $pdf = Pdf::loadView('pdf.accuse-reception', ['courrier' => $courrier, 'auteur' => $auteur])
            ->setPaper('a5');

        // Inscrit la consultation dans le journal.
        CourrierConsultation::enregistrer($courrier->id, 'impression');

        return $pdf->stream("accuse-reception-{$courrier->numero_reference}.pdf");
    }
}
