<?php

namespace App\Console\Commands;

use App\Models\Profil;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class PremierAdminCommand extends Command
{
    protected $signature = 'gec:premier-admin';

    // Sert à la mise en production : aucune inscription n'existe et les comptes de test sont interdits sur le serveur.
    protected $description = 'Crée le premier compte administrateur d\'une installation neuve (refusé s\'il en existe déjà un)';

    public function handle(): int
    {
        $profil = Profil::where('nom', 'Administrateur')->first();

        if (! $profil) {
            $this->error('Profil « Administrateur » introuvable : lancez d\'abord « php artisan db:seed --class=ProfilSeeder --force ».');

            return self::FAILURE;
        }

        if (User::where('profil_id', $profil->id)->exists()) {
            $this->error('Un administrateur existe déjà : créez les autres comptes depuis l\'application.');

            return self::FAILURE;
        }

        $saisie = [
            'name' => trim((string) $this->ask('Nom et prénom')),
            'email' => mb_strtolower(trim((string) $this->ask('Adresse e-mail'))),
            // Mot de passe jamais passé en argument : il resterait dans l'historique du terminal.
            'password' => (string) $this->secret('Mot de passe (saisie masquée)'),
            'password_confirmation' => (string) $this->secret('Mot de passe, une seconde fois'),
        ];

        $validation = Validator::make($saisie, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::default()],
        ]);

        if ($validation->fails()) {
            foreach ($validation->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }

        $utilisateur = User::create([
            'name' => $saisie['name'],
            'email' => $saisie['email'],
            'password' => $saisie['password'],
            'profil_id' => $profil->id,
            'niveau_confidentialite' => 5,
            'actif' => true,
        ]);
        $utilisateur->forceFill(['email_verified_at' => now(), 'mot_de_passe_change_le' => now()])->save();

        $this->info("Compte administrateur créé : {$utilisateur->email}");

        return self::SUCCESS;
    }
}
