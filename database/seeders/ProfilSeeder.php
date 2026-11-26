<?php

namespace Database\Seeders;

use App\Models\Profil;
use Illuminate\Database\Seeder;

class ProfilSeeder extends Seeder
{
    // Crée les profils de base, le DG étant l'ancien profil DGA.
    public function run(): void
    {
        foreach (['Agent', 'Collaborateur', 'Responsable de service', 'Administrateur', 'DG'] as $nom) {
            Profil::firstOrCreate(['nom' => $nom]);
        }
    }
}
