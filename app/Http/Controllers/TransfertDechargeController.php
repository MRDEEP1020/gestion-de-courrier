<?php

namespace App\Http\Controllers;

use App\Models\Courrier;
use App\Models\TransfertService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class TransfertDechargeController extends Controller
{
    // Génère la décharge imprimable de la remise de l'original au service qui a accepté le transfert, réservée à qui a le droit de voir la décharge.
    public function __invoke(TransfertService $transfert): Response
    {
        $courrier = $this->verifier($transfert);

        $transfert->loadMissing('service', 'transferePar', 'decidePar', 'originalRemisPar', 'receptionSigneePar');
        $courrier->loadMissing('piecesJointes');

        $pdf = Pdf::loadView('pdf.decharge-remise', ['transfert' => $transfert, 'courrier' => $courrier])
            ->setPaper('a4');

        return $pdf->stream("decharge-{$transfert->numero_decharge}.pdf");
    }

    // Ouvre la décharge sur sa propre page, comme le PDF d'un rapport : barre avec le titre et « Fermer ».
    public function page(TransfertService $transfert): View
    {
        $courrier = $this->verifier($transfert);

        return view('rapports.visionneuse', [
            'titre' => __('Décharge N° :numero', ['numero' => $transfert->numero_decharge]).' - '.$courrier->numero_reference,
            'fichier' => route('transferts.decharge', $transfert),
            'retour' => route('courriers.show', ['courrierId' => $courrier->id, 'onglet' => 'circuit']),
        ]);
    }

    private function verifier(TransfertService $transfert): Courrier
    {
        $courrier = $transfert->courrier;

        Gate::authorize('voirDecharge', $courrier);

        // Refuse tant que le service n'a pas accepté le transfert.
        if (! $transfert->estAccepte() || ! $transfert->numero_decharge) {
            throw new NotFoundHttpException;
        }

        return $courrier;
    }
}
