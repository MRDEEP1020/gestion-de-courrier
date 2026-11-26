<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Crée le reçu d'emprunt de l'original d'un courrier archivé, jamais supprimé : une décharge rendue garde sa ligne.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('decharges', function (Blueprint $table) {
            $table->id();
            // Remplit le numéro après la création, à partir de l'identifiant, car il n'est pas encore connu à l'insertion.
            $table->string('numero_reference')->nullable()->unique();
            $table->foreignId('courrier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('emprunteur_id')->constrained('users');
            $table->foreignId('emis_par_id')->constrained('users');
            // Garde le lieu de rangement tel qu'il était à l'emprunt, même si le dossier est déplacé ensuite.
            $table->string('lieu_rangement')->nullable();
            $table->text('motif')->nullable();
            $table->timestamp('emprunte_le');
            $table->timestamp('rendu_le')->nullable();
            $table->timestamps();

            $table->index(['courrier_id', 'rendu_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decharges');
    }
};
