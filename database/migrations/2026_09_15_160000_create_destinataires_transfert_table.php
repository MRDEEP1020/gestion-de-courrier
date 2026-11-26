<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Liste les destinataires qu'un agent a le droit de choisir pour transférer un courrier, définie par l'administrateur pour chaque agent.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destinataires_transfert', function (Blueprint $table) {
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('destinataire_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['agent_id', 'destinataire_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destinataires_transfert');
    }
};
