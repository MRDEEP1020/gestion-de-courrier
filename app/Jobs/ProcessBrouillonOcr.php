<?php

namespace App\Jobs;

use App\Events\BrouillonOcrTermine;
use App\Models\CourrierBrouillon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

// Lit par OCR un brouillon, dans un job à part, en réutilisant les méthodes de celui des courriers.
class ProcessBrouillonOcr implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    // Laisse le même long délai que l'OCR des courriers.
    public int $timeout = 300;

    // Abandonne sans échec si le brouillon a déjà été joint à un courrier.
    public $deleteWhenMissingModels = true;

    public function __construct(public CourrierBrouillon $brouillon) {}

    public function handle(): void
    {
        $this->brouillon->update(['ocr_statut' => 'en_cours']);

        $extension = strtolower(pathinfo($this->brouillon->fichier_path, PATHINFO_EXTENSION) ?: 'pdf');
        $fichierTemporaire = tempnam(sys_get_temp_dir(), 'gec_brouillon_ocr_').'.'.$extension;

        try {
            file_put_contents($fichierTemporaire, Storage::disk('s3')->get($this->brouillon->fichier_path));

            ProcessDocumentOcr::corrigerOrientation($fichierTemporaire, $extension);

            [$texte, $confiance] = ProcessDocumentOcr::ocrFichier($fichierTemporaire, $extension);

            self::appliquerResultat($this->brouillon, $texte, $confiance);
        } finally {
            if (file_exists($fichierTemporaire)) {
                unlink($fichierTemporaire);
            }
        }
    }

    // Enregistre le texte lu et sa confiance, quel que soit le lecteur : ce job (Tesseract du serveur) ou le navigateur de l'agent.
    public static function appliquerResultat(CourrierBrouillon $brouillon, string $texte, ?int $confiance): void
    {
        $lisible = mb_strlen($texte) >= ProcessDocumentOcr::longueurMinimaleTexte()
            && $confiance !== null
            && $confiance >= ProcessDocumentOcr::confianceMinimale();

        $brouillon->update([
            'texte_ocr' => $texte !== '' ? $texte : null,
            'ocr_statut' => $lisible ? 'reussi' : 'echec_qualite',
            'ocr_confiance' => $confiance,
            'numero_tampon_detecte' => ProcessDocumentOcr::extraireNumeroTampon($texte),
        ]);

        self::diffuser($brouillon, $lisible ? 'reussi' : 'echec_qualite', $confiance);
    }

    // Journalise l'échec, le brouillon restant en échec dans la liste en attente.
    public function failed(?Throwable $exception): void
    {
        Log::error('Échec du traitement OCR d\'un brouillon', [
            'brouillon_id' => $this->brouillon->id,
            'erreur' => $exception?->getMessage(),
        ]);

        $this->brouillon->update(['ocr_statut' => 'echec']);

        self::diffuser($this->brouillon, 'echec');
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    private static function diffuser(CourrierBrouillon $brouillon, string $statut, ?int $confiance = null): void
    {
        try {
            BrouillonOcrTermine::dispatch($brouillon->id, $brouillon->cree_par_id, $statut, $confiance);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
