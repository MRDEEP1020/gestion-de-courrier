<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Supprime la table de délégation, restée après la fin de l'ancien routage, sans lien avec d'autres tables.
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('delegations_dga');
    }

    public function down(): void
    {
        Schema::create('delegations_dga', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delegant_id')->constrained('users');
            $table->foreignId('delegataire_id')->constrained('users');
            $table->string('motif')->nullable();
            $table->dateTime('debut_le');
            $table->dateTime('fin_le')->nullable();
            $table->boolean('actif')->default(true);
            $table->foreignId('active_par_id')->constrained('users');
            $table->foreignId('desactive_par_id')->nullable()->constrained('users');
            $table->dateTime('desactive_le')->nullable();
            $table->timestamps();

            $table->index(['delegataire_id', 'actif']);
            $table->index(['delegant_id', 'actif']);
        });
    }
};
