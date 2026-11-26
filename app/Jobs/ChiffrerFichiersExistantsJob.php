<?php

namespace App\Jobs;

use App\Services\ChiffrementFichiers;
use App\Services\StockageChiffre;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\MimeTypeDetection\ExtensionMimeTypeDetector;
use RuntimeException;
use Throwable;

// Chiffre en place les fichiers encore en clair, sur le stockage principal et la copie de secours, en vérifiant chaque fichier avant et après.
//
// Rechiffre aussi avec la clé courante les fichiers chiffrés avec une ancienne clé.
class ChiffrerFichiersExistantsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const CLE_ETAT = 'gec.chiffrement.etat';

    public int $tries = 3;

    public $timeout = 3600;

    public function handle(ChiffrementFichiers $chiffrement): void
    {
        if (! $chiffrement->cleConfiguree()) {
            throw new RuntimeException('Aucune clé de chiffrement des fichiers (GEC_FICHIERS_CLE) : conversion impossible.');
        }

        $bilan = ['chiffres' => 0, 'rechiffres' => 0, 'deja_chiffres' => 0, 'echecs' => 0];

        foreach (['s3', 's3_backup'] as $disque) {
            if ($disque === 's3_backup' && blank(config('filesystems.disks.s3_backup.bucket'))) {
                continue;
            }

            $adaptateur = Storage::disk($disque)->getAdapter();

            if (! $adaptateur instanceof StockageChiffre) {
                continue;
            }

            $brut = $adaptateur->interne();

            foreach ($brut->listContents('', true) as $element) {
                if (! $element->isFile()) {
                    continue;
                }

                try {
                    $resultat = $this->chiffrer($brut, $element->path(), $chiffrement);
                    $bilan[$resultat]++;
                } catch (Throwable $e) {
                    $bilan['echecs']++;
                    Log::error('Fichier non chiffré', ['disque' => $disque, 'chemin' => $element->path(), 'erreur' => $e->getMessage()]);
                }
            }
        }

        Cache::forever(self::CLE_ETAT, $bilan + ['le' => now()->toIso8601String()]);
    }

    private function chiffrer($brut, string $chemin, ChiffrementFichiers $chiffrement): string
    {
        $stocke = $brut->read($chemin);
        $resultat = 'chiffres';
        $clair = $stocke;

        if (ChiffrementFichiers::estChiffre($stocke)) {
            if (ChiffrementFichiers::idCle($stocke) === $chiffrement->idCleCourante()) {
                return 'deja_chiffres';
            }

            $clair = $chiffrement->dechiffrerChaine($stocke);
            $resultat = 'rechiffres';
        }

        $empreinte = hash('sha256', $clair);
        $chiffre = $chiffrement->chiffrerChaine($clair);

        if (! hash_equals($empreinte, hash('sha256', $chiffrement->dechiffrerChaine($chiffre)))) {
            throw new RuntimeException('Contrôle avant écriture échoué');
        }

        $type = (new ExtensionMimeTypeDetector)->detectMimeTypeFromPath($chemin) ?? 'application/octet-stream';
        $config = new Config(['ContentType' => $type, 'mimetype' => $type]);
        $brut->write($chemin, $chiffre, $config);

        try {
            $relu = $chiffrement->dechiffrerChaine($brut->read($chemin));
        } catch (Throwable) {
            $relu = null;
        }

        if ($relu === null || ! hash_equals($empreinte, hash('sha256', $relu))) {
            $brut->write($chemin, $stocke, $config);
            Log::critical('Chiffrement annulé : relecture non conforme, contenu d\'origine remis', ['chemin' => $chemin]);

            throw new RuntimeException('Relecture non conforme');
        }

        return $resultat;
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Échec du chiffrement des fichiers existants', ['erreur' => $exception?->getMessage()]);
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }
}
