<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

// Dossier de classement, organisé en arbre grâce à son dossier parent.
class DossierClassement extends Model
{
    use SoftDeletes;

    protected $table = 'dossiers_classement';

    // Charge la valeur par défaut de la base, que create() ne relit pas.
    protected $attributes = [
        'statut' => 'actif',
        'support' => 'classeur',
        'colonne' => 1,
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
        'armoire_id',
        'etagere',
        'colonne',
        'support',
        'couleur',
        // Place du dossier sur son étagère, de gauche à droite (1, 2, 3…), comme dans l'armoire réelle.
        'rang',
    ];

    /**
     * Clé de tri « naturelle » d'un nom de dossier (demande du 2026-12-03) : les dates jj/mm/aaaa suivent le calendrier
     * (02/10/2026 avant 01/12/2026) et les nombres leur valeur (« Classeur 2 » avant « Classeur 10 »).
     */
    public static function cleTri(?string $nom): string
    {
        $texte = Str::lower(Str::ascii((string) $nom));
        $texte = preg_replace_callback('/(?<!\d)(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})(?!\d)/',
            fn ($m) => sprintf('%04d%02d%02d', $m[3], $m[2], $m[1]), $texte);

        return preg_replace_callback('/\d+/', fn ($m) => str_pad($m[0], 12, '0', STR_PAD_LEFT), $texte);
    }

    /** Trie une collection de dossiers par leur nom, dans l'ordre naturel. */
    public static function trierParNom(Collection $dossiers): Collection
    {
        // Clé puis identifiant comparés séparément : « Facture » reste avant « Facture 02/10/2026 ».
        return $dossiers->sortBy([fn (self $a, self $b) => [self::cleTri($a->nom), $a->id] <=> [self::cleTri($b->nom), $b->id]])->values();
    }

    // Forme sous laquelle un dossier est posé sur une étagère.
    public const SUPPORTS = ['classeur' => 'Classeur', 'suspendu' => 'Dossier suspendu', 'boite' => 'Boîte d\'archives'];

    // Couleurs des classeurs du bureau : [clé => [libellé, classes du fond et du texte]].
    public const COULEURS = [
        'jaune' => ['Jaune', 'bg-amber-400 text-zinc-900'],
        'orange' => ['Orange', 'bg-orange-500 text-white'],
        'rouge' => ['Rouge', 'bg-red-600 text-white'],
        'rose' => ['Rose', 'bg-pink-500 text-white'],
        'violet' => ['Violet', 'bg-violet-600 text-white'],
        'bleu' => ['Bleu', 'bg-blue-600 text-white'],
        'vert' => ['Vert', 'bg-emerald-600 text-white'],
        'kraft' => ['Carton', 'bg-[#dcc39c] text-zinc-900'],
        'noir' => ['Noir', 'bg-neutral-900 text-white'],
        'gris' => ['Gris', 'bg-slate-400 text-zinc-900'],
        'blanc' => ['Blanc', 'bg-white text-zinc-900 ring-1 ring-zinc-400'],
    ];

    public static function classesCouleur(?string $couleur): string
    {
        return self::COULEURS[$couleur][1] ?? self::COULEURS['jaune'][1];
    }

    public function couleurAffichee(): string
    {
        return $this->couleur ?: match ($this->support) {
            'boite' => 'kraft',
            'suspendu' => 'jaune',
            default => 'bleu',
        };
    }

    public function armoire(): BelongsTo
    {
        return $this->belongsTo(Armoire::class);
    }

    // Où trouver le dossier au bureau : sa place dans une armoire, sinon la localisation saisie à la main.
    public function emplacement(): ?string
    {
        if ($this->armoire === null) {
            return $this->reference_localisation_physique;
        }

        $salle = $this->armoire->salle ? " ({$this->armoire->salle})" : '';

        $cote = $this->armoire->nombre_colonnes > 1 ? ', '.$this->armoire->nomCompartiment($this->colonne) : '';
        $place = $this->rang ? " · n° {$this->rang}" : '';

        $etagere = __('Étagère :n', ['n' => $this->etagere]);

        return "{$this->armoire->nom}{$salle} · {$etagere}{$cote}{$place} · ".__(self::SUPPORTS[$this->support] ?? 'Classeur');
    }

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
