<?php

namespace App\Services;

use App\Models\Courrier;
use App\Models\Parametre;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class SlaCalculatorService
{
    // Calcule le délai de traitement d'un courrier selon son type, ajustable par courrier, à partir des paramètres.

    public const A_TEMPS = 'a_temps';

    public const A_RISQUE = 'a_risque';

    public const EN_RETARD = 'en_retard';

    // Donne le délai en jours : celui du courrier, sinon celui de son type, sinon le délai par défaut.
    public static function delaiJours(?int $slaJours, ?string $typeDocument): int
    {
        if ($slaJours !== null) {
            return $slaJours;
        }

        return Parametre::actuel()->delaiSlaPour($typeDocument);
    }

    // Travaille sur des valeurs brutes pour servir aussi à la migration de rattrapage.
    public static function calculerDateLimite(
        CarbonInterface|string|null $echeance,
        ?int $slaJours,
        ?string $typeDocument,
        CarbonInterface|string|null $dateMouvement,
    ): ?Carbon {
        if ($echeance !== null && $echeance !== '') {
            return Carbon::parse($echeance)->startOfDay();
        }

        if ($dateMouvement === null || $dateMouvement === '') {
            return null;
        }

        return Carbon::parse($dateMouvement)->startOfDay()->addDays(self::delaiJours($slaJours, $typeDocument));
    }

    // Ne considère jamais en retard un courrier clôturé.
    public function calculerStatutDelai(Courrier $courrier): string
    {
        if ($courrier->date_limite === null || ! in_array($courrier->statut, WorkflowService::statutsActifs(), true)) {
            return self::A_TEMPS;
        }

        $aujourdhui = today();

        if ($courrier->date_limite->lt($aujourdhui)) {
            return self::EN_RETARD;
        }

        if ($courrier->date_limite->lte($aujourdhui->copy()->addDays(Parametre::actuel()->sla_seuil_risque_jours))) {
            return self::A_RISQUE;
        }

        return self::A_TEMPS;
    }
}
