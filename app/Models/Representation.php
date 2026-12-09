<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Représentant désigné par l'administrateur pendant l'absence du chef d'une entité : il accepte, refuse et affecte
// les courriers de l'entité avec les droits du chef, jusqu'à la fin prévue ou jusqu'à ce que l'administrateur y mette fin.
class Representation extends Model
{
    protected $fillable = [
        'service_id',
        'titulaire_id',
        'representant_id',
        'debut_le',
        'fin_le',
        'termine_le',
        'termine_par_id',
        'motif',
        'cree_par_id',
    ];

    protected function casts(): array
    {
        return [
            'debut_le' => 'datetime',
            'fin_le' => 'datetime',
            'termine_le' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function titulaire(): BelongsTo
    {
        return $this->belongsTo(User::class, 'titulaire_id');
    }

    public function representant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'representant_id');
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par_id');
    }

    public function terminePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'termine_par_id');
    }

    // Garde les représentations en cours : commencées, ni arrêtées ni arrivées à leur fin prévue.
    public function scopeActives(Builder $query): Builder
    {
        $maintenant = now();

        return $query->whereNull('termine_le')
            ->where('debut_le', '<=', $maintenant)
            ->where(fn (Builder $q) => $q->whereNull('fin_le')->orWhere('fin_le', '>', $maintenant));
    }

    // Garde celles qui ne sont pas encore finies : en cours ou programmées pour plus tard.
    public function scopeNonTerminees(Builder $query): Builder
    {
        return $query->whereNull('termine_le')
            ->where(fn (Builder $q) => $q->whereNull('fin_le')->orWhere('fin_le', '>', now()));
    }

    public function estActive(): bool
    {
        return $this->termine_le === null
            && $this->debut_le->lte(now())
            && ($this->fin_le === null || $this->fin_le->gt(now()));
    }

    // Donne l'état affiché dans l'organisation : en cours, programmée ou terminée.
    public function etat(): string
    {
        return match (true) {
            $this->estActive() => 'en_cours',
            $this->termine_le === null && $this->debut_le->gt(now()) => 'programmee',
            default => 'terminee',
        };
    }

    // Donne la date de fin réelle ou prévue, pour l'historique.
    public function finEffective(): ?\Carbon\CarbonInterface
    {
        return $this->termine_le ?? $this->fin_le;
    }
}
