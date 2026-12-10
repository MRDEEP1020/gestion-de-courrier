<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Une armoire réelle du bureau : des étagères sur lesquelles sont rangés les dossiers de classement.
class Armoire extends Model
{
    public const ETAGERES_MAX = 12;

    // Compartiments côte à côte : 1 = armoire simple, 2 = séparation au milieu, davantage = armoire large.
    public const COLONNES_MAX = 6;

    // utilisateur_id : la personne à qui appartient l'armoire, seule à la voir (demande du 2026-12-03).
    protected $fillable = ['nom', 'salle', 'nombre_etageres', 'nombre_colonnes', 'cree_par_id', 'utilisateur_id'];

    protected $attributes = ['nombre_colonnes' => 1];

    public function nomCompartiment(int $colonne): string
    {
        return match (true) {
            $this->nombre_colonnes === 2 => $colonne === 1 ? __('côté gauche') : __('côté droit'),
            default => __('compartiment :n', ['n' => $colonne]),
        };
    }

    public function dossiers(): HasMany
    {
        return $this->hasMany(DossierClassement::class);
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }
}
