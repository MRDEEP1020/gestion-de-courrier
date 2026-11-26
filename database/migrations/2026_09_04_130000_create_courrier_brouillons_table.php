<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Crée les brouillons des documents scannés avant l'existence du courrier, dans une table sans lien avec lui.
        Schema::create('courrier_brouillons', function (Blueprint $table) {
            $table->id();
            $table->string('fichier_path');
            $table->string('nom_original');
            $table->string('type_mime');
            $table->unsignedBigInteger('taille')->default(0);

            // Reprend le vocabulaire du statut OCR des courriers.
            $table->enum('ocr_statut', ['non_traite', 'en_cours', 'reussi', 'echec_qualite', 'echec'])
                ->default('non_traite');
            $table->longText('texte_ocr')->nullable();
            $table->unsignedTinyInteger('ocr_confiance')->nullable();
            $table->string('numero_tampon_detecte', 160)->nullable();

            $table->foreignId('cree_par_id')->constrained('users')->restrictOnDelete();

            // Pose le verrou de finalisation, pour qu'une double soumission ne déplace pas deux fois le fichier.
            $table->timestamp('finalise_le')->nullable();

            $table->timestamps();

            $table->index('cree_par_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courrier_brouillons');
    }
};
