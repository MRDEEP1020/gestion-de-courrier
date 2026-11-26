<?php

namespace App\Services;

use App\Jobs\ReplicateFichierJob;
use App\Models\Courrier;
use App\Models\CourrierBrouillon;
use App\Models\CourrierHistorique;
use App\Models\PieceJointe;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PieceJointeService
{
    // Attache un fichier déjà numérique à un courrier, en gardant le nommage, le stockage et la traçabilité à un seul endroit.
    public function attacher(Courrier $courrier, UploadedFile $fichier, int $auteurId): PieceJointe
    {
        $courrier->loadMissing('service');

        $extension = $fichier->getClientOriginalExtension();

        // Nomme le fichier par année, service et numéro de référence, avec un identifiant unique et le nom d'origine conservé.
        $chemin = sprintf(
            'courriers/%d/%s/%s/%s.%s',
            now()->year,
            $courrier->segmentClassement(),
            $courrier->numero_reference,
            Str::uuid(),
            $extension,
        );

        Storage::disk('s3')->putFileAs(
            dirname($chemin),
            $fichier,
            basename($chemin),
        );

        // Lance la copie de secours en arrière-plan.
        ReplicateFichierJob::dispatch($chemin)->onQueue('replication');

        $pieceJointe = $courrier->piecesJointes()->create([
            'fichier_path' => $chemin,
            'nom_original' => $fichier->getClientOriginalName(),
            'type_mime' => $fichier->getMimeType(),
            'taille' => $fichier->getSize(),
        ]);

        // Trace l'ajout dans l'historique.
        CourrierHistorique::create([
            'courrier_id' => $courrier->id,
            'auteur_id' => $auteurId,
            'action' => 'ajout_piece_jointe',
            'commentaire' => $fichier->getClientOriginalName(),
        ]);

        return $pieceJointe;
    }

    // Transforme un document scanné en attente en pièce jointe, et le remet en attente si la copie échoue.
    public function attacherDepuisBrouillon(Courrier $courrier, CourrierBrouillon $brouillon, int $auteurId): ?PieceJointe
    {
        $verrouille = DB::transaction(function () use ($brouillon) {
            $ligne = CourrierBrouillon::whereKey($brouillon->id)->lockForUpdate()->first();

            if (! $ligne || $ligne->finalise_le !== null) {
                return null;
            }

            $ligne->update(['finalise_le' => now()]);

            return $ligne;
        });

        if ($verrouille === null) {
            return null;
        }

        try {
            $courrier->loadMissing('service');

            $chemin = sprintf(
                'courriers/%d/%s/%s/%s.%s',
                now()->year,
                $courrier->segmentClassement(),
                $courrier->numero_reference,
                Str::uuid(),
                pathinfo($verrouille->fichier_path, PATHINFO_EXTENSION) ?: 'pdf',
            );

            Storage::disk('s3')->copy($verrouille->fichier_path, $chemin);

            if (! Storage::disk('s3')->exists($chemin)) {
                throw new RuntimeException('Copie du document scanné introuvable au chemin final après coup.');
            }
        } catch (Throwable $e) {
            $verrouille->update(['finalise_le' => null]);

            throw $e;
        }

        $pieceJointe = $courrier->piecesJointes()->create([
            'fichier_path' => $chemin,
            'nom_original' => $verrouille->nom_original,
            'type_mime' => $verrouille->type_mime,
            'taille' => $verrouille->taille,
            'brouillon_origine_id' => $verrouille->id,
        ]);

        CourrierHistorique::create([
            'courrier_id' => $courrier->id,
            'auteur_id' => $auteurId,
            'action' => 'ajout_piece_jointe',
            'commentaire' => $verrouille->nom_original,
        ]);

        ReplicateFichierJob::dispatch($chemin)->onQueue('replication');

        // Supprime le brouillon et son fichier provisoire une fois le fichier copié.
        Storage::disk('s3')->delete($verrouille->fichier_path);

        if (filled(config('filesystems.disks.s3_backup.bucket')) && Storage::disk('s3_backup')->exists($verrouille->fichier_path)) {
            Storage::disk('s3_backup')->delete($verrouille->fichier_path);
        }

        $verrouille->delete();

        return $pieceJointe;
    }
}
