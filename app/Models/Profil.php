<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profil extends Model
{
    use HasFactory;

    // Profil d'un utilisateur, nommé ainsi pour suivre le vocabulaire de Nsia Assurances.

    protected $fillable = ['nom'];

    // Privilèges dont héritent tous les utilisateurs du profil.
    public function privileges(): BelongsToMany
    {
        return $this->belongsToMany(Privilege::class);
    }

    // Nombre d'utilisateurs par profil, pour la page des profils.
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
