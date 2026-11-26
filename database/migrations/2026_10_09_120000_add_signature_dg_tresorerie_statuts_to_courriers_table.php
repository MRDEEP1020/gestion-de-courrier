<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Ajoute deux valeurs à l'ENUM des statuts sans en renommer ni retirer, donc sans élargir puis rétrécir.
    private const ANCIENS = [
        'enregistre', 'en_attente_de_transfert', 'en_cours_de_transfert', 'affecte',
        'en_traitement', 'en_validation', 'traite', 'archive', 'rejete', 'en_attente_information',
    ];

    private const NOUVEAUX = [
        ...self::ANCIENS, 'en_attente_signature_dg', 'en_attente_tresorerie',
    ];

    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->enum('statut', self::NOUVEAUX)->default('enregistre')->change();
        });
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->enum('statut', self::ANCIENS)->default('enregistre')->change();
        });
    }
};
