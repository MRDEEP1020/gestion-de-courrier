<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    // Crée la liste des services confirmée par le client, dont les intitulés complets restent à confirmer.
    private const SERVICES = [
        'SDG' => 'Secrétariat du Directeur Général',
        'DAF' => 'Direction des Affaires Financières et de la Comptabilité',
        'DT' => 'Direction Technique',
        'DSIN' => 'Direction des Sinistres',
        'ACG' => 'Audit, Contrôle et Gestion',
        'DI' => 'Direction Informatique',
        'DC' => 'Direction Commerciale',
        'SANTE' => 'Santé',
        'SJ' => 'Service Juridique',
        'DCOM' => 'Direction de la Communication',
        'RH' => 'Ressources Humaines',
        'RAG' => 'RAG (intitulé à confirmer avec le client)',
        'TRANS' => 'Transport',
        'SG' => 'Secrétariat Général',
    ];

    public function run(): void
    {
        foreach (self::SERVICES as $code => $nom) {
            // Ne duplique jamais un service déjà présent, grâce au code.
            Service::firstOrCreate(['code' => $code], ['nom' => $nom]);
        }
    }
}
