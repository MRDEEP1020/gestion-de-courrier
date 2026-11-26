<?php

namespace App\Jobs;

use App\Models\OccupationStockage;
use App\Services\StockageChiffre;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemAdapter;
use Throwable;

// Calcule l'occupation du stockage en listant les fichiers sans les lire, chaque nuit ou à la demande.
class CalculerOccupationStockageJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public $timeout = 1800;

    public int $uniqueFor = 900;

    public function handle(): void
    {
        $principal = $this->inventaire('s3');
        $parType = array_fill_keys(array_keys(OccupationStockage::TYPES), ['fichiers' => 0, 'octets' => 0]);

        foreach ($principal as $chemin => $octets) {
            $type = self::type($chemin);
            $parType[$type]['fichiers']++;
            $parType[$type]['octets'] += $octets;
        }

        $sauvegarde = filled(config('filesystems.disks.s3_backup.bucket')) ? $this->inventaire('s3_backup') : null;

        // Ne compte pas les pages d'aperçu comme manquantes dans la sauvegarde, car elles se refont depuis les originaux.
        $manquants = $sauvegarde === null ? null : collect(array_keys(array_diff_key($principal, $sauvegarde)))
            ->reject(fn (string $chemin) => self::type($chemin) === 'apercus')
            ->count();

        $chemin = config('services.stockage.chemin_disque');
        $disque = filled($chemin) && is_dir($chemin);

        OccupationStockage::create([
            'calcule_le' => now(),
            'fichiers' => count($principal),
            'octets' => array_sum($principal),
            'par_type' => $parType,
            'sauvegarde_fichiers' => $sauvegarde === null ? null : count($sauvegarde),
            'sauvegarde_octets' => $sauvegarde === null ? null : array_sum($sauvegarde),
            'sauvegarde_manquants' => $manquants,
            'disque_libre' => $disque ? (int) disk_free_space($chemin) : null,
            'disque_total' => $disque ? (int) disk_total_space($chemin) : null,
        ]);
    }

    // Donne le type d'un fichier d'après son chemin.
    public static function type(string $chemin): string
    {
        $segments = explode('/', $chemin);

        return match (true) {
            $segments[0] === 'apercus' => 'apercus',
            $segments[0] === 'brouillons' => 'brouillons',
            $segments[0] === 'avatars' => 'avatars',
            $segments[0] === 'courriers' && str_ends_with(strtolower($chemin), '-pdfa.pdf') => 'pdfa',
            // courriers/{année}/{service}/{référence}/{uuid}.{ext}
            $segments[0] === 'courriers' && count($segments) >= 5 => 'pieces_jointes',
            $segments[0] === 'courriers' => 'documents',
            default => 'autres',
        };
    }

    /**
     * Donne la taille stockée de chaque fichier, avec une seule liste par disque.
     *
     * @return array<string, int>
     */
    private function inventaire(string $disque): array
    {
        $adaptateur = Storage::disk($disque)->getAdapter();

        if ($adaptateur instanceof StockageChiffre) {
            $adaptateur = $adaptateur->interne();
        }

        /** @var FilesystemAdapter $adaptateur */
        $fichiers = [];

        foreach ($adaptateur->listContents('', true) as $element) {
            if ($element->isFile()) {
                $fichiers[$element->path()] = (int) $element->fileSize();
            }
        }

        return $fichiers;
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Échec du calcul de l\'occupation du stockage', ['erreur' => $exception?->getMessage()]);
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }
}
