<?php

namespace Database\Seeders;

use App\Models\Parametre;
use Illuminate\Database\Seeder;

// Remplit les délais SLA par type de courrier avec des valeurs provisoires, sans écraser ce qu'un administrateur a déjà réglé.
class ParametreSeeder extends Seeder
{
    public function run(): void
    {
        $placeholders = [
            'Sinistre' => 5,
            'Réclamation' => 5,
            'Convocation' => 7,
            'Lettre' => 10,
            'Demande' => 10,
            'Proposition commerciale' => 15,
            'Relevé ou bordereau' => 15,
            'Facture' => 15,
            'Contrat ou avenant' => 20,
        ];

        $parametre = Parametre::actuel();
        $actuel = $parametre->sla_par_type ?? [];

        $parametre->update([
            'sla_par_type' => array_merge($placeholders, $actuel),
        ]);

        Parametre::invaliderCache();

        $this->command?->info('Délais SLA placeholder écrits pour les types sans valeur configurée - à remplacer par les vrais chiffres Nsia sur /admin/parametres.');
    }
}
