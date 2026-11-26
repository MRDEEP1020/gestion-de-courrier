<?php

namespace App\Jobs;

use App\Models\Courrier;
use App\Services\ConvertisseurPdfa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

// Produit en arrière-plan la copie PDF/A d'un courrier archivé.
class ConvertirPdfaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public $timeout = 600;

    public function __construct(public int $courrierId) {}

    public function handle(ConvertisseurPdfa $convertisseur): void
    {
        $courrier = Courrier::find($this->courrierId);

        if ($courrier === null || $courrier->statut !== 'archive' || $courrier->fichier_pdfa_path) {
            return;
        }

        $chemin = $convertisseur->convertir($courrier);

        if ($chemin === null) {
            return;
        }

        // Enregistre normalement pour déclencher le scellement de l'empreinte de la copie.
        $courrier->update(['fichier_pdfa_path' => $chemin]);

        // Prévoit la copie de secours comme pour tout fichier.
        ReplicateFichierJob::dispatch($chemin);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Échec de la conversion PDF/A', ['courrier_id' => $this->courrierId, 'erreur' => $exception?->getMessage()]);
    }

    public function backoff(): array
    {
        return [30, 120, 600];
    }
}
