<?php

use App\Models\OrganizationUnit;
use App\Services\ServiceReelSynchroniseur;
use Illuminate\Database\Migrations\Migration;

// Donne à chaque direction son service réel, comme à un département, pour qu'elle puisse recevoir un courrier transféré, sans toucher à celles déjà reliées.
return new class extends Migration
{
    public function up(): void
    {
        $synchroniseur = app(ServiceReelSynchroniseur::class);

        OrganizationUnit::query()
            ->where('type', OrganizationUnit::TYPE_DIRECTION)
            ->whereNull('service_id')
            ->get()
            ->each(fn (OrganizationUnit $direction) => $synchroniseur->synchroniser($direction));
    }

    // Ne fait rien à l'annulation, car un service créé ici peut déjà porter des courriers.
    public function down(): void {}
};
