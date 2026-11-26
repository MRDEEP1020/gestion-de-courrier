<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Affectation extends Model
{
    // Ne se modifie jamais : chaque affectation ou réaffectation ajoute une nouvelle ligne.
    const UPDATED_AT = null;

    protected $fillable = ['courrier_id', 'user_id', 'affecte_par_id', 'motif_reaffectation'];

    public function courrier(): BelongsTo
    {
        return $this->belongsTo(Courrier::class);
    }

    public function collaborateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function affectePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'affecte_par_id');
    }
}
