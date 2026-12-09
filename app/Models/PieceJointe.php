<?php

namespace App\Models;

use App\Jobs\PreparerApercuJob;
use App\Jobs\ScellerFichierJob;
use App\Services\ApercuSecurise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PieceJointe extends Model
{
    // Ne se modifie jamais, sans date de mise à jour.
    const UPDATED_AT = null;

    // Scelle l'empreinte du fichier en arrière-plan dès l'ajout.
    protected static function booted(): void
    {
        // Retient qui a ajouté la pièce : seule cette personne en reçoit une copie sur son ordinateur.
        static::creating(function (PieceJointe $pieceJointe) {
            $pieceJointe->ajoute_par_id ??= \Illuminate\Support\Facades\Auth::id();
        });

        // Rescelle l'empreinte au nouveau chemin après un déplacement.
        $sceller = fn (PieceJointe $pieceJointe) => ScellerFichierJob::dispatch(EmpreinteFichier::TYPE_PIECE_JOINTE, $pieceJointe->id)->afterCommit();

        static::created(function (PieceJointe $pieceJointe) use ($sceller) {
            if (config('services.archivage.scellement_auto')) {
                $sceller($pieceJointe);
            }

            // Prépare les pages d'aperçu dès l'ajout, la pièce jointe ne se téléchargeant pas.
            if (config('services.archivage.apercu_auto')) {
                PreparerApercuJob::dispatch(ApercuSecurise::TYPE_PIECE_JOINTE, $pieceJointe->id)->afterCommit();
            }
        });

        static::updated(function (PieceJointe $pieceJointe) use ($sceller) {
            if (config('services.archivage.scellement_auto') && $pieceJointe->wasChanged('fichier_path')) {
                $sceller($pieceJointe);
            }
        });
    }

    // Précise le nom de la table, que Laravel déduirait mal.
    protected $table = 'pieces_jointes';

    // Scan d'origine de la pièce jointe.
    protected $fillable = ['courrier_id', 'fichier_path', 'nom_original', 'type_mime', 'taille', 'brouillon_origine_id'];

    public function courrier(): BelongsTo
    {
        return $this->belongsTo(Courrier::class);
    }
}
