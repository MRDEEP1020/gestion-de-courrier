<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Ajoute le deuxième palier d'alerte, l'escalade vers le responsable hiérarchique, avec un marqueur anti-doublon et un seuil réglable.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $table) {
            $table->timestamp('alerte_escalade_le')->nullable()->after('alerte_retard_le');
        });

        Schema::table('parametres', function (Blueprint $table) {
            // Donne le nombre de jours de retard avant l'escalade, vide pour la désactiver.
            $table->unsignedInteger('sla_escalade_jours')->nullable()->after('sla_relance_jours');
        });
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn('sla_escalade_jours');
        });

        Schema::table('courriers', function (Blueprint $table) {
            $table->dropColumn('alerte_escalade_le');
        });
    }
};
