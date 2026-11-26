<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courriers', function (Blueprint $table) {
            $table->id();

            // Garantit en base l'unicité du numéro de référence, qui ne change jamais une fois généré.
            $table->string('numero_reference')->unique();

            $table->enum('sens', ['entrant', 'sortant']);
            $table->date('date_mouvement'); // date de réception ou d'envoi

            $table->string('expediteur_nom')->nullable();
            $table->string('expediteur_organisation')->nullable();
            $table->string('expediteur_coordonnees')->nullable();
            $table->text('destinataire')->nullable();

            $table->string('objet');
            $table->string('type_document'); // Type du courrier, par exemple lettre, facture, réclamation ou demande.
            $table->enum('mode_reception', ['depot_physique', 'email', 'poste', 'fax']);

            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();

            // Statuts du circuit de traitement, un seul circuit en première phase.
            $table->enum('statut', [
                'enregistre',
                'affecte',
                'en_traitement',
                'en_validation',
                'traite',
                'archive',
                'rejete',
                'en_attente_information',
            ])->default('enregistre');

            $table->enum('priorite', ['basse', 'normale', 'haute', 'urgente'])->default('normale');
            $table->enum('confidentialite', ['normale', 'confidentiel', 'tres_confidentiel'])->default('normale');

            // Remplit par la lecture OCR une fois le scan fait, sans pouvoir être modifié après validation.
            $table->string('fichier_path')->nullable();

            $table->timestamps();
            $table->softDeletes(); // Suppression logique, jamais physique.

            $table->index('statut');
            $table->index('type_document');
            $table->index('created_at');
            $table->index('expediteur_nom');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courriers');
    }
};
