<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Reçu d'emprunt d'un original archivé, jamais supprimé : une décharge rendue garde sa ligne.
class Decharge extends Model
{
    protected $fillable = [
        'numero_reference',
        'courrier_id',
        'emprunteur_id',
        'emis_par_id',
        'lieu_rangement',
        'motif',
        'emprunte_le',
        'rendu_le',
    ];

    protected function casts(): array
    {
        return [
            'emprunte_le' => 'datetime',
            'rendu_le' => 'datetime',
        ];
    }

    // Construit le numéro de reçu à partir de l'identifiant, à un seul endroit du code.
    protected static function booted(): void
    {
        static::created(function (self $decharge) {
            $decharge->update([
                'numero_reference' => 'DECH-'.$decharge->created_at->year.'-'.str_pad((string) $decharge->id, 6, '0', STR_PAD_LEFT),
            ]);
        });
    }

    public function courrier(): BelongsTo
    {
        return $this->belongsTo(Courrier::class);
    }

    public function emprunteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emprunteur_id');
    }

    public function emisPar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emis_par_id');
    }

    public function estRendue(): bool
    {
        return $this->rendu_le !== null;
    }
}
