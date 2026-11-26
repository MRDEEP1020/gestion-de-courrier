<?php

namespace App\Services;

use App\Models\Courrier;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

// Calcule les quatre cartes de portefeuille partagées par la liste des courriers et les statistiques, chacune réservée à son privilège.
class PortefeuilleCourriers
{
    public const CARTES = [
        'total' => 'courriers.voir_carte_total',
        'enTraitement' => 'courriers.voir_carte_en_traitement',
        'termines' => 'courriers.voir_carte_termines',
        'enErreur' => 'courriers.voir_carte_en_erreur',
    ];

    public const STATUTS_EN_TRAITEMENT = ['affecte', 'en_traitement', 'en_validation', 'en_attente_de_transfert', 'en_cours_de_transfert', 'en_attente_information'];

    public const STATUTS_TERMINES = ['traite', 'archive'];

    /**
     * @return array<string, array{total: int, variation: ?int, ceMois: int, moisPrecedent: int}>
     */
    public function cartes(User $utilisateur): array
    {
        $definitions = [
            'total' => fn (Builder $q) => $q,
            'enTraitement' => fn (Builder $q) => $q->whereIn('statut', self::STATUTS_EN_TRAITEMENT),
            'termines' => fn (Builder $q) => $q->whereIn('statut', self::STATUTS_TERMINES),
            'enErreur' => fn (Builder $q) => $q->whereIn('ocr_statut', ['echec', 'echec_qualite']),
        ];

        $resultats = [];

        foreach (self::CARTES as $cle => $privilege) {
            if ($utilisateur->hasPrivilege($privilege)) {
                $resultats[$cle] = $this->carte($utilisateur, $definitions[$cle]);
            }
        }

        return $resultats;
    }

    private function carte(User $utilisateur, callable $filtre): array
    {
        $portee = fn () => Courrier::query()->visiblePar($utilisateur);

        $total = $filtre($portee())->count();
        $ceMois = $filtre($portee())->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count();
        $moisPrecedent = $filtre($portee())->whereBetween('created_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])->count();

        $variation = match (true) {
            $moisPrecedent > 0 => (int) round((($ceMois - $moisPrecedent) / $moisPrecedent) * 100),
            $ceMois > 0 => 100,
            default => null,
        };

        return ['total' => $total, 'variation' => $variation, 'ceMois' => $ceMois, 'moisPrecedent' => $moisPrecedent];
    }
}
