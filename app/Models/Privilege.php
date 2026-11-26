<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

// Catalogue fixe des privilèges, assignables à un profil ou à un utilisateur.
class Privilege extends Model
{
    use HasFactory;

    protected $fillable = ['cle', 'nom', 'description', 'type'];

    // Regroupe les privilèges par module, d'après le préfixe de leur clé.
    public function moduleCle(): string
    {
        return Str::before($this->cle, '.');
    }

    // Donne le libellé et l'icône de chaque module.
    public const MODULES = [
        'courriers' => ['label' => 'Courriers', 'icon' => 'envelope'],
        'dossiers_classement' => ['label' => 'Dossiers de classement', 'icon' => 'folder'],
        'regles_classement' => ['label' => 'Règles de classement', 'icon' => 'adjustments-horizontal'],
        'brouillons' => ['label' => 'Brouillons', 'icon' => 'document'],
        'privileges' => ['label' => 'Privilèges', 'icon' => 'key'],
        'dashboard' => ['label' => 'Tableau de bord', 'icon' => 'chart-bar'],
        'services' => ['label' => 'Services', 'icon' => 'building-office-2'],
        'organisation' => ['label' => 'Organisation', 'icon' => 'building-office-2'],
        // Menus pilotés par privilège.
        'utilisateurs' => ['label' => 'Utilisateurs', 'icon' => 'users'],
        'statistiques' => ['label' => 'Statistiques & Rapports', 'icon' => 'chart-bar'],
        'administration' => ['label' => 'Administration', 'icon' => 'cog-6-tooth'],
        'general' => ['label' => 'Général', 'icon' => 'home'],
        'profils' => ['label' => 'Profils', 'icon' => 'identification'],
    ];

    public function profils(): BelongsToMany
    {
        return $this->belongsToMany(Profil::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }
}
