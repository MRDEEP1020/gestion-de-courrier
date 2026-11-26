<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

// Dossier de classement, organisé en arbre grâce à son dossier parent.
class DossierClassement extends Model
{
    use SoftDeletes;

    protected $table = 'dossiers_classement';

    // Charge la valeur par défaut de la base, que create() ne relit pas.
    protected $attributes = [
        'statut' => 'actif',
    ];

    protected $fillable = [
        'nom',
        'description',
        'parent_id',
        'service_id',
        'responsable_id',
        'cree_par_id',
        'statut',
        'reference_localisation_physique',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function enfants(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function courriers(): HasMany
    {
        return $this->hasMany(Courrier::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par_id');
    }

    // Partage le dossier avec des utilisateurs précis, sans passer par un privilège.
    public function utilisateursAutorises(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'dossier_classement_user');
    }

    // Historique du dossier, en écriture seule.
    public function historiques(): HasMany
    {
        return $this->hasMany(DossierClassementHistorique::class)->latest('created_at');
    }

    // Compte les documents du dossier et de ses sous-dossiers à partir d'une collection déjà chargée.
    public function compterDocumentsDescendants(Collection $tousLesDossiers): int
    {
        $total = $this->courriers_count ?? 0;

        foreach ($tousLesDossiers->where('parent_id', $this->id) as $enfant) {
            $total += $enfant->compterDocumentsDescendants($tousLesDossiers);
        }

        return $total;
    }

    // Empêche de déplacer un dossier dans l'un de ses propres sous-dossiers.
    public function estDescendantDe(int $cibleId, Collection $tousLesDossiers): bool
    {
        foreach ($tousLesDossiers->where('parent_id', $this->id) as $enfant) {
            if ($enfant->id === $cibleId || $enfant->estDescendantDe($cibleId, $tousLesDossiers)) {
                return true;
            }
        }

        return false;
    }

    // Donne le fil d'Ariane du dossier sans requête supplémentaire.
    public function cheminComplet(Collection $tousLesDossiers): string
    {
        $segments = [$this->nom];
        $courant = $this;

        while ($courant->parent_id !== null) {
            $courant = $tousLesDossiers->firstWhere('id', $courant->parent_id);

            if ($courant === null) {
                break;
            }

            array_unshift($segments, $courant->nom);
        }

        return implode(' / ', $segments);
    }
}
