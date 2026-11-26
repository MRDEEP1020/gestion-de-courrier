<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

// Entité de l'organigramme, organisée en arbre, avec un lien facultatif vers un service réel pour le transfert des courriers.
class OrganizationUnit extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPE_COMPANY = 'company';

    public const TYPE_SITE = 'site';

    // Direction, placée entre le site et le département, et reliée à un service réel comme un département.
    public const TYPE_DIRECTION = 'direction';

    public const TYPE_DEPARTMENT = 'department';

    public const TYPE_SERVICE = 'service';

    public const TYPE_SUB_SERVICE = 'sub_service';

    // Ordre de la hiérarchie, pour proposer le type d'un enfant selon son parent.
    public const ORDRE_TYPES = [
        self::TYPE_COMPANY,
        self::TYPE_SITE,
        self::TYPE_DIRECTION,
        self::TYPE_DEPARTMENT,
        self::TYPE_SERVICE,
        self::TYPE_SUB_SERVICE,
    ];

    public const STATUT_ACTIF = 'active';

    public const STATUT_INACTIF = 'inactive';

    // Charge la valeur par défaut de la base, que create() ne relit pas.
    protected $attributes = [
        'status' => self::STATUT_ACTIF,
        'sort_order' => 0,
    ];

    protected $fillable = [
        'parent_id', 'service_id', 'name', 'code', 'type', 'description',
        'responsible_user_id', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function enfants(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    // Lien vers le service réel.
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    // Rattachement de travail, distinct du périmètre de visibilité.
    public function utilisateurs(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_unit_user')
            ->withPivot(['is_primary', 'role_in_unit'])
            ->withTimestamps();
    }

    // Périmètre de visibilité des courriers, parfois plus large que le lieu de travail.
    public function utilisateursPerimetre(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_unit_perimetre_user');
    }

    public function estActif(): bool
    {
        return $this->status === self::STATUT_ACTIF;
    }

    // Donne le titre du chef d'une entité selon son niveau.
    public static function titreChef(?string $type): string
    {
        return match ($type) {
            self::TYPE_COMPANY => __('Directeur général'),
            self::TYPE_SITE, self::TYPE_DIRECTION => __('Directeur'),
            self::TYPE_DEPARTMENT => __('Chef de département'),
            default => __('Responsable'),
        };
    }

    public function titreDuChef(): string
    {
        return self::titreChef($this->type);
    }

    // Liste les choix de la cascade, où un service peut dépendre directement d'une direction ou du site.
    public static function niveauDepartementSous(?int $parentId)
    {
        return self::query()
            ->where('parent_id', $parentId)
            ->whereIn('type', [self::TYPE_DEPARTMENT, self::TYPE_SERVICE])
            ->where('status', self::STATUT_ACTIF)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    // Liste les services et sous-services placés sous l'entité choisie.
    public static function unitesSous(?int $parentId)
    {
        if ($parentId === null) {
            return collect();
        }

        return self::query()
            ->where('parent_id', $parentId)
            ->whereIn('type', [self::TYPE_SERVICE, self::TYPE_SUB_SERVICE])
            ->where('status', self::STATUT_ACTIF)
            ->orderBy('name')
            ->get();
    }

    // Donne la position de chaque niveau de la cascade en remontant les ancêtres de l'entité.
    public static function selectionCascade(?self $noeud): array
    {
        $chaine = [];

        while ($noeud !== null && count($chaine) < 10) {
            array_unshift($chaine, $noeud);
            $noeud = $noeud->parent;
        }

        $selection = ['site' => null, 'direction' => null, 'departement' => null, 'unite' => null];

        foreach ($chaine as $maillon) {
            if ($maillon->type === self::TYPE_SITE) {
                $selection['site'] = $maillon->id;
            } elseif ($maillon->type === self::TYPE_DIRECTION) {
                $selection['direction'] = $maillon->id;
            } elseif (in_array($maillon->type, [self::TYPE_DEPARTMENT, self::TYPE_SERVICE, self::TYPE_SUB_SERVICE], true)) {
                if ($selection['departement'] === null) {
                    $selection['departement'] = $maillon->id;
                } elseif ($selection['unite'] === null) {
                    $selection['unite'] = $maillon->id;
                }
            }
        }

        return $selection;
    }

    // Compte les utilisateurs de l'entité et de ses descendants à partir d'une collection déjà chargée.
    public function compterUtilisateursDescendants(Collection $tousLesNoeuds): int
    {
        $total = $this->utilisateurs_count ?? 0;

        foreach ($tousLesNoeuds->where('parent_id', $this->id) as $enfant) {
            $total += $enfant->compterUtilisateursDescendants($tousLesNoeuds);
        }

        return $total;
    }

    // Compte les courriers de l'entité et de ses descendants par le service relié.
    public function compterCourriersDescendants(Collection $tousLesNoeuds): int
    {
        $total = $this->service?->courriers_count ?? 0;

        foreach ($tousLesNoeuds->where('parent_id', $this->id) as $enfant) {
            $total += $enfant->compterCourriersDescendants($tousLesNoeuds);
        }

        return $total;
    }

    // Empêche de déplacer une entité dans l'un de ses propres descendants.
    public function estDescendantDe(int $cibleId, Collection $tousLesNoeuds): bool
    {
        foreach ($tousLesNoeuds->where('parent_id', $this->id) as $enfant) {
            if ($enfant->id === $cibleId || $enfant->estDescendantDe($cibleId, $tousLesNoeuds)) {
                return true;
            }
        }

        return false;
    }

    // Donne le chemin de l'entité dans l'organigramme, pour le panneau de détails et la recherche.
    public function cheminComplet(Collection $tousLesNoeuds): string
    {
        $segments = [$this->name];
        $courant = $this;

        while ($courant->parent_id !== null) {
            $courant = $tousLesNoeuds->firstWhere('id', $courant->parent_id);

            if ($courant === null) {
                break;
            }

            array_unshift($segments, $courant->name);
        }

        return implode(' / ', $segments);
    }

    // Propose le type du niveau suivant, sauf au dernier niveau.
    public function typeEnfantPropose(): ?string
    {
        $index = array_search($this->type, self::ORDRE_TYPES, true);

        return $index !== false ? (self::ORDRE_TYPES[$index + 1] ?? null) : null;
    }

    // Liste les services réels du sous-arbre de chaque entité accordée, pour filtrer les courriers en une requête.
    public static function idsServicesReelsSousArbre(Collection $noeudsAccordes): array
    {
        $tousLesNoeuds = self::query()->get(['id', 'parent_id', 'service_id']);

        $collecter = function (int $id) use (&$collecter, $tousLesNoeuds): array {
            $noeud = $tousLesNoeuds->firstWhere('id', $id);

            if ($noeud === null) {
                return [];
            }

            $ids = $noeud->service_id ? [$noeud->service_id] : [];

            foreach ($tousLesNoeuds->where('parent_id', $id) as $enfant) {
                $ids = array_merge($ids, $collecter($enfant->id));
            }

            return $ids;
        };

        return $noeudsAccordes->flatMap(fn (self $noeud) => $collecter($noeud->id))->unique()->values()->all();
    }

    // Liste les identifiants des entités du sous-arbre, pour le filtre par département des utilisateurs.
    public static function idsSousArbre(Collection $noeudsAccordes): array
    {
        $tousLesNoeuds = self::query()->get(['id', 'parent_id']);

        $collecter = function (int $id) use (&$collecter, $tousLesNoeuds): array {
            $ids = [$id];

            foreach ($tousLesNoeuds->where('parent_id', $id) as $enfant) {
                $ids = array_merge($ids, $collecter($enfant->id));
            }

            return $ids;
        };

        return $noeudsAccordes->flatMap(fn (self $noeud) => $collecter($noeud->id))->unique()->values()->all();
    }

    // Remonte au département d'un utilisateur dans l'organigramme plutôt que d'afficher le nom brut de son service.
    public function departementOuAncetreDepartement(Collection $tousLesNoeuds): ?self
    {
        $courant = $this;

        while ($courant !== null) {
            if ($courant->type === self::TYPE_DEPARTMENT) {
                return $courant;
            }

            $courant = $courant->parent_id !== null ? $tousLesNoeuds->firstWhere('id', $courant->parent_id) : null;
        }

        return null;
    }

    // Associe chaque service à son département, sans requête par ligne.
    public static function departementLabelParServiceId(Collection $tousLesNoeuds): array
    {
        $carte = [];

        foreach ($tousLesNoeuds as $noeud) {
            if ($noeud->service_id === null) {
                continue;
            }

            $departement = $noeud->departementOuAncetreDepartement($tousLesNoeuds);

            if ($departement !== null) {
                $carte[$noeud->service_id] = $departement->name;
            }
        }

        return $carte;
    }

    // Liste les enfants actifs d'une entité, ou les racines, éventuellement filtrés par type.
    public static function enfantsActifsDe(?int $parentId, ?string $type = null)
    {
        return self::query()
            ->where('parent_id', $parentId)
            ->where('status', self::STATUT_ACTIF)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }
}
