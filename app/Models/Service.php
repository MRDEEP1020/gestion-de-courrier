<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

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

    // Représentants désignés pendant les absences du chef, du plus récent au plus ancien.
    public function representations(): HasMany
    {
        return $this->hasMany(Representation::class)->latest('debut_le')->latest('id');
    }

    // Donne le représentant en cours du chef absent, s'il y en a un.
    public function representantActif(): ?User
    {
        return once(fn () => Representation::actives()
            ->where('service_id', $this->id)
            ->latest('id')
            ->first()?->representant);
    }

    // Indique si l'utilisateur dirige l'entité : son chef, ou le représentant désigné pendant son absence.
    public function estDirigePar(?User $user): bool
    {
        return $user !== null
            && ($user->id === $this->responsable_id || in_array($this->id, $user->idsServicesRepresentes(), true));
    }

    // Donne les personnes qui reçoivent ce qui est adressé au chef : le chef et son représentant en cours.
    public function chefsEffectifs(): Collection
    {
        return collect([$this->responsable, $this->representantActif()])->filter()->unique('id')->values();
    }

    // Prête au représentant en cours le privilège du chef qu'il remplace, pour cette entité seulement.
    public function privilegeDuChefPour(User $user, string $cle): bool
    {
        return in_array($this->id, $user->idsServicesRepresentes(), true)
            && ($this->responsable?->hasPrivilege($cle) ?? false);
    }
}
