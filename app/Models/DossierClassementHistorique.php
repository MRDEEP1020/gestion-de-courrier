<?php

namespace App\Models;

use App\Concerns\EcritureSeule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Historique d'un dossier de classement, en écriture seule comme celui des courriers.
class DossierClassementHistorique extends Model
{
    use EcritureSeule;

    const UPDATED_AT = null;

    protected $fillable = ['dossier_classement_id', 'auteur_id', 'action', 'commentaire'];

    public function dossierClassement(): BelongsTo
    {
        return $this->belongsTo(DossierClassement::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }
}
