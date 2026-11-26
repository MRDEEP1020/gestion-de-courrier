<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            // Marque explicitement un pli confidentiel envoyé directement, sur lequel reposent l'accès du destinataire et la clôture.
            $table->boolean('confidentiel_direct')->default(false)->after('confidentialite');
        });

        // Rattrape les plis confidentiels déjà enregistrés.
        DB::table('courriers')
            ->where('statut', 'enregistre')
            ->whereNull('service_id')
            ->whereNotNull('destinataire_transfert_id')
            ->whereNull('fichier_path')
            ->update(['confidentiel_direct' => true]);
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->dropColumn('confidentiel_direct');
        });
    }
};
