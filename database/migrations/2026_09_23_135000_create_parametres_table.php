<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Crée la table des paramètres, une seule ligne, éditable depuis l'interface, placée avant la migration qui en a besoin.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parametres', function (Blueprint $table) {
            $table->id();

            // Réglages du numéro de référence.
            $table->string('numero_reference_prefixe', 10)->default('GEC');
            $table->unsignedTinyInteger('numero_reference_chiffres_sequence')->default(6);

            // Réglages des délais et des alertes.
            $table->unsignedSmallInteger('sla_jours_defaut')->default(10);
            $table->unsignedSmallInteger('sla_seuil_risque_jours')->default(2);
            $table->unsignedSmallInteger('sla_relance_jours')->default(2);
            // Donne le délai en jours par type de document, vide par défaut.
            $table->json('sla_par_type')->nullable();

            $table->timestamps();
        });

        // Crée la ligne unique ici pour qu'elle existe dès la migration.
        DB::table('parametres')->insert([
            'id' => 1,
            'numero_reference_prefixe' => 'GEC',
            'numero_reference_chiffres_sequence' => 6,
            'sla_jours_defaut' => 10,
            'sla_seuil_risque_jours' => 2,
            'sla_relance_jours' => 2,
            'sla_par_type' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('parametres');
    }
};
