<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Crée une ligne par document dont l'aperçu sécurisé est préparé, les images étant sur le stockage chiffré.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apercus_documents', function (Blueprint $table) {
            $table->id();
            $table->string('fichier_type', 20);
            $table->unsignedBigInteger('fichier_id');
            // Indique si l'aperçu est prêt ou non supporté.
            $table->string('statut', 20);
            // Garde la largeur et la hauteur de chaque page, en pixels.
            $table->json('pages');
            $table->timestamp('genere_le');

            $table->unique(['fichier_type', 'fichier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apercus_documents');
    }
};
