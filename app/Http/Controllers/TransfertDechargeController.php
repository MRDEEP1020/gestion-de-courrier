<?php

namespace App\Http\Controllers;

use App\Models\TransfertService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class TransfertDechargeController extends Controller
{
    // Génère la décharge imprimable de la remise de l'original au service qui a accepté le transfert, avec les mêmes droits que la fiche.
    public function __invoke(TransfertService $transfert): Response
    {
        $courrier = $transfert->courrier;

        Gate::authorize('view', $courrier);

        // Refuse tant que le service n'a pas accepté le transfert.
        if (! $transfert->estAccepte() || ! $transfert->numero_decharge) {
            throw new NotFoundHttpException;
        }

        $transfert->loadMissing('service', 'transferePar', 'decidePar', 'originalRemisPar', 'receptionSigneePar');
        $courrier->loadMissing('piecesJointes');

        $pdf = Pdf::loadView('pdf.decharge-remise', ['transfert' => $transfert, 'courrier' => $courrier])
            ->setPaper('a4');

        return $pdf->stream("decharge-{$transfert->numero_decharge}.pdf");
    }
}
