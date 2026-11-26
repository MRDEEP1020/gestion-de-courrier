<?php

namespace App\Services;

use App\Models\NumeroSequence;
use App\Models\Parametre;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class NumeroReferenceGenerator
{
    // Génère le numéro de référence global par année, avec un préfixe et un nombre de chiffres réglables, sous verrou pour éviter les doublons.
    public function generer(?int $annee = null): string
    {
        $annee ??= (int) now()->year;

        $tentativesRestantes = 1;

        while (true) {
            try {
                $sequence = DB::transaction(function () use ($annee) {
                    $ligne = NumeroSequence::query()
                        ->lockForUpdate()
                        ->firstOrCreate(
                            ['annee' => $annee],
                            ['dernier_numero' => 0]
                        );

                    $ligne->increment('dernier_numero');

                    return $ligne->dernier_numero;
                });

                break;
            } catch (QueryException $e) {
                if ($tentativesRestantes === 0) {
                    throw $e;
                }

                $tentativesRestantes--;
            }
        }

        $parametres = Parametre::actuel();

        return sprintf(
            '%s-%d-%0'.$parametres->numero_reference_chiffres_sequence.'d',
            $parametres->numero_reference_prefixe,
            $annee,
            $sequence,
        );
    }
}
