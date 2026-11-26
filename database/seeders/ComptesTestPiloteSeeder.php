<?php

namespace Database\Seeders;

use App\Models\Profil;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ComptesTestPiloteSeeder extends Seeder
{
    // Crée des comptes de démonstration, un par étape du circuit entrant, avec le même mot de passe, uniquement pour le pilote ou le développement.
    private const MOT_DE_PASSE = 'password';

    public function run(): void
    {
        // Refuse de s'exécuter hors des environnements local et de test.
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $administrateur = Profil::firstOrCreate(['nom' => 'Administrateur']);
        $agent = Profil::firstOrCreate(['nom' => 'Agent']);
        $dg = Profil::firstOrCreate(['nom' => 'DG']);
        $responsable = Profil::firstOrCreate(['nom' => 'Responsable de service']);
        $collaborateur = Profil::firstOrCreate(['nom' => 'Collaborateur']);

        $dsin = Service::where('code', 'DSIN')->firstOrFail();
        $di = Service::where('code', 'DI')->firstOrFail();

        $this->compte('Admin Test', 'admin@test.local', $administrateur->id);
        $this->compte('Agent Test', 'agent@test.local', $agent->id);
        $this->compte('DG Test', 'dga@test.local', $dg->id);

        // Circuit d'un sinistre confirmé : un responsable et un collaborateur de la DSIN.
        $responsableDsin = $this->compte('Responsable DSIN', 'responsable.dsin@test.local', $responsable->id);
        $dsin->update(['responsable_id' => $responsableDsin->id]);
        $this->compte('Collaborateur DSIN', 'collaborateur.dsin@test.local', $collaborateur->id, $dsin->id);

        // Circuit d'un courrier hors sinistre, que le service peut router vers n'importe quel autre.
        $responsableDi = $this->compte('Responsable DI', 'responsable.di@test.local', $responsable->id);
        $di->update(['responsable_id' => $responsableDi->id]);
        $this->compte('Collaborateur DI', 'collaborateur.di@test.local', $collaborateur->id, $di->id);

        $this->command?->info('Comptes de test créés - mot de passe pour tous : '.self::MOT_DE_PASSE);
    }

    private function compte(string $nom, string $email, int $profilId, ?int $serviceId = null): User
    {
        return User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $nom,
                'password' => Hash::make(self::MOT_DE_PASSE),
                'email_verified_at' => now(),
                'profil_id' => $profilId,
                'service_id' => $serviceId,
            ],
        );
    }
}
