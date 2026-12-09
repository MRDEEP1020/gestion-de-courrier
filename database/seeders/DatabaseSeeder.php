<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /** Remplit la base de données de l'application. */
    public function run(): void
    {
        $this->call(ProfilSeeder::class);
        // Crée les privilèges, qui dépendent des profils ci-dessus.
        $this->call(PrivilegeSeeder::class);
        $this->call(ServiceSeeder::class);
        // Crée les comptes de démonstration, seulement en local et en test.
        $this->call(ComptesTestPiloteSeeder::class);

        // Compte d'essai au mot de passe connu : jamais sur un serveur (voir « php artisan gec:premier-admin »).
        if (app()->environment(['local', 'testing'])) {
            User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);
        }
    }
}
