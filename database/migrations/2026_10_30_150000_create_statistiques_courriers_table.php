<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Crée la table de faits des statistiques, une ligne par courrier, reconstruite entièrement par une tâche en arrière-plan.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statistiques_courriers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('courrier_id')->unique();
            // Vaut 0 pour un pli confidentiel remis directement, sans service.
            $table->unsignedBigInteger('service_id')->default(0)->index();
            $table->unsignedTinyInteger('confidentialite')->default(1);
            $table->boolean('confidentiel_direct')->default(false);
            $table->string('sens', 10);
            $table->string('type_document')->default('');
            $table->string('priorite', 20)->default('');
            $table->string('mode_reception', 40)->default('');
            $table->string('expediteur', 160)->default('');
            $table->date('date_reception')->index();
            $table->char('mois_reception', 7)->index();
            // Marque la clôture, c'est-à-dire le passage au statut « traité ».
            $table->date('date_cloture')->nullable();
            $table->char('mois_cloture', 7)->nullable()->index();
            $table->unsignedInteger('jours_traitement')->nullable();
            $table->boolean('evaluable')->default(false);
            $table->boolean('dans_les_delais')->default(false);
            // Marque la sortie du stock en cours, par clôture ou rejet.
            $table->date('date_sortie')->nullable();
            // Garde un instantané au moment du calcul.
            $table->boolean('en_cours')->default(false)->index();
            $table->string('etape', 40)->default('');
            $table->boolean('en_retard')->default(false);
            $table->unsignedInteger('anciennete_jours')->default(0);
            $table->unsignedBigInteger('collaborateur_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statistiques_courriers');
    }
};
