<?php

namespace App\Http\Controllers;

use App\Models\Courrier;
use App\Models\CourrierConsultation;
use App\Models\PieceJointe;
use App\Services\CopiePoste;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Alimente la copie sur l'ordinateur de la personne : la liste de ses fichiers, puis chacun d'eux.
class CopiePosteController extends Controller
{
    public function manifeste(Request $request, CopiePoste $copie): JsonResponse
    {
        abort_unless(config('services.copie_poste.active'), 404);

        return response()->json($copie->manifeste($request->user()))->header('Cache-Control', 'no-store');
    }

    public function fichier(Request $request, CopiePoste $copie, string $type, int $id): StreamedResponse
    {
        abort_unless(config('services.copie_poste.active'), 404);

        $piece = $type === 'piece' ? PieceJointe::findOrFail($id) : null;
        $courrier = $piece ? $piece->courrier : Courrier::findOrFail($id);

        // Réponse « introuvable » : ne confirme pas l'existence d'un fichier qui n'est pas à la personne.
        abort_unless($piece ? $copie->peutCopierPiece($request->user(), $piece) : $copie->peutCopierCourrier($request->user(), $courrier), 404);

        $chemin = $piece ? $piece->fichier_path : $courrier->fichier_path;
        abort_unless(Storage::disk('s3')->exists($chemin), 404);

        CourrierConsultation::enregistrer($courrier->id, 'copie_poste', $piece?->id);

        return Storage::disk('s3')->download($chemin, basename($chemin), ['Cache-Control' => 'no-store']);
    }
}
