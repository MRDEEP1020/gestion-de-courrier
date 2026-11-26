<?php

namespace App\Services;

use App\Models\Courrier;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

// Crée une copie d'archive au format PDF/A à côté de l'original, sans jamais modifier celui-ci.
class ConvertisseurPdfa
{
    // Donne le chemin de la copie PDF/A, rien si le document ne s'y prête, et lève une exception si la conversion échoue.
    public function convertir(Courrier $courrier): ?string
    {
        $binaire = config('services.ghostscript.binary');

        if (! $binaire || ! $courrier->fichier_path || strtolower(pathinfo($courrier->fichier_path, PATHINFO_EXTENSION)) !== 'pdf') {
            return null;
        }

        $cible = preg_replace('/\.pdf$/i', '-pdfa.pdf', $courrier->fichier_path);

        // Ne réécrit jamais une copie déjà produite.
        if (Storage::disk('s3')->exists($cible)) {
            return $cible;
        }

        $entree = tempnam(sys_get_temp_dir(), 'gec_pdfa_src_');
        $sortie = tempnam(sys_get_temp_dir(), 'gec_pdfa_out_');

        try {
            file_put_contents($entree, Storage::disk('s3')->get($courrier->fichier_path));

            $profils = dirname($binaire, 2).'/iccprofiles';
            $arguments = [
                $binaire, '-dPDFA=2', '-dBATCH', '-dNOPAUSE', '-dSAFER', '-dQUIET',
                '-sColorConversionStrategy=RGB', '-sDEVICE=pdfwrite', '-dPDFACompatibilityPolicy=1',
            ];

            if (is_file($profils.'/srgb.icc')) {
                array_push($arguments, '--permit-file-read='.$profils.'/', '-sOutputICCProfile='.$profils.'/srgb.icc');
            }

            array_push($arguments, '-sOutputFile='.$sortie, $entree);

            $resultat = Process::timeout(300)->run($arguments);

            if (! $resultat->successful() || filesize($sortie) === 0) {
                throw new RuntimeException('Conversion PDF/A échouée : '.trim($resultat->errorOutput() ?: $resultat->output()));
            }

            Storage::disk('s3')->put($cible, file_get_contents($sortie));

            return $cible;
        } finally {
            @unlink($entree);
            @unlink($sortie);
        }
    }
}
