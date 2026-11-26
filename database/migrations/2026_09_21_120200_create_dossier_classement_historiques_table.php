<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Crée l'historique d'un dossier de classement, en écriture seule.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dossier_classement_historiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_classement_id')->constrained('dossiers_classement')->cascadeOnDelete();
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action'); // creation, renommage, deplacement, partage_ajoute, partage_retire, suppression
            $table->text('commentaire')->nullable();
            $table->timestamp('created_at')->useCurrent();

            // Nomme l'index explicitement, car le nom automatique dépasse la limite de MySQL.
            $table->index(['dossier_classement_id', 'created_at'], 'dossier_classement_hist_dossier_id_created_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dossier_classement_historiques');
    }
};
