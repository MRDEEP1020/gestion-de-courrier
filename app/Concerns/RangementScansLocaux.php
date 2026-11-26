<?php

namespace App\Concerns;

use App\Models\Courrier;
use App\Models\PieceJointe;
use Illuminate\Support\Facades\Auth;

// Dit à la page quel courrier chaque scan importé est devenu, pour que le navigateur le range sur le poste.
trait RangementScansLocaux
{
    /**
     * @param  array<int|string>  $brouillonIds  scans importés par CE poste
     * @return list<array{brouillonId: int, reference: string, annee: string, mois: string, piece: bool}>
     */
    public function infosRangement(array $brouillonIds): array
    {
        $ids = collect($brouillonIds)->map(fn ($id) => (int) $id)->filter()->unique()->take(200)->values();
        $utilisateur = Auth::user();

        if ($ids->isEmpty() || $utilisateur === null) {
            return [];
        }

        $infos = [];

        // Ne garde que les courriers que la personne peut voir.
        foreach (Courrier::with('service')->whereIn('brouillon_origine_id', $ids)->get() as $courrier) {
            if ($utilisateur->can('view', $courrier)) {
                $infos[] = $this->infoRangement($courrier->brouillon_origine_id, $courrier, false);
            }
        }

        foreach (PieceJointe::with('courrier.service')->whereIn('brouillon_origine_id', $ids)->get() as $piece) {
            if ($piece->courrier && $utilisateur->can('view', $piece->courrier)) {
                $infos[] = $this->infoRangement($piece->brouillon_origine_id, $piece->courrier, true);
            }
        }

        return $infos;
    }

    private function infoRangement(int $brouillonId, Courrier $courrier, bool $piece): array
    {
        return [
            'brouillonId' => $brouillonId,
            'reference' => $courrier->numero_reference,
            'annee' => $courrier->created_at->format('Y'),
            'mois' => $courrier->created_at->format('m'),
            'piece' => $piece,
        ];
    }
}
