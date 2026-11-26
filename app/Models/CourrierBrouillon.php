<?php

namespace App\Models;

use App\Jobs\PreparerApercuJob;
use App\Services\ApercuSecurise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourrierBrouillon extends Model
{
    // Document scanné avant la création du courrier, dans une table à part.

    // Origine du brouillon, pour lister les documents importés par le dossier surveillé.
    public const SOURCE_MANUEL = 'manuel';

    public const SOURCE_DOSSIER_SURVEILLE = 'dossier_surveille';

    protected $fillable = [
        'fichier_path', 'nom_original', 'type_mime', 'taille',
        'ocr_statut', 'texte_ocr', 'ocr_confiance', 'numero_tampon_detecte',
        'cree_par_id', 'source', 'finalise_le',
    ];

    // Aperçu sécurisé du document, préparé dès le dépôt pour être prêt au pré-remplissage.
    protected static function booted(): void
    {
        static::created(function (CourrierBrouillon $brouillon) {
            if (config('services.archivage.apercu_auto') && $brouillon->fichier_path) {
                PreparerApercuJob::dispatch(ApercuSecurise::TYPE_BROUILLON, $brouillon->id)->afterCommit();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'finalise_le' => 'datetime',
        ];
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par_id');
    }
}
