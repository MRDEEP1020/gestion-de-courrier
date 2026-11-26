<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Résultat d'un calcul de l'occupation du stockage.
class OccupationStockage extends Model
{
    public $timestamps = false;

    // Ordre et libellés d'affichage des types de fichiers.
    public const TYPES = [
        'documents' => 'Documents principaux',
        'pieces_jointes' => 'Pièces jointes',
        'pdfa' => 'Copies d\'archive PDF/A',
        'apercus' => 'Aperçus sécurisés (pages filigranées)',
        'brouillons' => 'Scans en attente d\'enregistrement',
        'avatars' => 'Photos de profil',
        'autres' => 'Autres fichiers',
    ];

    protected $table = 'occupations_stockage';

    protected $fillable = [
        'calcule_le', 'fichiers', 'octets', 'par_type',
        'sauvegarde_fichiers', 'sauvegarde_octets', 'sauvegarde_manquants',
        'disque_libre', 'disque_total',
    ];

    protected function casts(): array
    {
        return [
            'calcule_le' => 'datetime',
            'par_type' => 'array',
        ];
    }

    // Formate une taille en unités françaises, par exemple « 37,6 Mo ».
    public static function taille(?int $octets): string
    {
        if ($octets === null) {
            return '-';
        }

        $unites = ['o', 'Ko', 'Mo', 'Go', 'To'];
        $rang = 0;
        $valeur = (float) $octets;

        while ($valeur >= 1024 && $rang < count($unites) - 1) {
            $valeur /= 1024;
            $rang++;
        }

        return number_format($valeur, $rang === 0 ? 0 : 1, ',', ' ').' '.$unites[$rang];
    }
}
