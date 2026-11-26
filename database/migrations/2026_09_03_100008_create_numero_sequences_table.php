<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Crée le compteur de numéros de référence, incrémenté sous verrou, l'unicité en base servant de filet de sécurité.
        Schema::create('numero_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('annee');
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->unsignedInteger('dernier_numero')->default(0);
            $table->timestamps();

            $table->unique(['annee', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('numero_sequences');
    }
};
