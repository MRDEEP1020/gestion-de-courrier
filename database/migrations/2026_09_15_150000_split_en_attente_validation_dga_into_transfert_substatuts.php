<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Remplace l'unique statut d'attente de validation par trois sous-statuts de transfert, en élargissant l'ENUM, en migrant les données puis en le rétrécissant pour ne rien perdre.
    private const ANCIENS = [
        'enregistre', 'en_attente_validation_dga', 'affecte', 'en_traitement',
        'en_validation', 'traite', 'archive', 'rejete', 'en_attente_information',
    ];

    private const NOUVEAUX = [
        'enregistre', 'en_attente_de_transfert', 'en_cours_de_transfert', 'affecte',
        'en_traitement', 'en_validation', 'traite', 'archive', 'rejete', 'en_attente_information',
    ];

    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->enum('statut', array_unique([...self::ANCIENS, ...self::NOUVEAUX]))->default('enregistre')->change();
        });

        // Place les anciens courriers déjà envoyés à l'étape « en cours de transfert ».
        DB::table('courriers')
            ->where('statut', 'en_attente_validation_dga')
            ->update(['statut' => 'en_cours_de_transfert']);

        Schema::table('courriers', function (Blueprint $table) {
            $table->enum('statut', self::NOUVEAUX)->default('enregistre')->change();
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->enum('statut', array_unique([...self::ANCIENS, ...self::NOUVEAUX]))->default('enregistre')->change();
        });

        DB::table('courriers')
            ->whereIn('statut', ['en_attente_de_transfert', 'en_cours_de_transfert'])
            ->update(['statut' => 'en_attente_validation_dga']);

        Schema::table('courriers', function (Blueprint $table) {
            $table->enum('statut', self::ANCIENS)->default('enregistre')->change();
        });
    }
};
