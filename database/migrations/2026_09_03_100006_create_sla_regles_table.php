<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Délai fixe par type de courrier, avec un seuil d'alerte en heures avant l'échéance.
        Schema::create('sla_regles', function (Blueprint $table) {
            $table->id();
            $table->string('type_courrier')->unique();
            $table->unsignedInteger('delai_max_heures');
            $table->unsignedInteger('seuil_alerte_heures')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sla_regles');
    }
};
