<?php

namespace App\Jobs;

use App\Models\Parametre;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

// Recalcule et met en cache le délai moyen de traitement, le seul indicateur du tableau de bord qui agrège l'historique.
class RefreshDashboardStatsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const CLE_CACHE = 'gec.dashboard.delai_moyen';

    public int $tries = 3;

    // Calcule le délai entre la réception et la première clôture de chaque courrier, jour par jour et par service, pour que chaque période du tableau de bord se calcule sans nouveau passage.
    public const HISTORIQUE_JOURS = 366;

    public function handle(): void
    {
        $parServiceJour = [];
        $conserves = max(self::HISTORIQUE_JOURS, (int) Parametre::actuel()->dashboard_delai_moyen_periode_jours);

        DB::table('courrier_historiques')
            ->join('courriers', 'courriers.id', '=', 'courrier_historiques.courrier_id')
            ->whereIn('courrier_historiques.action', RefreshStatistiquesJob::ACTIONS_CLOTURE)
            ->whereNull('courriers.deleted_at')
            ->groupBy('courriers.id', 'courriers.service_id', 'courriers.date_mouvement')
            ->havingRaw('min(courrier_historiques.created_at) >= ?', [today()->subDays($conserves)])
            ->selectRaw('courriers.id, courriers.service_id, courriers.date_mouvement, min(courrier_historiques.created_at) as cloture_le')
            ->orderBy('courriers.id')
            ->cursor()
            ->each(function ($ligne) use (&$parServiceJour) {
                $cloture = Carbon::parse($ligne->cloture_le)->startOfDay();
                $jours = max(0, (int) Carbon::parse($ligne->date_mouvement)->startOfDay()->diffInDays($cloture));
                $service = (int) $ligne->service_id;
                $jour = $cloture->toDateString();

                $parServiceJour[$service][$jour]['jours'] = ($parServiceJour[$service][$jour]['jours'] ?? 0) + $jours;
                $parServiceJour[$service][$jour]['nombre'] = ($parServiceJour[$service][$jour]['nombre'] ?? 0) + 1;
            });

        Cache::forever(self::CLE_CACHE, [
            'par_service_jour' => $parServiceJour,
            'calcule_le' => now()->toIso8601String(),
        ]);
    }

    // Donne la moyenne pondérée en jours des courriers clôturés sur une fenêtre, pour des services donnés ou tous.
    public static function delaiMoyen(array $stats, ?array $serviceIds = null, ?CarbonInterface $debut = null, ?CarbonInterface $fin = null): ?float
    {
        $debutJour = ($debut ?? today()->subDays((int) Parametre::actuel()->dashboard_delai_moyen_periode_jours))->toDateString();
        $finJour = ($fin ?? today())->toDateString();
        $jours = 0;
        $nombre = 0;

        foreach ($stats['par_service_jour'] ?? [] as $service => $parJour) {
            if ($serviceIds !== null && ! in_array((int) $service, array_map('intval', $serviceIds), true)) {
                continue;
            }

            foreach ($parJour as $jour => $valeurs) {
                if ($jour >= $debutJour && $jour <= $finJour) {
                    $jours += $valeurs['jours'];
                    $nombre += $valeurs['nombre'];
                }
            }
        }

        return $nombre > 0 ? round($jours / $nombre, 1) : null;
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Échec du job RefreshDashboardStatsJob', [
            'erreur' => $exception?->getMessage(),
        ]);
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }
}
