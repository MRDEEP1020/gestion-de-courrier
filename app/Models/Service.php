<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    use HasFactory;

    // Charge la valeur par défaut de la base, que create() ne relit pas.
    protected $attributes = [
        'actif' => true,
    ];

    // Code court du service pour le numéro de référence, et désactivation plutôt que suppression.
    protected $fillable = ['nom', 'code', 'responsable_id', 'actif', 'suivi_transmissions'];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'suivi_transmissions' => 'boolean',
        ];
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    // Titre de son chef selon le niveau de son entité dans l'organigramme.
    public function titreChef(): string
    {
        return OrganizationUnit::titreChef(OrganizationUnit::where('service_id', $this->id)->value('type'));
    }

    public function courriers(): HasMany
    {
        return $this->hasMany(Courrier::class);
    }

    // Utilisateurs rattachés à ce service.
    public function utilisateurs(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
