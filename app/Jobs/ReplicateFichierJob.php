<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ReplicateFichierJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    // Copie un fichier vers le stockage de secours après coup, sans retarder l'écriture principale.
    public function __construct(public string $chemin) {}

    public function handle(): void
    {
        if (blank(config('filesystems.disks.s3_backup.bucket'))) {
            // Ne fait rien sans stockage de secours configuré.
            return;
        }

        if (! Storage::disk('s3')->exists($this->chemin)) {
            // Ne réplique pas un fichier disparu entre-temps.
            Log::warning('Réplication ignorée : fichier introuvable sur le disque primaire', ['chemin' => $this->chemin]);

            return;
        }

        // Copie en flux pour ne pas charger de gros fichiers en mémoire.
        $flux = Storage::disk('s3')->readStream($this->chemin);

        try {
            Storage::disk('s3_backup')->writeStream($this->chemin, $flux);
        } finally {
            if (is_resource($flux)) {
                fclose($flux);
            }
        }
    }

    // Journalise l'échec, le document restant disponible sur le disque principal.
    public function failed(?Throwable $exception): void
    {
        Log::error('Échec de la réplication vers le stockage de secours', [
            'chemin' => $this->chemin,
            'erreur' => $exception?->getMessage(),
        ]);
    }

    public function backoff(): array
    {
        return [30, 120, 300];
    }
}
