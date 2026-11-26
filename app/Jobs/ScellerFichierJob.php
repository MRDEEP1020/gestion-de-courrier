<?php

namespace App\Jobs;

use App\Services\IntegriteFichiers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

// Scelle l'empreinte d'un fichier après son enregistrement, ou la vérifie s'il vient d'être déplacé.
class ScellerFichierJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    // Indique une nouvelle numérisation du même document.
    public function __construct(public string $type, public int $id, public bool $remplacement = false) {}

    public function handle(IntegriteFichiers $integrite): void
    {
        $chemin = $integrite->cheminActuel($this->type, $this->id);

        if ($chemin) {
            $integrite->sceller($this->type, $this->id, $chemin, $this->remplacement);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Échec du scellement d\'empreinte', ['type' => $this->type, 'id' => $this->id, 'erreur' => $exception?->getMessage()]);
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }
}
