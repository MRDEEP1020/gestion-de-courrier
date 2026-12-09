<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Demande du 2026-12-08 : pendant l'absence du chef d'une entité (congé…), l'administrateur désigne un représentant
    // qui accepte et affecte les courriers à sa place jusqu'à son retour. Chaque désignation est gardée pour la traçabilité.
    public function up(): void
    {
        Schema::create('representations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            // Chef remplacé au moment de la désignation.
            $table->foreignId('titulaire_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('representant_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('debut_le');
            // Fin prévue (vide = jusqu'à ce que l'administrateur y mette fin).
            $table->dateTime('fin_le')->nullable();
            // Fin réelle, quand l'administrateur arrête la représentation avant la date prévue.
            $table->dateTime('termine_le')->nullable();
            $table->foreignId('termine_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motif', 255)->nullable();
            $table->foreignId('cree_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['service_id', 'termine_le']);
            $table->index(['representant_id', 'termine_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('representations');
    }
};
