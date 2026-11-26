<?php

use App\Models\OrganizationUnit;
use App\Services\ServiceReelSynchroniseur;
use Illuminate\Database\Migrations\Migration;

// Donne à chaque site son service réel, pour qu'il puisse recevoir un courrier transféré, sans toucher à ceux déjà reliés.
return new class extends Migration
{
    public function up(): void
    {
        $synchroniseur = app(ServiceReelSynchroniseur::class);

        OrganizationUnit::query()
            ->where('type', OrganizationUnit::TYPE_SITE)
            ->whereNull('service_id')
            ->get()
            ->each(fn (OrganizationUnit $site) => $synchroniseur->synchroniser($site));
    }

    // Ne fait rien à l'annulation, car un service créé ici peut déjà porter des courriers.
    public function down(): void {}
};
