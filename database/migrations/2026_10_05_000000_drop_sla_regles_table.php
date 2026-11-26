<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Supprime l'ancienne table des règles de délai, remplacée par la carte des délais des paramètres, dans une nouvelle migration pour ne pas modifier une migration déjà appliquée.
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('sla_regles');
    }

    public function down(): void
    {
        Schema::create('sla_regles', function (Blueprint $table) {
            $table->id();
            $table->string('type_courrier')->unique();
            $table->unsignedInteger('delai_max_heures');
            $table->unsignedInteger('seuil_alerte_heures')->nullable();
            $table->timestamps();
        });
    }
};
